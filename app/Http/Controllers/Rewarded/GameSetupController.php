<?php

namespace App\Http\Controllers\Rewarded;

use App\Enums\RewardedSourceType;
use App\Http\Controllers\Controller;
use App\Models\RewardedZone;
use App\Services\Rewarded\AdnetworkClient;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * "Set up a game": one form that creates the app and a rewarded ad unit on
 * the connected Liberty network (or reuses an existing app), then a local
 * rewarded zone whose waterfall starts with that unit.
 */
class GameSetupController extends Controller
{
    public const PLATFORMS = ['macos' => 'macOS', 'ios' => 'iOS', 'android' => 'Android', 'windows' => 'Windows', 'web' => 'Web'];

    public function create(AdnetworkClient $network): View|RedirectResponse
    {
        if (! $network->configured()) {
            return redirect()->route('liberty-network.edit')
                ->withErrors(['connection' => 'Connect a Liberty network first; then set up your game in one step.']);
        }

        try {
            $sites = $network->sites();
            $platforms = $network->me()['platforms'] ?? self::PLATFORMS;
        } catch (Throwable $e) {
            return redirect()->route('liberty-network.edit')->withErrors(['connection' => 'Could not reach the network: '.$e->getMessage()]);
        }

        return view('rewarded.setup', ['title' => 'Set up a game', 'sites' => $sites, 'platforms' => $platforms]);
    }

    public function store(Request $request, AdnetworkClient $network): RedirectResponse
    {
        // New-app fields only count when no existing app is picked ("A new app" sends site_id="").
        $existingApp = Rule::excludeIf($request->filled('site_id'));
        $data = $request->validate([
            'site_id' => ['nullable', 'string', 'max:64'],
            'name' => [$existingApp, 'required_without:site_id', 'nullable', 'string', 'min:3', 'max:80'],
            'url' => [$existingApp, 'required_without:site_id', 'nullable', 'url:https,http', 'max:191'],
            'platform' => [$existingApp, 'required_without:site_id', 'nullable', 'string', 'max:20'],
            'unit_name' => ['required', 'string', 'min:3', 'max:80'],
            'reward_amount' => ['required', 'integer', 'min:1', 'max:1000000'],
            'reward_type' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_ -]+$/'],
            'rewards_per_device_per_day' => ['required', 'integer', 'min:1', 'max:500'],
        ]);

        $site = null;
        try {
            $site = ($data['site_id'] ?? null)
                ? collect($network->sites())->firstWhere('id', $data['site_id'])
                : $network->createSite($data['name'], $data['url'], $data['platform']);
            abort_if(! $site, 404, 'Unknown app on the network.');

            $unit = $network->createRewardedUnit($site['id'], $data['unit_name'], [
                'reward_type' => $data['reward_type'],
                'reward_amount' => $data['reward_amount'],
                'rewards_per_device_per_day' => $data['rewards_per_device_per_day'],
            ]);
        } catch (RequestException|Throwable $e) {
            $errors = $e instanceof RequestException
                ? ((array) $e->response->json('errors') ?: ['network' => 'The network refused: HTTP '.$e->response->status()])
                : ['network' => 'Could not reach the network: '.$e->getMessage()];
            // If the app was already created, retry against it instead of creating another.
            $input = $site ? ['site_id' => $site['id']] + $request->except(['name', 'url', 'platform']) : $request->input();
            if ($site && empty($data['site_id'])) {
                $errors['network'] = trim(($errors['network'] ?? '').' The app "'.$site['name'].'" was created on the network; it is selected below, so retrying only adds the ad unit.');
            }

            return back()->withInput($input)->withErrors($errors);
        }

        $zone = DB::transaction(function () use ($site, $unit, $data) {
            $zone = RewardedZone::query()->create([
                'name' => $site['name'].' – '.$data['unit_name'],
                'reward_type' => $data['reward_type'],
                'reward_amount' => $data['reward_amount'],
                'rewards_per_device_per_day' => $data['rewards_per_device_per_day'],
                'enabled' => true,
            ]);
            $zone->sources()->create([
                'type' => RewardedSourceType::Liberty, 'name' => 'Liberty: '.$unit['name'], 'priority' => 10,
                'weight' => 1, 'enabled' => true, 'network_unit_key' => $unit['key'],
            ]);

            return $zone;
        });
        $network->status(fresh: true);

        $pending = ($site['approval_status'] ?? 'approved') !== 'approved';

        return redirect()->route('rewarded-zones.edit', $zone)->with('status', 'Game set up: the app and a rewarded unit were created on the network, and this zone fills from it.'
            .($pending ? ' The network reviews new apps before serving ads; add a house ad below so players get ads meanwhile.' : ''));
    }
}

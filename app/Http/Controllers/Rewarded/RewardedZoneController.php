<?php

namespace App\Http\Controllers\Rewarded;

use App\Enums\RewardedSourceType;
use App\Http\Controllers\Controller;
use App\Models\RewardedDailyStat;
use App\Models\RewardedZone;
use App\Services\Rewarded\AdnetworkClient;
use App\Services\Rewarded\FillRequest;
use App\Services\Rewarded\Mediator;
use App\Support\PublicUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class RewardedZoneController extends Controller
{
    public function index(): View
    {
        $zones = RewardedZone::query()->withCount('sources')->orderBy('name')->get();
        $since = now('UTC')->subDays(6)->toDateString();
        $stats = RewardedDailyStat::query()
            ->where('date', '>=', $since)
            ->groupBy('rewarded_zone_id')
            ->select('rewarded_zone_id', DB::raw('SUM(requests) requests, SUM(fills) fills, SUM(completions) completions, SUM(revenue_micros) revenue'))
            ->get()->keyBy('rewarded_zone_id');

        return view('rewarded.index', ['title' => 'Rewarded Zones', 'zones' => $zones, 'stats' => $stats]);
    }

    public function store(Request $request): RedirectResponse
    {
        $zone = RewardedZone::query()->create($this->validated($request));

        return redirect()->route('rewarded-zones.edit', $zone)->with('status', 'Rewarded zone created. Add its sources below.');
    }

    public function edit(RewardedZone $rewardedZone, AdnetworkClient $network): View
    {
        $units = [];
        $unitsError = null;
        if ($network->configured()) {
            try {
                $units = array_values(array_filter($network->units(), fn ($u) => ($u['format'] ?? '') === 'rewarded'));
            } catch (Throwable $e) {
                $unitsError = 'Could not list the network\'s units: '.$e->getMessage();
            }
        }

        $since = now('UTC')->subDays(6)->toDateString();
        $stats = RewardedDailyStat::query()
            ->where('rewarded_zone_id', $rewardedZone->id)->where('date', '>=', $since)
            ->groupBy('rewarded_source_id')
            ->select('rewarded_source_id', DB::raw('SUM(requests) requests, SUM(fills) fills, SUM(exchange_fills) exchange_fills, SUM(starts) starts, SUM(completions) completions, SUM(clicks) clicks, SUM(revenue_micros) revenue, SUM(credits_earned_micros) credits'))
            ->get()->keyBy('rewarded_source_id');

        return view('rewarded.edit', [
            'title' => 'Rewarded zone: '.$rewardedZone->name,
            'zone' => $rewardedZone->load('sources'),
            'types' => RewardedSourceType::cases(),
            'networkConfigured' => $network->configured(),
            'units' => $units,
            'unitsError' => $unitsError,
            'stats' => $stats,
        ]);
    }

    public function update(Request $request, RewardedZone $rewardedZone): RedirectResponse
    {
        $rewardedZone->update($this->validated($request));

        return back()->with('status', 'Rewarded zone saved.');
    }

    public function destroy(RewardedZone $rewardedZone): RedirectResponse
    {
        $rewardedZone->delete();

        return redirect()->route('rewarded-zones.index')->with('status', 'Rewarded zone deleted.');
    }

    /**
     * Asks the zone's waterfall for an ad as a Mac game would and shows what
     * filled. Counts as one request; nothing is billed (that needs a watched view).
     */
    public function testFill(Request $request, RewardedZone $rewardedZone, Mediator $mediator): RedirectResponse
    {
        $platform = $request->validate(['platform' => ['nullable', 'in:'.implode(',', FillRequest::PLATFORMS)]])['platform'] ?? 'macos';
        $result = $mediator->fill($rewardedZone, new FillRequest(
            deviceId: '00000000-0000-4000-8000-000000000000', platform: $platform,
            osVersion: null, appVersion: null, sdkVersion: 'admin-test', userId: 'admin-test', customData: null,
            networks: [], skip: [], ip: $request->ip(), userAgent: 'GreenRobot-Adserver admin test',
        ));

        return back()->with('testFill', [
            'platform' => $platform,
            'source' => $mediator->lastSource?->name,
            'type' => $mediator->lastSource?->type->label(),
            'ad' => $result['ad'] ?? null,
        ]);
    }

    public function rotateSecret(RewardedZone $rewardedZone): RedirectResponse
    {
        $rewardedZone->rotateSecret();

        return back()->with('status', 'Secret rotated. Update your game backend\'s callback verifier.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:80'],
            'reward_type' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_ -]+$/'],
            'reward_amount' => ['required', 'integer', 'min:1', 'max:1000000'],
            'rewards_per_device_per_day' => ['required', 'integer', 'min:1', 'max:500'],
            'callback_url' => ['nullable', 'url:https', 'max:2048', function (string $attribute, mixed $value, \Closure $fail) {
                if (is_string($value) && $value !== '' && PublicUrl::check($value, (bool) config('adserver.reward_callbacks_allow_private')) === null) {
                    $fail('The callback must be an https URL on a public address (no private, local or reserved IPs, default port).');
                }
            }],
            'auto_order' => ['sometimes', 'boolean'],
            'enabled' => ['sometimes', 'boolean'],
        ]);
        $data['auto_order'] = $request->boolean('auto_order');
        $data['enabled'] = $request->boolean('enabled');

        return $data;
    }
}

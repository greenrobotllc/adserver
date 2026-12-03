<?php

namespace App\Http\Controllers\Rewarded;

use App\Enums\RewardedSourceType;
use App\Http\Controllers\Controller;
use App\Models\RewardedSource;
use App\Models\RewardedZone;
use App\Services\Admob\AdmobClient;
use App\Services\Reporting\GoogleClientFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * AdMob rewarded units: import them from the AdMob API and add them to
 * rewarded zones as client-side sources (iOS/Android; the app runs the
 * Google Mobile Ads SDK). Earnings are imported by adserver:sync-rewarded.
 */
class AdmobController extends Controller
{
    public function edit(GoogleClientFactory $google, AdmobClient $admob): View
    {
        $units = [];
        $error = null;
        if ($admob->ready()) {
            try {
                $account = $admob->account();
                $units = $account ? $admob->rewardedUnits($account) : [];
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        return view('rewarded.admob', [
            'title' => 'AdMob',
            'googleConfigured' => $google->isConfigured(),
            'googleConnected' => $google->hasToken(),
            'ready' => $admob->ready(),
            'units' => $units,
            'error' => $error,
            'zones' => RewardedZone::query()->orderBy('name')->get(),
            'used' => RewardedSource::query()->where('client_network', 'admob')->with('zone')->get()->groupBy('client_unit_id'),
        ]);
    }

    public function add(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'zone_id' => ['required', 'integer', 'exists:rewarded_zones,id'],
            'unit_id' => ['required', 'string', 'regex:/^ca-app-pub-[0-9]+\/[0-9]+$/'],
            'name' => ['required', 'string', 'max:80'],
            'platform' => ['required', 'in:ios,android'],
        ]);
        $zone = RewardedZone::query()->findOrFail($data['zone_id']);
        // One zone per AdMob unit: AdMob reports in the account's time zone, so its
        // earnings cannot be split fairly by this adserver's UTC-day fills.
        $existing = RewardedSource::query()->where('client_network', 'admob')->where('client_unit_id', $data['unit_id'])->with('zone')->first();
        if ($existing && $existing->rewarded_zone_id !== $zone->id) {
            return back()->withErrors(['unit_id' => "This AdMob unit is already used in {$existing->zone->name}. Create one AdMob ad unit per zone (AdMob's own advice: one unit per placement)."]);
        }
        $zone->sources()->firstOrCreate(['client_network' => 'admob', 'client_unit_id' => $data['unit_id']], [
            'type' => RewardedSourceType::Client, 'name' => 'AdMob: '.$data['name'], 'priority' => 20, 'weight' => 1,
            'enabled' => true, 'client_platforms' => $data['platform'],
        ]);

        return back()->with('status', "Added to {$zone->name}. iOS/Android apps that run the Google Mobile Ads SDK receive it in the waterfall.");
    }
}

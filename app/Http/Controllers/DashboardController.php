<?php

namespace App\Http\Controllers;

use App\Models\CustomAd;
use App\Models\NetworkRpm;
use App\Models\RewardedDailyStat;
use App\Models\RewardedZone;
use App\Services\Rewarded\AdnetworkClient;
use App\Services\Settings;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Settings $settings, AdnetworkClient $network): View
    {
        $networks = NetworkRpm::query()
            ->whereIn('id', [NetworkRpm::ADSENSE, NetworkRpm::LSM, NetworkRpm::LIBERTY])
            ->get()
            ->keyBy('id');

        $lsm = $settings->array(Settings::LSM_ACCOUNT);
        $adsense = $settings->get(Settings::ADSENSE_ACCOUNT);

        return view('dashboard', [
            'networks' => [
                ['label' => 'Google AdSense RPM', 'row' => $networks->get(NetworkRpm::ADSENSE), 'configured' => filled($adsense)],
                ['label' => 'LifeStreet Media RPM', 'row' => $networks->get(NetworkRpm::LSM), 'configured' => filled($lsm['email'] ?? null)],
                ['label' => 'Liberty RPM', 'row' => $networks->get(NetworkRpm::LIBERTY), 'configured' => $network->configured()],
            ],
            'adsensePub' => is_string($adsense) ? $adsense : '',
            'lsmEmail' => $lsm['email'] ?? '',
            'lsmPasswordSet' => filled($lsm['pass'] ?? null),
            'liberty' => $network->status(),
            'rewarded' => (object) [
                'zones' => RewardedZone::query()->where('enabled', true)->count(),
                'stats' => RewardedDailyStat::query()
                    ->where('date', '>=', now('UTC')->subDays(6)->toDateString())
                    ->selectRaw('COALESCE(SUM(requests),0) requests, COALESCE(SUM(fills),0) fills, COALESCE(SUM(completions),0) completions, COALESCE(SUM(revenue_micros),0) revenue')
                    ->first(),
            ],
            'topCustomAds' => CustomAd::query()->orderByDesc('rpm')->limit(10)->get(),
        ]);
    }
}

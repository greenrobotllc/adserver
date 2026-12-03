<?php

namespace App\Http\Controllers;

use App\Models\CustomAd;
use App\Models\NetworkRpm;
use App\Services\Settings;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Settings $settings): View
    {
        $networks = NetworkRpm::query()
            ->whereIn('id', [NetworkRpm::ADSENSE, NetworkRpm::LSM, NetworkRpm::LIBERTY])
            ->get()
            ->keyBy('id');

        $lsm = $settings->array(Settings::LSM_ACCOUNT);
        $liberty = $settings->array(Settings::LIBERTY_ACCOUNT);
        $adsense = $settings->get(Settings::ADSENSE_ACCOUNT);

        return view('dashboard', [
            'networks' => [
                ['label' => 'Google AdSense RPM', 'row' => $networks->get(NetworkRpm::ADSENSE), 'configured' => filled($adsense)],
                ['label' => 'LifeStreet Media RPM', 'row' => $networks->get(NetworkRpm::LSM), 'configured' => filled($lsm['email'] ?? null)],
                ['label' => 'Liberty RPM', 'row' => $networks->get(NetworkRpm::LIBERTY), 'configured' => filled($liberty['liberty_id'] ?? null)],
            ],
            'adsensePub' => is_string($adsense) ? $adsense : '',
            'lsmEmail' => $lsm['email'] ?? '',
            'lsmPasswordSet' => filled($lsm['pass'] ?? null),
            'libertyId' => $liberty['liberty_id'] ?? '',
            'libertyKeySet' => filled($liberty['liberty_key'] ?? null),
            'topCustomAds' => CustomAd::query()->orderByDesc('rpm')->limit(10)->get(),
        ]);
    }
}

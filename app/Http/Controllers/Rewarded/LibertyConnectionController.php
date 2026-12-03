<?php

namespace App\Http\Controllers\Rewarded;

use App\Http\Controllers\Controller;
use App\Models\RewardedSource;
use App\Models\RewardedZone;
use App\Services\Rewarded\AdnetworkClient;
use App\Services\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Connects this adserver to a Liberty ad network with a publisher API key.
 */
class LibertyConnectionController extends Controller
{
    public function edit(AdnetworkClient $network): View
    {
        return view('settings.liberty', [
            'title' => 'Liberty network',
            'url' => $network->publicUrl(),
            'hasKey' => $network->apiKey() !== null,
            'status' => $network->status(),
            'zones' => RewardedZone::query()->orderBy('name')->get(),
            'usedUnits' => RewardedSource::query()->whereNotNull('network_unit_key')->with('zone')->get()->groupBy('network_unit_key'),
        ]);
    }

    public function update(Request $request, Settings $settings, AdnetworkClient $network): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['required', 'url:https,http', 'max:255'],
            'api_key' => ['nullable', 'string', 'min:20', 'max:200'],
        ]);
        $current = $settings->array(Settings::ADNETWORK_CONNECTION);
        $settings->put(Settings::ADNETWORK_CONNECTION, [
            'url' => rtrim($data['url'], '/'),
            'api_key' => ($data['api_key'] ?? null) ?: ($current['api_key'] ?? null),
        ]);

        $status = $network->status(fresh: true);

        return $status['ok']
            ? back()->with('status', 'Connected to the Liberty network.')
            : back()->withErrors(['connection' => 'Saved, but: '.$status['error']]);
    }

    public function test(AdnetworkClient $network): RedirectResponse
    {
        $status = $network->status(fresh: true);

        return $status['ok']
            ? back()->with('status', 'Connected: the network lists '.count($status['units']).' ad unit(s).')
            : back()->withErrors(['connection' => $status['error']]);
    }
}

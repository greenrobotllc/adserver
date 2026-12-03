<?php

namespace App\Http\Controllers\Rewarded;

use App\Http\Controllers\Controller;
use App\Services\Rewarded\AdnetworkClient;
use App\Services\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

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
            'units' => session('units'),
        ]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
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

        return back()->with('status', 'Liberty network connection saved.');
    }

    public function test(AdnetworkClient $network): RedirectResponse
    {
        try {
            $units = $network->units();
        } catch (Throwable $e) {
            return back()->withErrors(['connection' => 'Connection failed: '.$e->getMessage()]);
        }

        return back()->with('status', 'Connected: the network lists '.count($units).' ad unit(s).')->with('units', $units);
    }
}

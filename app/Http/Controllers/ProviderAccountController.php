<?php

namespace App\Http\Controllers;

use App\Services\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Provider account credentials used for RPM/report imports. Secrets are
 * stored encrypted and never rendered back; leaving a secret field blank
 * keeps the stored value.
 */
class ProviderAccountController extends Controller
{
    public const PROVIDERS = ['adsense', 'lsm', 'liberty'];

    public function update(Request $request, Settings $settings, string $provider): RedirectResponse
    {
        match ($provider) {
            'adsense' => $this->adsense($request, $settings),
            'lsm' => $this->lsm($request, $settings),
            'liberty' => $this->liberty($request, $settings),
        };

        return redirect()->route('dashboard')->with('status', 'Account settings saved.');
    }

    private function adsense(Request $request, Settings $settings): void
    {
        $data = $request->validate([
            'adsense_pub' => ['nullable', 'string', 'max:64', 'regex:/^(accounts\/)?pub-\d+$/'],
        ], ['adsense_pub.regex' => 'The publisher ID must look like pub-1234567890123456.']);

        $settings->put(Settings::ADSENSE_ACCOUNT, (string) ($data['adsense_pub'] ?? ''));
    }

    private function lsm(Request $request, Settings $settings): void
    {
        $data = $request->validate([
            'lsm_email' => ['nullable', 'email', 'max:255'],
            'lsm_pass' => ['nullable', 'string', 'max:255'],
        ]);

        $current = $settings->array(Settings::LSM_ACCOUNT);
        $settings->put(Settings::LSM_ACCOUNT, [
            'email' => (string) ($data['lsm_email'] ?? ''),
            'pass' => filled($data['lsm_pass'] ?? null) ? $data['lsm_pass'] : ($current['pass'] ?? ''),
        ]);
    }

    private function liberty(Request $request, Settings $settings): void
    {
        $data = $request->validate([
            'liberty_id' => ['nullable', 'string', 'max:100'],
            'liberty_key' => ['nullable', 'string', 'max:255'],
        ]);

        $current = $settings->array(Settings::LIBERTY_ACCOUNT);
        $settings->put(Settings::LIBERTY_ACCOUNT, [
            'liberty_id' => (string) ($data['liberty_id'] ?? ''),
            'liberty_key' => filled($data['liberty_key'] ?? null) ? $data['liberty_key'] : ($current['liberty_key'] ?? ''),
        ]);
    }
}

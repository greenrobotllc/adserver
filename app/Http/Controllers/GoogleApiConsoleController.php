<?php

namespace App\Http\Controllers;

use App\Services\Reporting\GoogleClientFactory;
use App\Services\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Google OAuth client secrets (the JSON downloaded from the Google Cloud
 * console). Stored encrypted in the database; the secret is never shown.
 */
class GoogleApiConsoleController extends Controller
{
    public function edit(Settings $settings, GoogleClientFactory $google): View
    {
        $secrets = $settings->array(Settings::GOOGLE_CLIENT_SECRETS);
        $client = $secrets['web'] ?? $secrets['installed'] ?? [];

        return view('settings.google', [
            'clientId' => $client['client_id'] ?? null,
            'redirectUri' => $google->redirectUri(),
            'legacyFileExists' => is_file(config_path('google_client_secrets.json')),
        ]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $request->validate(['data' => ['required', 'string', 'max:20000', 'json']]);

        $json = json_decode($request->input('data'), true);
        $client = is_array($json) ? ($json['web'] ?? $json['installed'] ?? null) : null;

        if (! is_array($client)
            || ! is_string($client['client_id'] ?? null)
            || ! is_string($client['client_secret'] ?? null)) {
            throw ValidationException::withMessages([
                'data' => 'Expected an OAuth client JSON with a "web" (or "installed") object containing client_id and client_secret.',
            ]);
        }

        $settings->put(Settings::GOOGLE_CLIENT_SECRETS, $json);

        return redirect()->route('google.console.edit')->with('status', 'Google OAuth client saved.');
    }

    public function destroy(Settings $settings, GoogleClientFactory $google): RedirectResponse
    {
        $settings->forget(Settings::GOOGLE_CLIENT_SECRETS);
        $google->forgetToken();

        return redirect()->route('google.console.edit')->with('status', 'Google OAuth client removed.');
    }
}

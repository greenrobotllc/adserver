<?php

namespace App\Http\Controllers;

use App\Services\Reporting\GoogleClientFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Connects the AdSense account (OAuth 2.0 authorization code flow with a
 * per-session state parameter).
 */
class GoogleOAuthController extends Controller
{
    public const STATE_KEY = 'google_oauth_state';

    public const RETURN_KEY = 'google_oauth_return';

    public function connect(Request $request, GoogleClientFactory $google): RedirectResponse
    {
        $client = $google->make();
        if ($client === null) {
            return redirect()->route('google.console.edit')
                ->withErrors(['data' => 'Save your Google OAuth client JSON first.']);
        }

        // Every attempt sets (or clears) its own return page: a cancelled AdMob
        // sign-in must not redirect a later Refresh Reports connection.
        $request->input('return') === 'admob'
            ? $request->session()->put(self::RETURN_KEY, 'admob')
            : $request->session()->forget(self::RETURN_KEY);
        $state = Str::random(40);
        $request->session()->put(self::STATE_KEY, $state);
        $client->setState($state);

        return redirect()->away($client->createAuthUrl());
    }

    /**
     * Called from GET /refresh when Google redirects back.
     */
    public function callback(Request $request, GoogleClientFactory $google): RedirectResponse
    {
        $expected = $request->session()->pull(self::STATE_KEY);
        $state = $request->query('state');

        if (! is_string($expected) || ! is_string($state) || ! hash_equals($expected, $state)) {
            return redirect()->route('refresh.show')
                ->withErrors(['google' => 'Google sign-in failed: invalid or expired state. Please try again.']);
        }

        if ($request->query->has('error') || ! is_string($request->query('code'))) {
            return redirect()->route('refresh.show')
                ->withErrors(['google' => 'Google sign-in was cancelled or denied.']);
        }

        $client = $google->make();
        if ($client === null) {
            return redirect()->route('google.console.edit')
                ->withErrors(['data' => 'Save your Google OAuth client JSON first.']);
        }

        try {
            $token = $client->fetchAccessTokenWithAuthCode($request->query('code'));
        } catch (Throwable $e) {
            Log::error('Google OAuth code exchange failed', ['exception' => $e->getMessage()]);
            $token = ['error' => 'exception'];
        }

        if (! is_array($token) || isset($token['error']) || empty($token['access_token'])) {
            return redirect()->route('refresh.show')
                ->withErrors(['google' => 'Google sign-in failed while exchanging the authorization code.']);
        }

        $google->storeToken($token);
        $return = $request->session()->pull(self::RETURN_KEY) === 'admob' ? 'admob.edit' : 'refresh.show';

        return redirect()->route($return)->with('status', 'Google account connected.');
    }

    public function disconnect(GoogleClientFactory $google): RedirectResponse
    {
        $google->forgetToken();

        return redirect()->route('refresh.show')->with('status', 'Google account disconnected.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\Reporting\GoogleClientFactory;
use App\Services\Reporting\ReportRefresher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RefreshController extends Controller
{
    /**
     * Refresh page. GET /refresh is also the (legacy) Google OAuth redirect
     * URI, so OAuth callbacks (?code= / ?error=) are handed to
     * GoogleOAuthController, which validates the state parameter.
     */
    public function show(Request $request, GoogleClientFactory $google, GoogleOAuthController $oauth): View|RedirectResponse
    {
        if ($request->query->has('code') || $request->query->has('error') || $request->query->has('state')) {
            return $oauth->callback($request, $google);
        }

        return view('refresh', [
            'log' => (array) $request->session()->get('refresh_log', []),
            'googleConfigured' => $google->isConfigured(),
            'googleConnected' => $google->hasToken(),
            'redirectUri' => $google->redirectUri(),
        ]);
    }

    public function store(ReportRefresher $refresher): RedirectResponse
    {
        @set_time_limit(300);

        return redirect()->route('refresh.show')->with('refresh_log', $refresher->run());
    }
}

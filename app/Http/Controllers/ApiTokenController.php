<?php

namespace App\Http\Controllers;

use App\Services\ApiToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ApiTokenController extends Controller
{
    public function show(Request $request, ApiToken $tokens): View
    {
        return view('settings.api', [
            'hasToken' => $tokens->exists(),
            'plainToken' => $request->session()->get('plain_api_token'),
        ]);
    }

    public function store(ApiToken $tokens): RedirectResponse
    {
        return redirect()->route('api-token.show')
            ->with('plain_api_token', $tokens->generate())
            ->with('status', 'New API token generated. Copy it now: it will not be shown again.');
    }

    public function destroy(ApiToken $tokens): RedirectResponse
    {
        $tokens->revoke();

        return redirect()->route('api-token.show')->with('status', 'API token revoked.');
    }
}

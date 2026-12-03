<?php

namespace App\Http\Controllers\Rewarded;

use App\Http\Controllers\Controller;
use App\Models\RewardedSource;
use App\Models\RewardedZone;
use App\Services\Rewarded\AdnetworkClient;
use App\Services\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Connects this adserver to a Liberty ad network: one-click "Connect" (the
 * network's authorization flow with PKCE, PROTOCOL.md §9) or a pasted key.
 */
class LibertyConnectionController extends Controller
{
    public const SESSION_KEY = 'liberty_connect';

    /**
     * Starts the Connect flow: off to the network to sign in and approve.
     *
     * Answers with a page that follows a link rather than a redirect: the admin
     * CSP's form-action only allows this site, and browsers apply it to a form
     * submission's redirects too, while the network can be any host.
     */
    public function connect(Request $request): View
    {
        $url = rtrim($request->validate(['url' => ['required', 'url:https,http', 'max:255', $this->httpsRule()]])['url'], '/');
        $verifier = Str::random(64);
        $state = Str::random(40);
        $request->session()->put(self::SESSION_KEY, ['url' => $url, 'state' => $state, 'verifier' => $verifier]);

        $authorizeUrl = $url.'/connect/authorize?'.http_build_query([
            'client_name' => config('app.name', 'GreenRobot Adserver'),
            'redirect_uri' => route('liberty-network.callback'),
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]);

        return view('settings.liberty-connect', [
            'title' => 'Connecting…',
            'authorizeUrl' => $authorizeUrl,
            'host' => parse_url($url, PHP_URL_HOST),
        ]);
    }

    /** The network sends the admin back here with a one-time code. */
    public function callback(Request $request, Settings $settings, AdnetworkClient $network): RedirectResponse
    {
        $pending = $request->session()->pull(self::SESSION_KEY);
        $fail = fn (string $message) => redirect()->route('liberty-network.edit')->withErrors(['connection' => $message]);

        if (! is_array($pending) || ! is_string($request->query('state'))
            || ! hash_equals($pending['state'], $request->query('state'))) {
            return $fail('The connection request expired or did not match. Please try again.');
        }
        if ($request->query('error')) {
            return $fail('The connection was cancelled on the network.');
        }

        try {
            $response = Http::timeout(15)->acceptJson()->asJson()
                ->post($network->baseUrlFor($pending['url']).'/api/v1/connect/token', [
                    'code' => (string) $request->query('code'),
                    'redirect_uri' => route('liberty-network.callback'),
                    'code_verifier' => $pending['verifier'],
                ]);
        } catch (Throwable $e) {
            return $fail('Could not reach the network: '.$e->getMessage());
        }
        if (! $response->successful() || ! is_string($response->json('access_token'))) {
            return $fail('The network did not accept the connection (HTTP '.$response->status().').');
        }

        $settings->put(Settings::ADNETWORK_CONNECTION, [
            'url' => $pending['url'],
            'api_key' => $response->json('access_token'),
            'publisher' => $response->json('publisher'),
            'network_name' => $response->json('network.name'),
            'via' => 'connect',
        ]);
        $network->status(fresh: true);

        return redirect()->route('liberty-network.edit')->with('status',
            'Connected to '.($response->json('network.name') ?: 'the network').' as '.$response->json('publisher.email').'. Next: set up a game.');
    }

    public function disconnect(Settings $settings, AdnetworkClient $network): RedirectResponse
    {
        $connection = $settings->array(Settings::ADNETWORK_CONNECTION);
        $revoked = ($connection['via'] ?? null) !== 'connect' || $network->revokeToken();
        // Kept as an explicit state so ADNETWORK_URL / ADNETWORK_API_KEY do not silently reconnect.
        $settings->put(Settings::ADNETWORK_CONNECTION, ['disconnected' => true]);
        $network->status(fresh: true);

        $redirect = redirect()->route('liberty-network.edit')->with('status', 'Disconnected from the Liberty network.');

        return $revoked ? $redirect : $redirect->withErrors(['connection' => 'The network could not be reached to revoke this adserver\'s key. '
            .'Disconnect "'.config('app.name').'" under Connected apps on the network\'s Account page'.(isset($connection['url']) ? ' ('.$connection['url'].')' : '').'.']);
    }

    public function edit(AdnetworkClient $network): View
    {
        return view('settings.liberty', [
            'title' => 'Liberty network',
            'url' => $network->publicUrl(),
            'defaultUrl' => config('adserver.adnetwork_default_url'),
            'connection' => app(Settings::class)->array(Settings::ADNETWORK_CONNECTION),
            'hasKey' => $network->apiKey() !== null,
            'status' => $network->status(),
            'zones' => RewardedZone::query()->orderBy('name')->get(),
            'usedUnits' => RewardedSource::query()->whereNotNull('network_unit_key')->with('zone')->get()->groupBy('network_unit_key'),
        ]);
    }

    public function update(Request $request, Settings $settings, AdnetworkClient $network): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['required', 'url:https,http', 'max:255', $this->httpsRule()],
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

    /** Public networks must use https: the code, PKCE verifier and token travel to them. */
    private function httpsRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if (is_string($value) && ! AdnetworkClient::isAllowedNetworkUrl($value)) {
                $fail('The network URL must use https (plain http only for localhost or *.test during development).');
            }
        };
    }
}

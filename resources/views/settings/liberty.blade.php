@extends('layouts.app', ['title' => 'Liberty network'])

@section('content')
<div class="row g-4">
    <div class="col-xl-6">
        @if (! $status['configured'])
            <div class="card border-primary">
                <div class="card-body">
                    <h2 class="h5">Connect to the Liberty Ad Network</h2>
                    <p>Sign in (or sign up) on the network as a publisher and approve this adserver. That's all: no keys to copy.
                        Then set up a game here and its rewarded ads fill from the network.</p>
                    <form method="POST" action="{{ route('liberty-network.connect') }}" class="d-flex gap-2 flex-wrap">
                        @csrf
                        <input class="form-control" style="max-width: 320px" type="url" name="url" value="{{ old('url', $defaultUrl) }}" required aria-label="Network URL">
                        <button class="btn btn-primary">Connect</button>
                    </form>
                    <div class="form-text">Any Liberty network works; <code>{{ $defaultUrl }}</code> is the default.</div>
                </div>
            </div>
        @else
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    Connection
                    @if ($status['ok'])<span class="badge text-bg-success">Connected</span>@else<span class="badge text-bg-danger">Problem</span>@endif
                </div>
                <div class="card-body">
                    @unless ($status['ok'])<div class="alert alert-danger py-2">{{ $status['error'] }}</div>@endunless
                    <p class="mb-1"><code>{{ $url }}</code></p>
                    @if (! empty($connection['publisher']['email']))
                        <p class="mb-3">Publisher account: <strong>{{ $connection['publisher']['email'] }}</strong></p>
                    @endif
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="{{ route('games.create') }}" class="btn btn-primary">Set up a game</a>
                        <form method="POST" action="{{ route('liberty-network.test') }}">@csrf<button class="btn btn-outline-secondary">Test again</button></form>
                        <form method="POST" action="{{ route('liberty-network.disconnect') }}" data-confirm="Disconnect from the network? Rewarded zones stop filling from it.">
                            @csrf @method('DELETE')<button class="btn btn-outline-danger">Disconnect</button>
                        </form>
                    </div>
                </div>
            </div>
        @endif

        <details class="mt-3">
            <summary class="small text-secondary">Advanced: connect with an API key instead</summary>
            <form method="POST" action="{{ route('liberty-network.update') }}" class="card card-body mt-2">
                @csrf @method('PUT')
                <label class="form-label" for="url">Network URL</label>
                <input class="form-control mb-3" type="url" id="url" name="url" value="{{ old('url', $url ?? $defaultUrl) }}" required>
                <label class="form-label" for="api_key">Publisher API key</label>
                <input class="form-control mb-1" type="password" id="api_key" name="api_key" autocomplete="off" placeholder="{{ $hasKey ? '•••••••• (saved; leave empty to keep)' : 'from the network’s Account page' }}">
                <div class="form-text mb-3">Stored encrypted, never shown again.</div>
                <div><button class="btn btn-outline-primary">Save and test</button></div>
            </form>
        </details>
    </div>
    <div class="col-xl-6">
        <div class="card h-100">
            <div class="card-header">How it works</div>
            <div class="card-body small">
                <ol class="mb-2">
                    <li><strong>Connect</strong> this adserver to a Liberty network (one click, you approve on the network).</li>
                    <li><strong>Set up a game</strong>: creates the app and a rewarded ad unit on the network and a rewarded zone here.</li>
                    <li>Put the zone key (<code>rz_…</code>) in your game with the <a href="https://github.com/greenrobotllc/liberty-ads-sdk">LibertyAds SDK</a>.</li>
                </ol>
                <p class="mb-0">The network reviews new apps before serving its ads; meanwhile, or whenever it has nothing,
                    the zone falls back to your house ads. Earnings are imported hourly. AdMob units can be added too
                    (iOS/Android) from the <a href="{{ route('admob.edit') }}">AdMob</a> page.</p>
            </div>
        </div>
    </div>
</div>

@if ($status['ok'])
    <h2 class="h5 mt-4">Your units on the network</h2>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Unit</th><th>Format</th><th>Site / app</th><th>Key</th><th>Used in</th><th></th></tr></thead>
            <tbody>
            @forelse ($status['units'] as $unit)
                <tr>
                    <td>{{ $unit['name'] ?? '' }} @if (! ($unit['approved'] ?? true))<span class="badge text-bg-warning" title="The network serves ads only on approved sites">site pending approval</span>@endif</td>
                    <td>{{ ucfirst($unit['format'] ?? '') }} @if (($unit['format'] ?? '') === 'rewarded')<span class="text-secondary small">· {{ $unit['reward_amount'] ?? '' }} {{ $unit['reward_type'] ?? '' }}</span>@endif</td>
                    <td>{{ $unit['site'] ?? '' }} <span class="text-secondary small">{{ $unit['platform'] ?? '' }}</span></td>
                    <td><code class="small">{{ $unit['key'] ?? '' }}</code></td>
                    <td class="small">
                        @foreach ($usedUnits->get($unit['key'] ?? '', []) as $source)
                            <a href="{{ route('rewarded-zones.edit', $source->zone) }}">{{ $source->zone->name }}</a>@if (! $loop->last), @endif
                        @endforeach
                    </td>
                    <td class="text-end text-nowrap">
                        @if (($unit['format'] ?? '') === 'rewarded')
                            @if ($zones->isNotEmpty())
                                <form method="POST" class="d-inline-flex gap-1" data-add-unit>
                                    @csrf
                                    <input type="hidden" name="type" value="liberty">
                                    <input type="hidden" name="name" value="Liberty: {{ $unit['name'] ?? '' }}">
                                    <input type="hidden" name="network_unit_key" value="{{ $unit['key'] }}">
                                    <input type="hidden" name="priority" value="10">
                                    <input type="hidden" name="weight" value="1">
                                    <input type="hidden" name="enabled" value="1">
                                    <input type="hidden" name="allow_exchange" value="1">
                                    <select class="form-select form-select-sm" aria-label="Rewarded zone" required
                                            data-form-action="{{ str_replace('/0/', '/__ID__/', route('rewarded-sources.store', 0)) }}">
                                        <option value="">Add to zone…</option>
                                        @foreach ($zones as $zone)
                                            <option value="{{ $zone->id }}">{{ $zone->name }}</option>
                                        @endforeach
                                    </select>
                                    <button class="btn btn-sm btn-outline-primary">Add</button>
                                </form>
                            @else
                                <a href="{{ route('rewarded-zones.index') }}" class="btn btn-sm btn-outline-primary">Create a zone first</a>
                            @endif
                        @else
                            <a href="{{ route('ads.liberty.index') }}?unit={{ urlencode($unit['key'] ?? '') }}" class="btn btn-sm btn-outline-secondary">Add as banner ad</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-secondary">The network lists no units for this publisher yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endif
@endsection

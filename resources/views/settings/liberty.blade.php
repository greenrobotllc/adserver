@extends('layouts.app', ['title' => 'Liberty network'])

@section('content')
<div class="row g-4">
    <div class="col-xl-5">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                Connection
                @if (! $status['configured'])
                    <span class="badge text-bg-secondary">Not connected</span>
                @elseif ($status['ok'])
                    <span class="badge text-bg-success">Connected</span>
                @else
                    <span class="badge text-bg-danger">Problem</span>
                @endif
            </div>
            <form method="POST" action="{{ route('liberty-network.update') }}" class="card-body">
                @csrf @method('PUT')
                @if ($status['configured'] && ! $status['ok'])
                    <div class="alert alert-danger py-2">{{ $status['error'] }}</div>
                @endif
                <label class="form-label" for="url">Network URL</label>
                <input class="form-control mb-3" type="url" id="url" name="url" value="{{ old('url', $url) }}" placeholder="https://network.example.com" required>
                <label class="form-label" for="api_key">Publisher API key</label>
                <input class="form-control mb-1" type="password" id="api_key" name="api_key" autocomplete="off" placeholder="{{ $hasKey ? '•••••••• (saved; leave empty to keep)' : 'paste the key' }}">
                <div class="form-text mb-3">From the network's <em>Account</em> page. Stored encrypted, never shown again.</div>
                <div class="d-flex gap-2">
                    <button class="btn btn-primary">Save and test</button>
                </div>
            </form>
            @if ($status['configured'])
                <form method="POST" action="{{ route('liberty-network.test') }}" class="card-footer">
                    @csrf
                    <button class="btn btn-sm btn-outline-secondary">Test again</button>
                </form>
            @endif
        </div>
    </div>
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header">How the two fit together</div>
            <div class="card-body small">
                <p>This adserver is a <strong>publisher</strong> on a <a href="https://github.com/greenrobotllc/adnetwork">Liberty Ad Network</a>.
                    One API key lets it:</p>
                <ul>
                    <li>fill <strong>rewarded zones</strong> from the network server to server (your games only talk to this adserver);</li>
                    <li>list your network <strong>units</strong> here, so you never copy ids;</li>
                    <li>import <strong>revenue</strong> hourly: rewarded per unit (for eCPM ordering) and banner RPM (for zone weights).</li>
                </ul>
                <ol class="mb-0">
                    <li>On the network: sign in, add your game under <em>Sites / Apps</em> (platform macOS, iOS, …) and create an ad unit with format <em>Rewarded</em>.</li>
                    <li>On the network's <em>Account</em> page: create an API key; paste it here with the network's URL.</li>
                    <li>Below: add the unit to a rewarded zone. Put the zone key (<code>rz_…</code>) in your game.</li>
                </ol>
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

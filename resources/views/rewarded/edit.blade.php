@extends('layouts.app', ['title' => $title])

@section('content')
@php($money = fn ($micros) => '$'.number_format(((int) $micros) / 1_000_000, 2))
<div class="row g-4">
    <div class="col-xl-7">
        <div class="card">
            <div class="card-header">Zone settings</div>
            <form method="POST" action="{{ route('rewarded-zones.update', $zone) }}" class="card-body">
                @csrf @method('PUT')
                @include('rewarded._zone_fields')
                <div class="d-flex gap-2 mt-3">
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
            <div class="card-footer d-flex gap-2">
                <form method="POST" action="{{ route('rewarded-zones.destroy', $zone) }}" data-confirm="Delete this zone and its sources? Games using its key will get no ads.">
                    @csrf @method('DELETE')
                    <button class="btn btn-sm btn-outline-danger">Delete zone</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="card">
            <div class="card-header">Use it in a game</div>
            <div class="card-body">
                <p class="mb-1">Zone key: <code id="zone-key">{{ $zone->public_key }}</code>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-copy-target="#zone-key">Copy</button></p>
                <pre class="bg-light border rounded p-2 small mb-2">// Swift (macOS / iOS)
LibertyAds.configure(serverURL: URL(string: "{{ url('/') }}")!)
let ad = RewardedAd(unitID: "{{ $zone->public_key }}")
try await ad.load()
if case .rewarded(let r) = try await ad.present() { coins += r.amount }</pre>
                <pre class="bg-light border rounded p-2 small mb-2">// JavaScript (web / Capacitor)
const ad = new RewardedAd({ serverURL: '{{ url('/') }}', unitID: '{{ $zone->public_key }}' });
await ad.load();
const r = await ad.show(); if (r.rewarded) coins += r.reward.amount;</pre>
                <details>
                    <summary>Callback / receipt secret</summary>
                    <p class="small mt-2 mb-1">Verifies the server-side callback and the client receipt (HMAC-SHA256). Keep it on your game server only.</p>
                    <code class="d-block text-break mb-2">{{ $zone->secret }}</code>
                    <form method="POST" action="{{ route('rewarded-zones.secret', $zone) }}" data-confirm="Rotate the secret? Your callback verifier must be updated.">
                        @csrf
                        <button class="btn btn-sm btn-outline-warning">Rotate secret</button>
                    </form>
                </details>
            </div>
        </div>
    </div>
</div>

<h2 class="h5 mt-4">Waterfall</h2>
<p class="text-secondary small">Sources are tried in this order until one has an ad{{ $zone->auto_order ? ' (ordered by measured eCPM, then priority)' : ' (lower priority first; weight breaks ties at random)' }}. Last 7 days.</p>
@if ($unitsError)<div class="alert alert-warning">{{ $unitsError }}</div>@endif
<div class="table-responsive">
    <table class="table align-middle">
        <thead><tr><th>Priority</th><th>Source</th><th>Type</th><th class="text-end">Fills</th><th class="text-end">Completions</th><th class="text-end">Clicks</th><th class="text-end">Revenue</th><th class="text-end">eCPM</th><th></th></tr></thead>
        <tbody>
        @forelse ($zone->sources as $source)
            @php($s = $stats[$source->id] ?? null)
            <tr @class(['text-secondary' => ! $source->enabled])>
                <td>{{ $source->priority }}</td>
                <td>{{ $source->name }} @unless ($source->enabled)<span class="badge text-bg-secondary">off</span>@endunless</td>
                <td>{{ $source->type->label() }}</td>
                <td class="text-end">{{ number_format((int) ($s->fills ?? 0)) }}</td>
                <td class="text-end">{{ number_format((int) ($s->completions ?? 0)) }}</td>
                <td class="text-end">{{ number_format((int) ($s->clicks ?? 0)) }}</td>
                <td class="text-end">{{ $money($s->revenue ?? 0) }}</td>
                <td class="text-end">{{ ($s->fills ?? 0) > 0 ? $money(intdiv((int) $s->revenue * 1000, (int) $s->fills)) : '–' }}</td>
                <td class="text-end text-nowrap">
                    <form method="POST" action="{{ route('rewarded-sources.destroy', [$zone, $source]) }}" class="d-inline" data-confirm="Remove this source?">
                        @csrf @method('DELETE')
                        <button class="btn btn-sm btn-outline-danger">Remove</button>
                    </form>
                </td>
            </tr>
            <tr>
                <td colspan="9" class="border-top-0 pt-0">
                    <details>
                        <summary class="small">Edit</summary>
                        <form method="POST" action="{{ route('rewarded-sources.update', [$zone, $source]) }}" enctype="multipart/form-data" class="border rounded p-3 mt-2">
                            @csrf @method('PUT')
                            @include('rewarded._source_fields', ['type' => $source->type, 'prefix' => 's'.$source->id])
                            <button class="btn btn-primary btn-sm mt-3">Save source</button>
                        </form>
                    </details>
                </td>
            </tr>
        @empty
            <tr><td colspan="9" class="text-secondary">No sources yet: this zone answers "no ad" until you add one.</td></tr>
        @endforelse
        @if (isset($stats[0]))
            <tr class="text-secondary"><td></td><td colspan="2">No fill</td><td colspan="6">{{ number_format((int) $stats[0]->requests) }} requests</td></tr>
        @endif
        </tbody>
    </table>
</div>

<h2 class="h5 mt-4">Add a source</h2>
@foreach ($types as $type)
    <details class="card mb-2" @if ($loop->first && $zone->sources->isEmpty()) open @endif>
        <summary class="card-header">{{ $type->label() }}</summary>
        <div class="card-body">
            @if ($type === \App\Enums\RewardedSourceType::Liberty && ! $networkConfigured)
                <p class="text-secondary">Connect a Liberty network first on the <a href="{{ route('liberty-network.edit') }}">Liberty Network</a> page; then its rewarded units can be picked from a list.</p>
            @endif
            <form method="POST" action="{{ route('rewarded-sources.store', $zone) }}" enctype="multipart/form-data">
                @csrf
                @include('rewarded._source_fields', ['type' => $type, 'source' => null, 'prefix' => 'new-'.$type->value])
                <button class="btn btn-primary mt-3">Add {{ strtolower($type->label()) }}</button>
            </form>
        </div>
    </details>
@endforeach
@endsection

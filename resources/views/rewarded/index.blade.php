@extends('layouts.app', ['title' => 'Rewarded Zones'])

@section('content')
<p class="text-secondary">A rewarded zone is what a game asks for when the player chooses to watch an ad for a reward.
Each zone tries its sources in order (the Liberty network, your own house / cross-promo ads, and on iOS/Android
client SDK networks) and serves the first that has an ad. Games use the
<a href="https://github.com/greenrobotllc/liberty-ads-sdk">LibertyAds SDK</a> (Swift for macOS/iOS, JavaScript for web and Capacitor).</p>

<div class="card mb-4">
    <div class="card-header">New rewarded zone</div>
    <form method="POST" action="{{ route('rewarded-zones.store') }}" class="card-body">
        @csrf
        @include('rewarded._zone_fields')
        <button type="submit" class="btn btn-primary mt-3">Create rewarded zone</button>
    </form>
</div>

<div class="table-responsive">
    <table class="table table-hover align-middle">
        <thead><tr><th>Name</th><th>Key</th><th>Reward</th><th>Sources</th><th class="text-end">Requests (7d)</th><th class="text-end">Fill</th><th class="text-end">Completions</th><th class="text-end">Revenue</th><th></th></tr></thead>
        <tbody>
        @forelse ($zones as $zone)
            @php($s = $stats[$zone->id] ?? null)
            <tr @class(['text-secondary' => ! $zone->enabled])>
                <td>{{ $zone->name }} @unless ($zone->enabled)<span class="badge text-bg-secondary">off</span>@endunless</td>
                <td><code>{{ $zone->public_key }}</code></td>
                <td>{{ $zone->reward_amount }} {{ $zone->reward_type }}</td>
                <td>{{ $zone->sources_count }}</td>
                <td class="text-end">{{ number_format((int) ($s->requests ?? 0)) }}</td>
                <td class="text-end">{{ ($s->requests ?? 0) > 0 ? round(100 * $s->fills / $s->requests).'%' : '–' }}</td>
                <td class="text-end">{{ number_format((int) ($s->completions ?? 0)) }}</td>
                <td class="text-end">${{ number_format(((int) ($s->revenue ?? 0)) / 1_000_000, 2) }}</td>
                <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('rewarded-zones.edit', $zone) }}">Open</a></td>
            </tr>
        @empty
            <tr><td colspan="9" class="text-secondary">No rewarded zones yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection

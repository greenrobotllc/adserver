@extends('layouts.app', ['title' => 'Dashboard'])

@section('content')
<div class="row g-3 mb-4">
    @foreach ($networks as $network)
        <div class="col-md-4">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-secondary small">{{ $network['label'] }}</div>
                    @if ($network['configured'] && $network['row'])
                        <div class="fs-3 fw-semibold">${{ number_format((float) $network['row']->last_rpm, 3) }}</div>
                        <div class="small text-secondary">Updated {{ $network['row']->updated_at }}</div>
                    @else
                        <div class="fs-5">Not configured yet</div>
                    @endif
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header">AdSense publisher ID (for RPM)</div>
            <form method="POST" action="{{ route('accounts.update', 'adsense') }}" class="card-body">
                @csrf @method('PUT')
                <label for="adsense_pub" class="form-label">Publisher ID</label>
                <input type="text" name="adsense_pub" id="adsense_pub" class="form-control mb-3" value="{{ old('adsense_pub', $adsensePub) }}" placeholder="pub-xxxxxxxxxxxxxxxx">
                <button type="submit" class="btn btn-primary">Save</button>
            </form>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header">LifeStreet Media login (for RPM)</div>
            <form method="POST" action="{{ route('accounts.update', 'lsm') }}" class="card-body">
                @csrf @method('PUT')
                <label for="lsm_email" class="form-label">Email</label>
                <input type="email" name="lsm_email" id="lsm_email" class="form-control mb-2" value="{{ old('lsm_email', $lsmEmail) }}" autocomplete="off">
                <label for="lsm_pass" class="form-label">Password</label>
                <input type="password" name="lsm_pass" id="lsm_pass" class="form-control mb-1" autocomplete="new-password"
                       placeholder="{{ $lsmPasswordSet ? 'Saved - leave blank to keep' : '' }}">
                <div class="form-text mb-3">Stored encrypted; never displayed.</div>
                <button type="submit" class="btn btn-primary">Save</button>
            </form>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                Liberty ad network
                <a href="{{ route('liberty-network.edit') }}" class="small">Manage</a>
            </div>
            <div class="card-body">
                @if (! $liberty['configured'])
                    <p class="mb-2">Not connected.</p>
                    <a href="{{ route('liberty-network.edit') }}" class="btn btn-primary btn-sm">Connect a network</a>
                @elseif ($liberty['ok'])
                    <p class="mb-1"><span class="badge text-bg-success">Connected</span> <code>{{ $liberty['url'] }}</code></p>
                    <p class="small text-secondary mb-0">
                        {{ collect($liberty['units'])->where('format', 'rewarded')->count() }} rewarded and
                        {{ collect($liberty['units'])->where('format', 'banner')->count() }} banner unit(s).
                        One key powers rewarded mediation, the unit lists and the hourly RPM import.
                    </p>
                @else
                    <p class="mb-1"><span class="badge text-bg-danger">Connection problem</span> <code>{{ $liberty['url'] }}</code></p>
                    <p class="small text-danger mb-0">{{ $liberty['error'] }}</p>
                @endif
            </div>
        </div>
    </div>
</div>

@php($rs = $rewarded->stats)
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        Rewarded ads, last 7 days
        <a href="{{ route('rewarded-zones.index') }}" class="small">{{ $rewarded->zones }} active zone(s)</a>
    </div>
    <div class="card-body row text-center g-3">
        <div class="col"><div class="text-secondary small">Requests</div><div class="fs-4">{{ number_format((int) $rs->requests) }}</div></div>
        <div class="col"><div class="text-secondary small">Fill rate</div><div class="fs-4">{{ $rs->requests > 0 ? round(100 * $rs->fills / $rs->requests).'%' : '–' }}</div></div>
        <div class="col"><div class="text-secondary small">Completed views</div><div class="fs-4">{{ number_format((int) $rs->completions) }}</div></div>
        <div class="col"><div class="text-secondary small">Network revenue</div><div class="fs-4">${{ number_format(((int) $rs->revenue) / 1_000_000, 2) }}</div></div>
    </div>
</div>

<div class="card">
    <div class="card-header">Top 10 custom ads by RPM</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead><tr><th>ID</th><th>Name</th><th>Slug</th><th>RPM</th><th>Last updated</th></tr></thead>
            <tbody>
            @forelse ($topCustomAds as $ad)
                <tr>
                    <td>{{ $ad->id }}</td>
                    <td><a href="{{ route('ads.custom.edit', $ad) }}">{{ $ad->name }}</a></td>
                    <td><code>{{ $ad->slug }}</code></td>
                    <td>${{ $ad->rpm }}</td>
                    <td>{{ $ad->updated_at }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-secondary">No custom ads yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

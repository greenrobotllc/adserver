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
            <div class="card-header">Liberty ad network publisher API</div>
            <form method="POST" action="{{ route('accounts.update', 'liberty') }}" class="card-body">
                @csrf @method('PUT')
                <label for="liberty_id" class="form-label">Publisher (user) ID</label>
                <input type="text" name="liberty_id" id="liberty_id" class="form-control mb-2" value="{{ old('liberty_id', $libertyId) }}">
                <label for="liberty_key" class="form-label">Publisher API key</label>
                <input type="password" name="liberty_key" id="liberty_key" class="form-control mb-1" autocomplete="new-password"
                       placeholder="{{ $libertyKeySet ? 'Saved - leave blank to keep' : '' }}">
                <div class="form-text mb-3">Reports are pulled from <code>{{ config('adserver.adnetwork_url') ?? 'ADNETWORK_URL (not set)' }}</code>.</div>
                <button type="submit" class="btn btn-primary">Save</button>
            </form>
        </div>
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

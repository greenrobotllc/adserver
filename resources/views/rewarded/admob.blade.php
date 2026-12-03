@extends('layouts.app', ['title' => 'AdMob'])

@section('content')
<p class="text-secondary">Add your AdMob rewarded ad units to rewarded zones. AdMob only has SDKs for iOS and Android, so
these sources are offered to those apps (which run the Google Mobile Ads SDK) and never to Mac games. Earnings are imported
every hour for eCPM ordering. Each AdMob unit can be used in one zone (AdMob reports in your account's time zone, so a unit's
earnings cannot be divided between zones); create one AdMob unit per zone.</p>
@error('unit_id')<div class="alert alert-danger">{{ $message }}</div>@enderror

@if (! $googleConfigured)
    <div class="alert alert-info">First save your Google OAuth client on the <a href="{{ route('google.console.edit') }}">Google API</a> page
        (enable the <em>AdMob API</em> for that project in the Google Cloud console).</div>
@elseif (! $ready)
    <div class="card card-body mb-3" style="max-width: 640px">
        <p class="mb-2">{{ $googleConnected ? 'Your Google connection predates AdMob support: reconnect to grant read-only AdMob access.' : 'Connect the Google account that owns your AdMob account (read-only).' }}</p>
        <form method="POST" action="{{ route('google.connect') }}">
            @csrf
            <input type="hidden" name="return" value="admob">
            <button class="btn btn-primary">{{ $googleConnected ? 'Reconnect Google account' : 'Connect Google account' }}</button>
        </form>
    </div>
@endif

@if ($error)<div class="alert alert-danger">AdMob API: {{ $error }}</div>@endif

@if ($ready)
    <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="h5 mb-0">Rewarded ad units in AdMob</h2>
        <a href="https://apps.admob.com/" class="small" rel="noopener" target="_blank">Create one in the AdMob console</a>
    </div>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Unit</th><th>App</th><th>Platform</th><th>Ad unit id</th><th>Used in</th><th></th></tr></thead>
            <tbody>
            @forelse ($units as $unit)
                <tr>
                    <td>{{ $unit['name'] }} <span class="text-secondary small">{{ strtolower(str_replace('_', ' ', $unit['format'])) }}</span></td>
                    <td>{{ $unit['app_name'] }}</td>
                    <td>{{ $unit['platform'] === 'ios' ? 'iOS' : ucfirst($unit['platform']) }}</td>
                    <td><code class="small">{{ $unit['unit_id'] }}</code></td>
                    <td class="small">
                        @foreach ($used->get($unit['unit_id'], []) as $source)
                            <a href="{{ route('rewarded-zones.edit', $source->zone) }}">{{ $source->zone->name }}</a>@if (! $loop->last), @endif
                        @endforeach
                    </td>
                    <td class="text-end">
                        @if ($zones->isNotEmpty() && in_array($unit['platform'], ['ios', 'android'], true))
                            <form method="POST" action="{{ route('admob.add') }}" class="d-inline-flex gap-1">
                                @csrf
                                <input type="hidden" name="unit_id" value="{{ $unit['unit_id'] }}">
                                <input type="hidden" name="name" value="{{ $unit['name'] }}">
                                <input type="hidden" name="platform" value="{{ $unit['platform'] }}">
                                <select name="zone_id" class="form-select form-select-sm" aria-label="Rewarded zone" required>
                                    <option value="">Add to zone…</option>
                                    @foreach ($zones as $zone)<option value="{{ $zone->id }}">{{ $zone->name }}</option>@endforeach
                                </select>
                                <button class="btn btn-sm btn-outline-primary">Add</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-secondary">No rewarded ad units in this AdMob account yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endif
@endsection

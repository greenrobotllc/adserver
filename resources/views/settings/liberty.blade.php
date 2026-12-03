@extends('layouts.app', ['title' => 'Liberty network'])

@section('content')
<p>Connect this adserver to a <a href="https://github.com/greenrobotllc/adnetwork">Liberty Ad Network</a> as a publisher.
With the connection, rewarded zones can fill from the network server to server, its rewarded units can be picked from a list,
and its earnings are imported every hour for eCPM ordering and reports.</p>
<ol class="small text-secondary">
    <li>On the network, sign in as the publisher, add your app as a site and create a <em>rewarded</em> ad unit.</li>
    <li>On the network's Account page, create an API key and paste it below.</li>
    <li>Add the unit to a rewarded zone here as a <em>Liberty Ad Network</em> source.</li>
</ol>

<form method="POST" action="{{ route('liberty-network.update') }}" class="card card-body mb-3" style="max-width: 720px">
    @csrf @method('PUT')
    <label class="form-label" for="url">Network URL</label>
    <input class="form-control mb-3" type="url" id="url" name="url" value="{{ old('url', $url) }}" placeholder="https://network.example.com" required>
    <label class="form-label" for="api_key">Publisher API key</label>
    <input class="form-control mb-1" type="password" id="api_key" name="api_key" autocomplete="off" placeholder="{{ $hasKey ? '•••••••• (saved; leave empty to keep)' : 'paste the key' }}">
    <div class="form-text mb-3">Stored encrypted. Never shown again.</div>
    <div><button class="btn btn-primary">Save</button></div>
</form>

<form method="POST" action="{{ route('liberty-network.test') }}">
    @csrf
    <button class="btn btn-outline-secondary" @disabled(! $url || ! $hasKey)>Test connection</button>
</form>

@if ($units)
    <table class="table table-sm mt-3" style="max-width: 900px">
        <thead><tr><th>Unit</th><th>Key</th><th>Format</th><th>Site / app</th><th>Platform</th></tr></thead>
        <tbody>
        @foreach ($units as $unit)
            <tr><td>{{ $unit['name'] ?? '' }}</td><td><code>{{ $unit['key'] ?? '' }}</code></td><td>{{ $unit['format'] ?? '' }}</td><td>{{ $unit['site'] ?? '' }}</td><td>{{ $unit['platform'] ?? '' }}</td></tr>
        @endforeach
        </tbody>
    </table>
@endif
@endsection

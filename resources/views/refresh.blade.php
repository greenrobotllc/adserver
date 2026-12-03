@extends('layouts.app', ['title' => 'Refresh reports'])

@section('content')
<p>Imports RPM and earnings from the configured providers (LifeStreet, AdSense, Liberty) and recalculates the zone weights.
   This also runs hourly via <code>php artisan schedule:run</code> (<code>adserver:refresh-reports</code>).</p>

<form method="POST" action="{{ route('refresh.run') }}" class="mb-4">
    @csrf
    <button type="submit" class="btn btn-primary">Refresh now</button>
</form>

@if ($log)
    <div class="card mb-4">
        <div class="card-header">Last run</div>
        <ul class="list-group list-group-flush">
            @foreach ($log as $line)
                <li class="list-group-item small">{{ $line }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="card">
    <div class="card-header">Google AdSense connection</div>
    <div class="card-body">
        @if (! $googleConfigured)
            <p class="mb-0">Save your OAuth client JSON under <a href="{{ route('google.console.edit') }}">Google API</a> first.</p>
        @elseif ($googleConnected)
            <p>Connected. Reports use the AdSense Management API v2.</p>
            <form method="POST" action="{{ route('google.disconnect') }}" data-confirm="Disconnect the Google account?">
                @csrf
                <button type="submit" class="btn btn-outline-danger btn-sm">Disconnect Google account</button>
            </form>
        @else
            <p>Not connected. Authorized redirect URI to register in the Google Cloud console: <code>{{ $redirectUri }}</code></p>
            <form method="POST" action="{{ route('google.connect') }}">
                @csrf
                <button type="submit" class="btn btn-success btn-sm">Connect Google account</button>
            </form>
        @endif
    </div>
</div>
@endsection

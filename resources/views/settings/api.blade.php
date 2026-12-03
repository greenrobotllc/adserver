@extends('layouts.app', ['title' => 'API token'])

@section('content')
<p>The API lets other systems update the RPM of a custom ad (identified by its slug).</p>

@if ($plainToken)
    <div class="alert alert-success">
        <div>Your new API token (shown once):</div>
        <code id="api-token">{{ $plainToken }}</code>
        <button type="button" class="btn btn-sm btn-outline-success ms-2" data-copy-target="#api-token">Copy</button>
    </div>
@endif

<p>Status: <strong>{{ $hasToken ? 'token configured' : 'no token (API disabled)' }}</strong></p>
<div class="d-flex gap-2 mb-4">
    <form method="POST" action="{{ route('api-token.store') }}" @if ($hasToken) data-confirm="Replace the current token? Existing clients will stop working." @endif>
        @csrf
        <button type="submit" class="btn btn-primary">{{ $hasToken ? 'Regenerate token' : 'Generate token' }}</button>
    </form>
    @if ($hasToken)
        <form method="POST" action="{{ route('api-token.destroy') }}" data-confirm="Revoke the API token?">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn-outline-danger">Revoke</button>
        </form>
    @endif
</div>

<h2 class="h5">Set RPM</h2>
<pre class="bg-light border rounded p-3">POST {{ url('/api/custom-ads') }}/{slug}/rpm
Authorization: Bearer &lt;token&gt;
Content-Type: application/json

{"rpm": 1.25}

200 {"success": "RPM VALUE UPDATED", "slug": "...", "rpm": 1.25}
400 {"error": "Invalid API Request"}   403 {"error": "Invalid API Token"}   404 {"error": "Unknown custom ad"}</pre>

<h2 class="h5">Legacy form endpoint</h2>
<pre class="bg-light border rounded p-3">POST {{ route('api.legacy') }}
action=rpm&amp;addkey=&lt;slug&gt;&amp;value=&lt;rpm&gt;&amp;token=&lt;token&gt;   (or action=verify)</pre>
@endsection

@extends('layouts.app', ['title' => 'Preview: '.$ad->name])

@section('content')
<div class="alert alert-warning">Do not click on your own ads. The preview runs in a sandboxed frame.</div>
<iframe class="ad-preview-frame" sandbox="allow-scripts allow-popups allow-popups-to-escape-sandbox"
        src="{{ route($type->routePrefix().'.frame', $ad) }}" title="Ad preview"></iframe>
<p class="mt-3">
    <a href="{{ route($type->routePrefix().'.edit', $ad) }}" class="btn btn-outline-secondary">Edit</a>
    <a href="{{ route($type->routePrefix().'.index') }}" class="btn btn-link">Back</a>
</p>
@endsection

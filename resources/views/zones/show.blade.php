@extends('layouts.app', ['title' => 'Ad zone: '.$zone->name])

@section('content')
@if ($zone->platform->isMobileApp())
    <p>Configure the {{ $zone->platform->label() }} SDK with this zone URL (returns JSON):</p>
    <pre class="embed-code bg-light border rounded p-3" id="embed-code">{{ route('serve.mobile', $zone) }}</pre>
@else
    <p>Paste this where the ad should appear ({{ $zone->width }}&times;{{ $zone->height }}):</p>
    <pre class="embed-code bg-light border rounded p-3" id="embed-code">{{ '<script type="text/javascript" src="'.route('serve.script', $zone).'"></script>' }}</pre>
@endif
<button type="button" class="btn btn-outline-primary" data-copy-target="#embed-code">Copy to clipboard</button>
<a href="{{ route('zones.index') }}" class="btn btn-link">Back to zones</a>
@endsection

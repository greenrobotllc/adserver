@extends('layouts.app', ['title' => 'Connecting to the Liberty network'])

@section('content')
<div class="card card-body" style="max-width: 560px">
    <p>Continuing to <strong>{{ $host }}</strong> to sign in and approve this adserver…</p>
    <div><a href="{{ $authorizeUrl }}" class="btn btn-primary" data-auto-follow rel="noopener">Continue to {{ $host }}</a></div>
    <p class="small text-secondary mt-3 mb-0">You will come back here once you approve.</p>
</div>
@endsection

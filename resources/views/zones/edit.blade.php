@extends('layouts.app', ['title' => 'Edit ad zone'])

@section('content')
<form method="POST" action="{{ route('zones.update', $zone) }}" class="card card-body">
    @csrf @method('PUT')
    @include('zones._form')
    <div class="mt-3">
        <button type="submit" class="btn btn-primary">Save</button>
        <a href="{{ route('zones.index') }}" class="btn btn-link">Cancel</a>
    </div>
</form>
@endsection

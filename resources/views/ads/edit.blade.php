@extends('layouts.app', ['title' => 'Edit '.$type->label().' ad'])

@section('content')
<form method="POST" action="{{ route($type->routePrefix().'.update', $ad) }}" class="card card-body">
    @csrf @method('PUT')
    @include('ads._common_fields', ['ad' => $ad])
    <div>
        <button type="submit" class="btn btn-primary">Save</button>
        <a href="{{ route($type->routePrefix().'.index') }}" class="btn btn-link">Cancel</a>
    </div>
</form>
@endsection

@extends('layouts.app', ['title' => $type->label().' ads'])

@section('content')
<div class="card mb-4">
    <div class="card-header">New {{ $type->label() }} ad</div>
    <form method="POST" action="{{ route($type->routePrefix().'.store') }}" class="card-body">
        @csrf
        @include('ads._common_fields', ['ad' => null])
        <button type="submit" class="btn btn-primary" @disabled($zones->isEmpty())>Add ad</button>
    </form>
</div>

<div class="table-responsive">
    <table class="table table-hover align-middle">
        <thead>
        <tr><th>ID</th><th>Name</th><th>Zone</th><th>Weight</th><th>Total views</th><th>Last updated</th><th></th></tr>
        </thead>
        <tbody>
        @forelse ($ads as $ad)
            <tr>
                <td>{{ $ad->id }}</td>
                <td>{{ $ad->name }}</td>
                <td>{{ $ad->mapping?->zone?->name ?? '-' }}</td>
                <td>{{ $ad->mapping ? number_format($ad->mapping->weight * 100, 1).'%' : '-' }}</td>
                <td>{{ $ad->views }}</td>
                <td>{{ $ad->updated_at }}</td>
                <td class="text-end text-nowrap">
                    <a href="{{ route($type->routePrefix().'.show', $ad) }}" class="btn btn-sm btn-outline-primary">Preview</a>
                    <a href="{{ route($type->routePrefix().'.edit', $ad) }}" class="btn btn-sm btn-outline-secondary">Edit</a>
                    <form method="POST" action="{{ route($type->routePrefix().'.destroy', $ad) }}" class="d-inline" data-confirm="Delete this ad?">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-secondary">No ads yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection

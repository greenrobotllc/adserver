@extends('layouts.app', ['title' => 'Ad Zones'])

@section('content')
<div class="card mb-4">
    <div class="card-header">New ad zone</div>
    <form method="POST" action="{{ route('zones.store') }}" class="card-body">
        @csrf
        @include('zones._form')
        <button type="submit" class="btn btn-primary mt-3">Create ad zone</button>
    </form>
</div>

<div class="d-flex justify-content-between align-items-center mb-2">
    <h2 class="h5 mb-0">Zones</h2>
    <form method="POST" action="{{ route('weights.recalculate') }}">
        @csrf
        <button type="submit" class="btn btn-sm btn-outline-secondary">Recalculate weights</button>
    </form>
</div>
<div class="table-responsive">
    <table class="table table-hover align-middle">
        <thead><tr><th>ID</th><th>Name</th><th>Platform</th><th>Size</th><th>Ads</th><th></th></tr></thead>
        <tbody>
        @forelse ($zones as $zone)
            <tr>
                <td>{{ $zone->id }}</td>
                <td>{{ $zone->name }}</td>
                <td>{{ $zone->platform->label() }}</td>
                <td>{{ $zone->width }}&times;{{ $zone->height }}</td>
                <td>{{ $zone->mappings_count }}</td>
                <td class="text-end text-nowrap">
                    <a href="{{ route('zones.show', $zone) }}" class="btn btn-sm btn-outline-primary">Code</a>
                    <a href="{{ route('zones.edit', $zone) }}" class="btn btn-sm btn-outline-secondary">Edit</a>
                    <form method="POST" action="{{ route('zones.destroy', $zone) }}" class="d-inline" data-confirm="Delete this zone?">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger" @disabled($zone->mappings_count > 0)>Delete</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-secondary">No zones yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection

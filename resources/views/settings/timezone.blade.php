@extends('layouts.app', ['title' => 'Timezone'])

@section('content')
<p>Used for "today"/"yesterday" in serving counters and reports.</p>
<form method="POST" action="{{ route('timezone.update') }}" class="row g-2">
    @csrf @method('PUT')
    <div class="col-auto">
        <select name="timezone" class="form-select" aria-label="Timezone">
            @foreach ($timezones as $tz)
                <option value="{{ $tz }}" @selected($tz === old('timezone', $current))>{{ $tz }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-auto"><button type="submit" class="btn btn-primary">Save</button></div>
</form>
@endsection

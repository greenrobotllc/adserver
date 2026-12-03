@php($ad ??= null)
<div class="row g-3 mb-3">
    <div class="col-md-6">
        <label for="name" class="form-label">Name</label>
        <input type="text" name="name" id="name" class="form-control" value="{{ old('name', $ad?->name) }}" minlength="3" maxlength="50" required>
    </div>
    <div class="col-md-6">
        <label for="adzone" class="form-label">Ad zone</label>
        <select name="adzone" id="adzone" class="form-select" required>
            @foreach ($zones as $zone)
                <option value="{{ $zone->id }}" @selected((int) old('adzone', $ad?->mapping?->adzone) === $zone->id)>{{ $zone->name }} (#{{ $zone->id }})</option>
            @endforeach
        </select>
        @if ($zones->isEmpty())
            <div class="form-text text-danger">Create an <a href="{{ route('zones.index') }}">ad zone</a> first.</div>
        @endif
    </div>
</div>
@include('ads.fields.'.$type->value, ['ad' => $ad])

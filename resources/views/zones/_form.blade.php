@php($zone ??= null)
<div class="row g-3">
    <div class="col-md-4">
        <label for="name" class="form-label">Name</label>
        <input type="text" name="name" id="name" class="form-control" value="{{ old('name', $zone?->name) }}" minlength="3" maxlength="50" required>
    </div>
    <div class="col-md-3">
        <label for="platform" class="form-label">Platform</label>
        <select name="platform" id="platform" class="form-select">
            @foreach ($platforms as $platform)
                <option value="{{ $platform->value }}" @selected((int) old('platform', $zone?->platform->value ?? 0) === $platform->value)>{{ $platform->label() }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2">
        <label for="width" class="form-label">Width (px)</label>
        <input type="number" name="width" id="width" class="form-control" min="1" max="4000" value="{{ old('width', $zone?->width ?? 728) }}" required>
    </div>
    <div class="col-md-2">
        <label for="height" class="form-label">Height (px)</label>
        <input type="number" name="height" id="height" class="form-control" min="1" max="4000" value="{{ old('height', $zone?->height ?? 90) }}" required>
    </div>
</div>

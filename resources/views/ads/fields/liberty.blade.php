<div class="row g-3 mb-3">
    <div class="col-md-6">
        <label for="ad_unit_id" class="form-label">Liberty widget ID</label>
        <input type="text" name="ad_unit_id" id="ad_unit_id" class="form-control" value="{{ old('ad_unit_id', $ad?->ad_unit_id) }}" pattern="[A-Za-z0-9_-]+" maxlength="100" required>
        <div class="form-text">Served as an iframe from <code>{{ config('adserver.adnetwork_url') ?? 'ADNETWORK_URL (not set)' }}/ads/randomad?wid=&hellip;</code> sized to the zone.</div>
    </div>
    <div class="col-md-6">
        <label for="liberty_zone" class="form-label">Liberty reporting unit (for RPM)</label>
        <select name="liberty_zone" id="liberty_zone" class="form-select">
            <option value="">- none -</option>
            @foreach ($libertyUnits as $unit)
                <option value="{{ $unit->id }}" @selected((int) old('liberty_zone', $ad?->liberty_zone) === $unit->id)>{{ $unit->name }} ({{ $unit->unit_id }})</option>
            @endforeach
        </select>
    </div>
</div>

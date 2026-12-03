<div class="row g-3 mb-3">
    <div class="col-md-3">
        <label for="rpm" class="form-label">RPM (USD)</label>
        <input type="number" name="rpm" id="rpm" class="form-control" step="0.001" min="0" max="99.999" value="{{ old('rpm', $ad?->rpm) }}" required>
    </div>
    @if ($ad)
        <div class="col-md-9">
            <label class="form-label">API slug</label>
            <div><code>{{ $ad->slug }}</code></div>
        </div>
    @endif
</div>
<div class="mb-3">
    <label for="adcode" class="form-label">Ad code (HTML/JS)</label>
    <textarea name="adcode" id="adcode" class="form-control code" rows="8" minlength="5" required>{{ old('adcode', $ad?->adcode) }}</textarea>
    <div class="form-text">Served exactly as entered. Only paste code from sources you trust.</div>
</div>

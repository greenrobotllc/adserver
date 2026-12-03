<div class="mb-3">
    <label for="adhead" class="form-label">LifeStreet header code</label>
    <textarea name="adhead" id="adhead" class="form-control code" rows="4" required>{{ old('adhead', $ad?->adhead) }}</textarea>
</div>
<div class="mb-3">
    <label for="adcode" class="form-label">LifeStreet JS tag</label>
    <textarea name="adcode" id="adcode" class="form-control code" rows="8" minlength="10" required>{{ old('adcode', $ad?->adcode) }}</textarea>
    <div class="form-text">Served exactly as entered. Only paste code from your ad network.</div>
</div>

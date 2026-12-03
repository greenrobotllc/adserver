<div class="mb-3">
    <label for="adsense_zone" class="form-label">AdSense ad unit (for RPM)</label>
    <select name="adsense_zone" id="adsense_zone" class="form-select">
        <option value="">- none -</option>
        @foreach ($adsenseUnits as $unit)
            <option value="{{ $unit->id }}" @selected((int) old('adsense_zone', $ad?->adsense_zone) === $unit->id)>{{ $unit->name }} ({{ $unit->adsense_id }})</option>
        @endforeach
    </select>
    <div class="form-text">Units are imported from the AdSense API on "Refresh Reports".</div>
</div>
<div class="mb-3">
    <label for="adcode" class="form-label">AdSense code <span class="text-secondary">(leave blank for AdMob units used by the mobile SDKs)</span></label>
    <textarea name="adcode" id="adcode" class="form-control code" rows="8" placeholder="<script async src=&quot;https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-XXXX&quot; crossorigin=&quot;anonymous&quot;></script>&#10;<ins class=&quot;adsbygoogle&quot; ...></ins>">{{ old('adcode', $ad?->adcode) }}</textarea>
    <div class="form-text">Served exactly as entered. Only paste code from your ad network.</div>
</div>

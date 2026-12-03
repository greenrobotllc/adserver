<div class="row g-3 mb-3">
    <div class="col-md-6">
        <label for="ad_unit_id" class="form-label">Liberty banner unit</label>
        <input type="text" name="ad_unit_id" id="ad_unit_id" class="form-control" value="{{ old('ad_unit_id', $ad?->ad_unit_id ?? request('unit')) }}" pattern="[A-Za-z0-9_-]+" maxlength="100" required
               @if (! empty($networkBannerUnits)) list="liberty-banner-units" placeholder="Pick a unit from the network or paste a widget ID" @endif>
        @if (! empty($networkBannerUnits))
            <datalist id="liberty-banner-units">
                @foreach ($networkBannerUnits as $unit)
                    <option value="{{ $unit['key'] }}">{{ $unit['name'] }} · {{ $unit['site'] ?? '' }}</option>
                @endforeach
            </datalist>
        @else
            <div class="form-text"><a href="{{ route('liberty-network.edit') }}">Connect the network</a> to pick units from a list.</div>
        @endif
        <div class="form-text">Served as an iframe from <code>{{ config('adserver.adnetwork_url') ?? 'ADNETWORK_URL (not set)' }}/ads/randomad?wid=&hellip;</code> sized to the zone.</div>
    </div>
    <div class="col-md-6">
        <label for="liberty_zone" class="form-label">Reporting unit (for RPM; matched automatically when left empty)</label>
        <select name="liberty_zone" id="liberty_zone" class="form-select">
            <option value="">- none -</option>
            @foreach ($libertyUnits as $unit)
                <option value="{{ $unit->id }}" @selected((int) old('liberty_zone', $ad?->liberty_zone) === $unit->id)>{{ $unit->name }} ({{ $unit->unit_id }})</option>
            @endforeach
        </select>
    </div>
</div>

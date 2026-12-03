{{-- $type: RewardedSourceType, $source: ?RewardedSource, $units: list, $prefix: unique id prefix --}}
@php($source ??= null)
@php($id = fn ($f) => $prefix.'-'.$f)
<input type="hidden" name="type" value="{{ $type->value }}">
<div class="row g-3">
    <div class="col-md-4">
        <label class="form-label" for="{{ $id('name') }}">Name</label>
        <input class="form-control" id="{{ $id('name') }}" name="name" value="{{ $source?->name ?? $type->label() }}" required maxlength="80">
    </div>
    <div class="col-md-2">
        <label class="form-label" for="{{ $id('priority') }}">Priority</label>
        <input class="form-control" type="number" id="{{ $id('priority') }}" name="priority" min="0" max="1000" value="{{ $source?->priority ?? ($type === \App\Enums\RewardedSourceType::House ? 100 : 10) }}" required>
        <div class="form-text">Lower runs first.</div>
    </div>
    <div class="col-md-2">
        <label class="form-label" for="{{ $id('weight') }}">Weight</label>
        <input class="form-control" type="number" id="{{ $id('weight') }}" name="weight" min="1" max="1000" value="{{ $source?->weight ?? 1 }}" required>
    </div>
    <div class="col-md-2">
        <label class="form-label" for="{{ $id('floor') }}">Floor eCPM ($)</label>
        <input class="form-control" type="number" step="0.01" id="{{ $id('floor') }}" name="floor_ecpm" min="0" value="{{ $source ? $source->floor_ecpm_micros / 1_000_000 : 0 }}">
    </div>
    <div class="col-md-2 d-flex align-items-end">
        <div class="form-check">
            <input class="form-check-input" type="checkbox" id="{{ $id('enabled') }}" name="enabled" value="1" @checked($source?->enabled ?? true)>
            <label class="form-check-label" for="{{ $id('enabled') }}">Enabled</label>
        </div>
    </div>

    @switch($type)
        @case(\App\Enums\RewardedSourceType::Liberty)
            <div class="col-md-6">
                <label class="form-label" for="{{ $id('unit') }}">Network rewarded unit</label>
                @if (count($units))
                    <select class="form-select" id="{{ $id('unit') }}" name="network_unit_key" required>
                        @foreach ($units as $unit)
                            <option value="{{ $unit['key'] }}" @selected(($source?->network_unit_key) === $unit['key'])>{{ $unit['name'] }} ({{ $unit['site'] ?? '' }} · {{ $unit['platform'] ?? '' }}) – {{ $unit['key'] }}</option>
                        @endforeach
                    </select>
                @else
                    <input class="form-control" id="{{ $id('unit') }}" name="network_unit_key" value="{{ $source?->network_unit_key }}" pattern="ru_[a-z0-9]{8,40}" required placeholder="ru_…">
                @endif
            </div>
            <div class="col-md-6 d-flex align-items-end">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="{{ $id('exchange') }}" name="allow_exchange" value="1" @checked($source?->allow_exchange ?? true)>
                    <label class="form-check-label" for="{{ $id('exchange') }}">Allow exchange ads</label>
                    <div class="form-text">When the network has no paid ad it may send another game's exchange ad (or your own cross-promo), which earns credits instead of money. Untick if a paid source further down this waterfall should get its turn first.</div>
                </div>
            </div>
            @break
        @case(\App\Enums\RewardedSourceType::Client)
            <div class="col-md-3">
                <label class="form-label" for="{{ $id('net') }}">SDK network</label>
                <input class="form-control" id="{{ $id('net') }}" name="client_network" value="{{ $source?->client_network }}" placeholder="admob" required pattern="[a-z0-9_]{2,40}">
            </div>
            <div class="col-md-5">
                <label class="form-label" for="{{ $id('cunit') }}">Network's unit id</label>
                <input class="form-control" id="{{ $id('cunit') }}" name="client_unit_id" value="{{ $source?->client_unit_id }}" required>
            </div>
            <div class="col-md-4 d-flex align-items-end gap-3">
                @foreach (['ios' => 'iOS', 'android' => 'Android'] as $p => $label)
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="{{ $id($p) }}" name="client_platforms[]" value="{{ $p }}" @checked(in_array($p, $source?->clientPlatforms() ?? ['ios', 'android'], true))>
                        <label class="form-check-label" for="{{ $id($p) }}">{{ $label }}</label>
                    </div>
                @endforeach
            </div>
            <div class="col-12 form-text">Never used on macOS: the Mac SDK asks for server-filled ads only.</div>
            @break
        @case(\App\Enums\RewardedSourceType::House)
            <div class="col-md-2">
                <label class="form-label" for="{{ $id('format') }}">Format</label>
                <select class="form-select" id="{{ $id('format') }}" name="format">
                    <option value="video" @selected(($source?->format ?? 'video') === 'video')>Video</option>
                    <option value="image" @selected($source?->format === 'image')>Image</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="{{ $id('media') }}">Upload creative (mp4/webm/png/jpg, ≤100 MB)</label>
                <input class="form-control" type="file" id="{{ $id('media') }}" name="media" accept="video/mp4,video/webm,video/quicktime,image/*">
                @if ($source?->media_url)<div class="form-text text-truncate">Current: {{ $source->media_url }}</div>@endif
            </div>
            <div class="col-md-6">
                <label class="form-label" for="{{ $id('murl') }}">…or creative URL (https)</label>
                <input class="form-control" type="url" id="{{ $id('murl') }}" name="media_url" placeholder="https://cdn.example.com/trailer.mp4">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="{{ $id('dur') }}">Length (s)</label>
                <input class="form-control" type="number" id="{{ $id('dur') }}" name="duration_seconds" min="5" max="120" value="{{ $source?->duration_seconds ?? 30 }}" required>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="{{ $id('min') }}">Watch for reward (s)</label>
                <input class="form-control" type="number" id="{{ $id('min') }}" name="min_view_seconds" min="0" max="120" value="{{ $source?->min_view_seconds ?? 15 }}" required>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="{{ $id('headline') }}">Headline</label>
                <input class="form-control" id="{{ $id('headline') }}" name="headline" maxlength="90" value="{{ $source?->headline }}">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="{{ $id('cta') }}">Button</label>
                <input class="form-control" id="{{ $id('cta') }}" name="cta" maxlength="25" value="{{ $source?->cta ?? 'Play free' }}">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="{{ $id('adv') }}">Advertiser</label>
                <input class="form-control" id="{{ $id('adv') }}" name="advertiser" maxlength="60" value="{{ $source?->advertiser }}">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="{{ $id('body') }}">Text</label>
                <input class="form-control" id="{{ $id('body') }}" name="body" maxlength="200" value="{{ $source?->body }}">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="{{ $id('icon') }}">Icon URL (https)</label>
                <input class="form-control" type="url" id="{{ $id('icon') }}" name="icon_url" value="{{ $source?->icon_url }}">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="{{ $id('landing') }}">Landing page (https, e.g. the App Store page)</label>
                <input class="form-control" type="url" id="{{ $id('landing') }}" name="landing_url" value="{{ $source?->landing_url }}" required>
            </div>
            @break
    @endswitch
</div>

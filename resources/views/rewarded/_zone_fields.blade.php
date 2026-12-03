@php($zone ??= null)
<div class="row g-3">
    <div class="col-md-4">
        <label class="form-label" for="name">Name</label>
        <input class="form-control" id="name" name="name" value="{{ old('name', $zone?->name) }}" required minlength="3" maxlength="80" placeholder="Pirates – extra gold">
    </div>
    <div class="col-md-2">
        <label class="form-label" for="reward_amount">Reward amount</label>
        <input class="form-control" type="number" id="reward_amount" name="reward_amount" min="1" value="{{ old('reward_amount', $zone?->reward_amount ?? 50) }}" required>
    </div>
    <div class="col-md-2">
        <label class="form-label" for="reward_type">Reward type</label>
        <input class="form-control" id="reward_type" name="reward_type" value="{{ old('reward_type', $zone?->reward_type ?? 'coins') }}" required maxlength="40">
    </div>
    <div class="col-md-2">
        <label class="form-label" for="rewards_per_device_per_day">Daily cap / device</label>
        <input class="form-control" type="number" id="rewards_per_device_per_day" name="rewards_per_device_per_day" min="1" max="500" value="{{ old('rewards_per_device_per_day', $zone?->rewards_per_device_per_day ?? 20) }}" required>
    </div>
    <div class="col-md-8">
        <label class="form-label" for="callback_url">Server-side reward callback (optional, https)</label>
        <input class="form-control" type="url" id="callback_url" name="callback_url" value="{{ old('callback_url', $zone?->callback_url) }}" placeholder="https://api.mygame.com/rewards/callback">
    </div>
    <div class="col-md-4 d-flex align-items-end gap-3">
        <div class="form-check">
            <input class="form-check-input" type="checkbox" id="auto_order" name="auto_order" value="1" @checked(old('auto_order', $zone?->auto_order ?? false))>
            <label class="form-check-label" for="auto_order">Order by eCPM</label>
        </div>
        <div class="form-check">
            <input class="form-check-input" type="checkbox" id="enabled" name="enabled" value="1" @checked(old('enabled', $zone?->enabled ?? true))>
            <label class="form-check-label" for="enabled">Enabled</label>
        </div>
    </div>
</div>

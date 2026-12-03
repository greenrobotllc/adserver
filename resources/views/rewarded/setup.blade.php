@extends('layouts.app', ['title' => 'Set up a game'])

@section('content')
<p class="text-secondary">Creates everything for rewarded ads in one step: your game as an app on the Liberty network,
a rewarded ad unit for it, and a rewarded zone here that fills from that unit. Put the zone key in your game.</p>

@error('network')<div class="alert alert-danger">{{ $message }}</div>@enderror

<form method="POST" action="{{ route('games.store') }}" class="card card-body" style="max-width: 760px">
    @csrf
    <h2 class="h6">1. The game</h2>
    @if (count($sites))
        <label class="form-label" for="site_id">App on the network</label>
        <select class="form-select mb-3" id="site_id" name="site_id" data-toggle-new-app>
            <option value="">A new app…</option>
            @foreach ($sites as $site)
                <option value="{{ $site['id'] }}" @selected(old('site_id') === $site['id'])>{{ $site['name'] }} ({{ $platforms[$site['platform']] ?? $site['platform'] }}{{ ($site['approval_status'] ?? '') !== 'approved' ? ', pending approval' : '' }})</option>
            @endforeach
        </select>
    @endif
    <div class="row g-3 mb-3" data-new-app>
        <div class="col-md-5">
            <label class="form-label" for="name">Name</label>
            <input class="form-control" id="name" name="name" value="{{ old('name') }}" maxlength="80" placeholder="Pirates">
        </div>
        <div class="col-md-3">
            <label class="form-label" for="platform">Platform</label>
            <select class="form-select" id="platform" name="platform">
                @foreach ($platforms as $value => $label)
                    <option value="{{ $value }}" @selected(old('platform', 'macos') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="url">Store or website URL</label>
            <input class="form-control" type="url" id="url" name="url" value="{{ old('url') }}" placeholder="https://apps.apple.com/app/…">
        </div>
    </div>

    <h2 class="h6">2. The reward</h2>
    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <label class="form-label" for="unit_name">Ad unit name</label>
            <input class="form-control" id="unit_name" name="unit_name" value="{{ old('unit_name', 'Rewarded') }}" required maxlength="80">
        </div>
        <div class="col-md-2">
            <label class="form-label" for="reward_amount">Amount</label>
            <input class="form-control" type="number" id="reward_amount" name="reward_amount" min="1" value="{{ old('reward_amount', 50) }}" required>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="reward_type">Reward</label>
            <input class="form-control" id="reward_type" name="reward_type" value="{{ old('reward_type', 'coins') }}" required maxlength="40">
        </div>
        <div class="col-md-3">
            <label class="form-label" for="rewards_per_device_per_day">Daily cap per player</label>
            <input class="form-control" type="number" id="rewards_per_device_per_day" name="rewards_per_device_per_day" min="1" max="500" value="{{ old('rewards_per_device_per_day', 20) }}" required>
        </div>
    </div>
    <div><button class="btn btn-primary">Set up rewarded ads</button></div>
</form>
@endsection

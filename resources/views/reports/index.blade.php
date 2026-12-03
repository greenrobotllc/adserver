@extends('layouts.app', ['title' => 'Reports'])

@php
    $labels = ['adsense' => 'AdSense', 'lsm' => 'LifeStreet', 'liberty' => 'Liberty', 'other' => 'Custom'];
@endphp

@section('content')
<script type="application/json" id="report-data">@json($chart)</script>

<div class="row g-3 mb-4">
    @foreach (['today' => 'Today', 'yesterday' => 'Yesterday'] as $key => $heading)
        @php($day = $days[$key])
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">{{ $heading }}</div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-6">
                            <div class="text-secondary small">Earnings</div>
                            <div class="fs-4">${{ number_format($day['totalIncome'], 2) }}</div>
                            <ul class="list-unstyled small mb-0">
                                @foreach ($day['income'] as $type => $amount)
                                    <li>{{ $labels[$type] ?? $type }}: ${{ number_format($amount, 2) }}</li>
                                @endforeach
                            </ul>
                        </div>
                        <div class="col-6">
                            <div class="text-secondary small">Served ads</div>
                            <div class="fs-4">{{ number_format($day['totalViews']) }}</div>
                            <ul class="list-unstyled small mb-0">
                                @foreach ($day['views'] as $type => $count)
                                    <li>{{ $labels[$type] ?? $type }}: {{ number_format($count) }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <h2 class="h5">Income (last 8 days) &mdash; total ${{ number_format($weeklyIncome, 2) }}</h2>
        <div class="chart-box"><canvas id="income-chart"></canvas></div>
    </div>
    <div class="col-lg-6">
        <h2 class="h5">Served ads by provider (last 8 days)</h2>
        <div class="chart-box"><canvas id="views-chart"></canvas></div>
    </div>
    <div class="col-12">
        <h2 class="h5">RPM (last 8 days)</h2>
        <div class="chart-box"><canvas id="rpm-chart"></canvas></div>
    </div>
</div>

<h2 class="h5">Ad zone views (today)</h2>
<div class="table-responsive mb-4">
    <table class="table table-sm">
        <thead><tr><th>Zone ID</th><th>Name</th><th>Views</th></tr></thead>
        <tbody>
        @forelse ($zoneViews as $row)
            <tr><td>{{ $row->adzone }}</td><td>{{ $row->zone?->name ?? '(deleted)' }}</td><td>{{ number_format($row->total) }}</td></tr>
        @empty
            <tr><td colspan="3" class="text-secondary">No views today.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<h2 class="h5">Ads (current weights and RPM)</h2>
<div class="table-responsive mb-4">
    <table class="table table-sm">
        <thead><tr><th>Ad ID</th><th>Name</th><th>Type</th><th>Weight</th><th>RPM</th><th>Zone</th></tr></thead>
        <tbody>
        @forelse ($adDetails as $row)
            <tr>
                <td>{{ $row['id'] }}</td>
                <td>{{ $row['name'] }}</td>
                <td>{{ $row['type'] }}</td>
                <td>{{ number_format($row['weight'] * 100, 1) }}%</td>
                <td>${{ number_format($row['rpm'], 3) }}</td>
                <td>{{ $row['zone'] ?? '-' }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-secondary">No ads.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="row g-3">
    @foreach (['today' => 'Today', 'yesterday' => 'Yesterday'] as $key => $heading)
        <div class="col-lg-6">
            <h2 class="h5">Geographic RPM ({{ $heading }})</h2>
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead><tr><th>Country</th><th>Type</th><th>RPM</th><th>Earnings</th></tr></thead>
                    <tbody>
                    @forelse ($geographic[$key] as $row)
                        <tr>
                            <td>{{ $row->country }}</td>
                            <td>{{ $labels[$row->type] ?? $row->type }}</td>
                            <td>${{ $row->impressions }}</td>
                            <td>${{ $row->cost }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-secondary">No data.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach
</div>
@endsection

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ?? 'Admin' }} - {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<div class="container-fluid">
    <div class="row">
        <nav class="col-md-3 col-lg-2 bg-dark sidebar py-3">
            <a href="{{ route('dashboard') }}" class="d-block text-white fs-5 fw-bold text-decoration-none px-3 mb-3">Ad<span class="fw-light">Server</span></a>
            @php
                $nav = [
                    ['dashboard', 'Dashboard', 'dashboard'],
                    ['reports.index', 'Reports', 'reports.*'],
                    ['zones.index', 'Ad Zones', 'zones.*'],
                    ['rewarded-zones.index', 'Rewarded Zones', 'rewarded-zones.*'],
                    ['refresh.show', 'Refresh Reports', 'refresh.*'],
                    ['ads.adsense.index', 'AdSense / AdMob Ads', 'ads.adsense.*'],
                    ['ads.lsm.index', 'LifeStreet Ads', 'ads.lsm.*'],
                    ['ads.liberty.index', 'Liberty Ads', 'ads.liberty.*'],
                    ['ads.custom.index', 'Custom / Other Ads', 'ads.custom.*'],
                    ['liberty-network.edit', 'Liberty Network', 'liberty-network.*'],
                    ['admob.edit', 'AdMob (rewarded)', 'admob.*'],
                    ['google.console.edit', 'Google API', 'google.console.*'],
                    ['api-token.show', 'API Token', 'api-token.*'],
                    ['timezone.edit', 'Timezone', 'timezone.*'],
                    ['help', 'Help', 'help'],
                ];
            @endphp
            <ul class="nav flex-column">
                @foreach ($nav as [$route, $label, $pattern])
                    <li class="nav-item">
                        <a class="nav-link @if (request()->routeIs($pattern)) active @endif" href="{{ route($route) }}">{{ $label }}</a>
                    </li>
                @endforeach
            </ul>
            <hr class="text-secondary">
            <div class="px-3 small text-secondary">
                Signed in as {{ auth()->user()->email }}<br>
                Timezone: {{ config('app.timezone') }}
            </div>
            <form method="POST" action="{{ route('logout') }}" class="px-3 mt-2">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-light">Sign out</button>
            </form>
        </nav>

        <main class="col-md-9 col-lg-10 px-md-4 py-4">
            <h1 class="h3 mb-4">{{ $title ?? '' }}</h1>
            @include('partials.flash')
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>

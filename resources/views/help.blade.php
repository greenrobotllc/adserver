@extends('layouts.app', ['title' => 'Help'])

@section('content')
<h2 class="h5">How serving works</h2>
<ol>
    <li>Create an <a href="{{ route('zones.index') }}">ad zone</a> (web, iOS or Android) and copy its embed code / URL.</li>
    <li>Add ads from one or more providers to the zone (AdSense/AdMob, LifeStreet, Liberty, custom).</li>
    <li>Each request to the zone picks one ad at random, weighted by its share of the zone's RPM.
        Weights are recalculated after each report refresh and whenever ads change.</li>
</ol>

<h2 class="h5">AdSense reporting</h2>
<ol>
    <li>In the Google Cloud console create a project and enable the <strong>AdSense Management API</strong>.</li>
    <li>Create an OAuth client ID of type <em>Web application</em>; add <code>{{ url('/refresh') }}</code> as an authorized redirect URI.</li>
    <li>Paste the downloaded JSON under <a href="{{ route('google.console.edit') }}">Google API</a>.</li>
    <li>Enter your publisher ID (<code>pub-...</code>) on the <a href="{{ route('dashboard') }}">dashboard</a>.</li>
    <li>On <a href="{{ route('refresh.show') }}">Refresh Reports</a> click <em>Connect Google account</em>, then <em>Refresh now</em>.</li>
</ol>

<h2 class="h5">Liberty ad network</h2>
<p>Set <code>ADNETWORK_URL</code> in <code>.env</code> and your publisher ID/API key on the dashboard. Liberty ads are served as an iframe sized to the zone.</p>

<h2 class="h5">MoPub</h2>
<p>MoPub shut down in 2022 and is no longer served. Existing MoPub data is kept in the database untouched.</p>
@endsection

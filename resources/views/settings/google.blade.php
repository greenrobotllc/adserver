@extends('layouts.app', ['title' => 'Google API (AdSense reporting)'])

@section('content')
@if ($legacyFileExists)
    <div class="alert alert-warning">
        A legacy <code>config/google_client_secrets.json</code> file exists. It is no longer read:
        paste its contents below, then delete the file from the server.
    </div>
@endif

<p>Create an OAuth client of type <strong>Web application</strong> in the Google Cloud console with the
   <strong>AdSense Management API</strong> enabled, add <code>{{ $redirectUri }}</code> as an authorized redirect URI,
   then paste the downloaded JSON here. It is stored encrypted and never displayed again.</p>

@if ($clientId)
    <div class="alert alert-info">Configured client ID: <code>{{ $clientId }}</code></div>
@endif

<form method="POST" action="{{ route('google.console.update') }}" class="mb-4">
    @csrf @method('PUT')
    <label for="data" class="form-label">OAuth client JSON</label>
    <textarea name="data" id="data" class="form-control code mb-3" rows="10" required placeholder='{"web":{"client_id":"...","client_secret":"...","redirect_uris":["..."]}}'></textarea>
    <button type="submit" class="btn btn-primary">Save</button>
</form>

@if ($clientId)
    <form method="POST" action="{{ route('google.console.destroy') }}" data-confirm="Remove the Google OAuth client and token?">
        @csrf @method('DELETE')
        <button type="submit" class="btn btn-outline-danger btn-sm">Remove client</button>
    </form>
@endif
@endsection

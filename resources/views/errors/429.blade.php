@extends('layouts.guest', ['title' => 'Too many attempts'])

@section('content')
<div class="alert alert-warning">Too many attempts. Please wait a minute and try again.</div>
<p class="text-center"><a href="{{ url('/login') }}">Back to sign in</a></p>
@endsection

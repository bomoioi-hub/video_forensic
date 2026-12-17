@extends('layouts.guest')
@section('body')
<div class="auth"><div class="card p-4 text-center"><div class="h1 text-primary">{{ $code }}</div><h1 class="h5">{{ $heading }}</h1><p class="mute">@yield('message')</p><a class="btn btn-primary" href="{{ url('/') }}">Ke halaman utama</a></div></div>
@endsection

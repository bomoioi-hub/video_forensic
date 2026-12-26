@extends('layouts.guest')
@section('body')
<div class="auth"><div class="card"><div class="mono mute mb-2">{{ $code }}</div><h1>{{ $heading }}</h1><p class="mute mt-2">@yield('message')</p><a class="btn btn-primary" href="{{ url('/') }}">Ke halaman utama</a></div></div>
@endsection

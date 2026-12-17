@extends('layouts.guest')
@section('title', 'Masuk')
@section('body')
<div class="auth">
    <div class="card p-4">
        <div class="text-center mb-4">
            @if (setting('logo_path'))<img src="{{ route('branding.logo') }}" alt="" height="56" class="mb-2">@else<i class="bi bi-camera-reels fs-1 text-primary"></i>@endif
            <h1 class="h5 mb-1">{{ setting('app_name') }}</h1>
            <div class="mute small">{{ setting('institution_name') ?: setting('lab_name') }}</div>
        </div>
        @include('partials.flash')
        <form method="post" action="{{ route('login.attempt') }}">
            @csrf
            <div class="mb-3"><label class="form-label" for="email">Surel</label><input class="form-control" id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username"></div>
            <div class="mb-3"><label class="form-label" for="password">Kata sandi</label><input class="form-control" id="password" name="password" type="password" required autocomplete="current-password"></div>
            <button class="btn btn-primary w-100">Masuk</button>
        </form>
    </div>
</div>
@endsection

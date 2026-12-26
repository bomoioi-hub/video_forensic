@extends('layouts.guest')
@section('title', 'Masuk')
@section('body')
<div class="auth">
    <div class="card">
        <div class="mb-4">
            @if (setting('logo_path'))<img src="{{ route('branding.logo') }}" alt="" height="48" class="mb-3">@else<svg class="mark-app" viewBox="0 0 32 32" aria-hidden="true"><rect width="32" height="32" rx="7" fill="#12305a"/><rect x="6" y="9" width="20" height="14" rx="2" fill="none" stroke="#fff" stroke-width="2"/><path d="M11 9v14M21 9v14" stroke="#fff" stroke-width="1.6"/><path d="M14 13l5 3-5 3z" fill="#fff"/></svg>@endif
            <h1>{{ setting('app_name') }}</h1>
            <div class="mute">{{ setting('institution_name') ?: setting('lab_name') }}</div>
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

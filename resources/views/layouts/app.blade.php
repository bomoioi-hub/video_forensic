@php
    $nav = [
        ['Dashboard', 'grid-1x2', route('dashboard'), request()->routeIs('dashboard'), true],
        ['Cases', 'folder2', route('cases.index'), request()->routeIs('cases.*'), auth()->user()->can('cases.view')],
        ['Evidence', 'camera-video', route('evidence.index'), request()->routeIs('evidence.*'), auth()->user()->can('evidence.view')],
        ['Video Analysis', 'cpu', route('analyses.index'), request()->routeIs('analyses.*'), auth()->user()->can('analysis.view')],
        ['Frame Analysis', 'images', route('module', 'frames'), request()->is('module/frames'), auth()->user()->can('analysis.view')],
        ['Audio Forensics', 'soundwave', route('module', 'audio'), request()->is('module/audio'), auth()->user()->can('analysis.view')],
        ['Deepfake Detection', 'person-bounding-box', route('module', 'deepfake'), request()->is('module/deepfake'), auth()->user()->can('analysis.view')],
        ['Forensic Timeline', 'bar-chart-steps', route('module', 'timeline'), request()->is('module/timeline'), auth()->user()->can('analysis.view')],
        ['Reports', 'file-earmark-text', route('reports.index'), request()->routeIs('reports.*'), auth()->user()->can('reports.view')],
        ['Review', 'clipboard-check', route('review.index'), request()->routeIs('review.*'), auth()->user()->can('reports.review')],
        ['Chain of Custody', 'link-45deg', route('custody.index'), request()->routeIs('custody.*'), auth()->user()->can('custody.view')],
        ['User Management', 'people', route('users.index'), request()->routeIs('users.*'), auth()->user()->can('users.investigators')],
        ['System Settings', 'gear', route('settings.index'), request()->routeIs('settings.*'), auth()->user()->can('settings.manage')],
    ];
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · {{ setting('app_name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/datatables/dataTables.bootstrap5.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/app.css') }}?v={{ config('vfa.version') }}" rel="stylesheet">
</head>
<body>
<aside class="sidebar" id="sidebar">
    <a class="brand" href="{{ route('dashboard') }}">
        @if (setting('logo_path'))<img src="{{ route('branding.logo') }}?v={{ md5(setting('logo_path')) }}" alt="">@else<i class="bi bi-camera-reels fs-4"></i>@endif
        <span>{{ setting('app_name') }}</span>
    </a>
    <nav aria-label="Menu utama">
        @foreach ($nav as [$label, $icon, $url, $active, $allowed])
            @if ($allowed)<a href="{{ $url }}" @class(['active' => $active]) @if($active) aria-current="page" @endif><i class="bi bi-{{ $icon }}"></i>{{ $label }}</a>@endif
        @endforeach
    </nav>
</aside>
<div class="main">
    <header class="topbar">
        <button class="btn btn-sm btn-outline-secondary d-lg-none" type="button" data-toggle-sidebar aria-label="Buka menu"><i class="bi bi-list"></i></button>
        <h1>@yield('title')</h1>
        <div class="ms-auto d-flex align-items-center gap-2">
            @yield('actions')
            <div class="dropdown">
                <button class="btn btn-sm btn-light dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-person-circle me-1"></i><span class="d-none d-md-inline">{{ auth()->user()->name }}</span></button>
                <div class="dropdown-menu dropdown-menu-end">
                    <div class="px-3 py-1 small mute">{{ auth()->user()->roleLabel() }}</div>
                    <a class="dropdown-item" href="{{ route('password.edit') }}">Akun dan kata sandi</a>
                    <form method="post" action="{{ route('logout') }}">@csrf<button class="dropdown-item">Keluar</button></form>
                </div>
            </div>
        </div>
    </header>
    <main class="content">
        @include('partials.flash')
        @yield('content')
    </main>
</div>
<script src="{{ asset('vendor/jquery/jquery.min.js') }}"></script>
<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('vendor/datatables/dataTables.min.js') }}"></script>
<script src="{{ asset('vendor/datatables/dataTables.bootstrap5.min.js') }}"></script>
<script src="{{ asset('vendor/sweetalert2/sweetalert2.all.min.js') }}"></script>
<script src="{{ asset('js/app.js') }}?v={{ config('vfa.version') }}"></script>
@stack('scripts')
</body>
</html>

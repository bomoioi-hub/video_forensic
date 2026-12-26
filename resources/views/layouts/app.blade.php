@php
    $nav = [
        ['Dasbor', 'grid-1x2', route('dashboard'), request()->routeIs('dashboard'), true],
        ['Kasus', 'folder2', route('cases.index'), request()->routeIs('cases.*'), auth()->user()->can('cases.view')],
        ['Barang bukti', 'camera-video', route('evidence.index'), request()->routeIs('evidence.*'), auth()->user()->can('evidence.view')],
        ['Analisis video', 'cpu', route('analyses.index'), request()->routeIs('analyses.*'), auth()->user()->can('analysis.view')],
        ['Analisis frame', 'images', route('module', 'frames'), request()->is('module/frames'), auth()->user()->can('analysis.view')],
        ['Forensik audio', 'soundwave', route('module', 'audio'), request()->is('module/audio'), auth()->user()->can('analysis.view')],
        ['Deteksi deepfake', 'person-bounding-box', route('module', 'deepfake'), request()->is('module/deepfake'), auth()->user()->can('analysis.view')],
        ['Timeline forensik', 'bar-chart-steps', route('module', 'timeline'), request()->is('module/timeline'), auth()->user()->can('analysis.view')],
        ['Laporan', 'file-earmark-text', route('reports.index'), request()->routeIs('reports.*'), auth()->user()->can('reports.view')],
        ['Review', 'clipboard-check', route('review.index'), request()->routeIs('review.*'), auth()->user()->can('reports.review')],
        ['Chain of custody', 'link-45deg', route('custody.index'), request()->routeIs('custody.*'), auth()->user()->can('custody.view')],
        ['Manajemen pengguna', 'people', route('users.index'), request()->routeIs('users.*'), auth()->user()->can('users.investigators')],
        ['Pengaturan sistem', 'gear', route('settings.index'), request()->routeIs('settings.*'), auth()->user()->can('settings.manage')],
    ];
    $groups = ['Kasus', 'Analisis video', 'Laporan', 'Chain of custody', 'Manajemen pengguna']; // awal kelompok menu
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
    <link href="{{ asset_v('css/app.css') }}" rel="stylesheet">
</head>
<body>
<aside class="sidebar" id="sidebar">
    <a class="brand" href="{{ route('dashboard') }}">
        @if (setting('logo_path'))<img src="{{ route('branding.logo') }}?v={{ md5(setting('logo_path')) }}" alt="">@else<svg viewBox="0 0 32 32" aria-hidden="true"><rect width="32" height="32" rx="7" fill="#12305a"/><rect x="6" y="9" width="20" height="14" rx="2" fill="none" stroke="#fff" stroke-width="2"/><path d="M11 9v14M21 9v14" stroke="#fff" stroke-width="1.6"/><path d="M14 13l5 3-5 3z" fill="#fff"/></svg>@endif
        <span>{{ setting('app_name') }}</span>
    </a>
    <nav aria-label="Menu utama">
        @foreach ($nav as [$label, $icon, $url, $active, $allowed])
            @if ($allowed)<a href="{{ $url }}" @class(['active' => $active, 'first' => in_array($label, $groups, true)]) @if($active) aria-current="page" @endif><i class="bi bi-{{ $icon }}"></i>{{ $label }}</a>@endif
        @endforeach
    </nav>
</aside>
<div class="main">
    <header class="topbar">
        <button class="btn btn-sm btn-outline-secondary btn-icon d-lg-none" type="button" data-toggle-sidebar aria-label="Buka menu"><i class="bi bi-list"></i></button>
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
<script src="{{ asset_v('js/app.js') }}"></script>
@stack('scripts')
</body>
</html>

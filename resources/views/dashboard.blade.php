@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
@if (! $engine || ($engine['status'] ?? '') !== 'ok')
    <div class="alert alert-warning"><strong>Mesin analisis tidak aktif.</strong> {{ $engine['message'] ?? 'Jalankan start.bat atau start_python_engine.bat agar video baru dapat diproses.' }}</div>
@endif
<div class="row g-3 mb-3">
    @foreach ($stats as [$label, $value, $icon, $url])
        <div class="col-6 col-lg-4"><div class="card h-100"><a class="stat" href="{{ $url }}"><i class="bi bi-{{ $icon }}"></i><div><b>{{ number_format($value, 0, ',', '.') }}</b><span>{{ $label }}</span></div></a></div></div>
    @endforeach
</div>
<div class="row g-3 mb-3">
    <div class="col-lg-8"><div class="card"><div class="card-header">Pemeriksaan selesai dan kasus baru per bulan</div><div class="card-body"><div class="chart-box"><canvas id="c-monthly" role="img" aria-label="Grafik pemeriksaan dan kasus per bulan"></canvas></div></div></div></div>
    <div class="col-lg-4"><div class="card"><div class="card-header">Format video</div><div class="card-body"><div class="chart-box"><canvas id="c-formats" role="img" aria-label="Grafik format video"></canvas></div></div></div></div>
    <div class="col-lg-6"><div class="card"><div class="card-header">Temuan per metode</div><div class="card-body"><div class="chart-box"><canvas id="c-findings" role="img" aria-label="Grafik temuan per metode"></canvas></div></div></div></div>
    <div class="col-lg-6"><div class="card"><div class="card-header">Klasifikasi hasil pemeriksaan</div><div class="card-body"><div class="chart-box"><canvas id="c-results" role="img" aria-label="Grafik klasifikasi hasil"></canvas></div></div></div></div>
</div>
<div class="card"><div class="card-header">Pemeriksaan terbaru</div>
    @include('analyses._table', ['analyses' => $recent, 'plain' => true])
</div>
<script type="application/json" id="chart-data">@json($charts)</script>
@endsection
@push('scripts')<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script><script src="{{ asset('js/dashboard.js') }}?v={{ config('vfa.version') }}"></script>@endpush

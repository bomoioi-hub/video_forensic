@extends('layouts.app')
@section('title', 'Dasbor')
@section('content')
@if (! $engine || ($engine['status'] ?? '') !== 'ok')
    <div class="alert alert-warning"><strong>Mesin analisis tidak aktif.</strong> {{ $engine['message'] ?? 'Jalankan start.bat atau start_python_engine.bat agar video baru dapat diproses.' }}</div>
@endif
<div class="row g-3 mb-3">
    @foreach ($tasks as [$label, $value, $url])
        <div class="col-sm-4"><div class="card h-100"><a href="{{ $url }}" @class(['task', 'zero' => ! $value, 'bad' => $value && $label === 'Analisis gagal'])><b>{{ number_format($value, 0, ',', '.') }}</b>{{ $label }}</a></div></div>
    @endforeach
</div>
<div class="card mb-3"><div class="counts">
    @foreach ($stats as [$label, $value, $url])<a href="{{ $url }}"><b>{{ number_format($value, 0, ',', '.') }}</b>{{ $label }}</a>@endforeach
</div></div>
<div class="card mb-3"><div class="card-header">Pemeriksaan selesai dan kasus baru per bulan <div class="legend ms-auto"><span style="--c:#12305a">Pemeriksaan selesai</span><span style="--c:#c4c4c8">Kasus baru</span></div></div>
    <div class="card-body"><div class="chart-box" style="height:280px"><canvas id="c-monthly" role="img" aria-label="Grafik pemeriksaan dan kasus per bulan"></canvas></div></div></div>
<div class="card mb-3"><div class="ranks">
    @foreach ($ranks as $title => $rows)<section><h2>{{ $title }}</h2>
        @forelse ($rows as $label => $n)<div class="rank"><span>{{ $label }}</span><b>{{ $n }}</b><i style="--w:{{ round($n / max(1, collect($rows)->max()) * 100, 1) }}%"></i></div>@empty<div class="small mute">Belum ada data</div>@endforelse
    </section>@endforeach
</div></div>
<div class="card"><div class="card-header">Pemeriksaan terbaru</div>
    @include('analyses._table', ['analyses' => $recent, 'plain' => true])
</div>
<script type="application/json" id="chart-data">@json($charts)</script>
@endsection
@push('scripts')<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script><script src="{{ asset_v('js/dashboard.js') }}"></script>@endpush

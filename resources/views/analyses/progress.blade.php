@extends('layouts.app')
@section('title', 'Analisis '.$job->evidence->evidence_number)
@section('content')
<div class="card" style="max-width:720px"><div class="card-body">
@if ($job->isActive())
    <div id="progress" data-url="{{ route('analyses.status', $job) }}"><div class="d-flex justify-content-between mb-1"><strong data-stage aria-live="polite">{{ $job->stage ?? 'Menunggu' }}</strong><span data-percent>{{ $job->progress }}%</span></div>
        <div class="progress" role="progressbar" aria-label="Kemajuan analisis"><div class="progress-bar" style="width:{{ $job->progress }}%"></div></div><p class="mute mt-3 mb-0" data-hint>Analisis berjalan di latar belakang. Halaman ini boleh ditutup.</p></div>
    @can('analysis.run')<form class="mt-3" method="post" action="{{ route('analyses.cancel', $job) }}" data-confirm="Batalkan analisis ini?">@csrf<button class="btn btn-sm btn-outline-danger">Batalkan</button></form>@endcan
@else
    <h2 class="h6">{{ $job->status === 'failed' ? 'Analisis gagal' : 'Analisis dibatalkan' }}</h2><p>{{ $job->error ?? 'Dihentikan oleh pengguna. Tidak ada hasil yang disimpan.' }}</p>
    @can('analysis.run')<form method="post" action="{{ route('analyses.retry', $job) }}">@csrf<button class="btn btn-primary btn-sm">Ulangi analisis</button> <a class="btn btn-light btn-sm" href="{{ route('evidence.show', $job->evidence) }}">Kembali ke barang bukti</a></form>@endcan
@endif
</div></div>
@endsection
@push('scripts')<script src="{{ asset('js/progress.js') }}?v={{ config('vfa.version') }}"></script>@endpush

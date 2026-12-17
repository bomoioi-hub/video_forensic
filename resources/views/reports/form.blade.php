@extends('layouts.app')
@section('title', 'Laporan baru')
@section('content')
<div class="row g-3"><div class="col-lg-7"><form class="card" method="post" action="{{ route('reports.store', $job) }}">@csrf<div class="card-header">{{ $job->evidence->evidence_number }} · {{ $job->evidence->case->case_number }}</div><div class="card-body">@include('reports._fields')<button class="btn btn-primary">Buat laporan</button> <a class="btn btn-light" href="{{ route('analyses.show', $job) }}">Batal</a></div></form></div>
<div class="col-lg-5"><div class="card"><div class="card-header">Dasar klasifikasi sistem</div><div class="card-body"><span class="tag tag-{{ $system['code'] }}">{{ $system['label'] }}</span>@foreach ($system['reasons'] as $r)<p class="mt-2 mb-0">{{ $r }}</p>@endforeach<p class="mute mt-3 mb-0">Laporan membekukan data hasil pemeriksaan, frame yang ditandai, dan chain of custody pada saat dibuat. Tandai frame penting sebelum melanjutkan.</p></div></div></div></div>
@endsection
@push('scripts')<script src="{{ asset('js/report.js') }}?v={{ config('vfa.version') }}"></script>@endpush

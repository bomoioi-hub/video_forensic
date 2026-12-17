@extends('layouts.app')
@section('title', $case->case_number)
@section('actions')
    @unless ($case->isArchived())
        @can('evidence.upload')<a class="btn btn-sm btn-primary" href="{{ route('evidence.create', ['case' => $case->uuid]) }}"><i class="bi bi-upload me-1"></i>Tambah barang bukti</a>@endcan
        @can('cases.update')<a class="btn btn-sm btn-outline-primary" href="{{ route('cases.edit', $case) }}">Ubah</a>@endcan
    @endunless
    @can('cases.archive')<form method="post" action="{{ route('cases.archive', $case) }}" data-confirm="{{ $case->isArchived() ? 'Buka kembali kasus ini?' : 'Arsipkan kasus ini? Barang bukti dan laporannya tetap tersimpan dan dapat dibuka kembali.' }}">@csrf<button class="btn btn-sm btn-outline-secondary">{{ $case->isArchived() ? 'Buka arsip' : 'Arsipkan' }}</button></form>@endcan
@endsection
@section('content')
<div class="card mb-3"><div class="card-body">
    <div class="d-flex gap-2 align-items-center mb-3"><h2 class="h5 mb-0">{{ $case->name }}</h2><span class="tag tag-{{ $case->status }}">{{ App\Models\ForensicCase::STATUSES[$case->status] }}</span></div>
    <div class="row g-4"><div class="col-md-6"><dl class="facts"><dt>Tanggal kasus</dt><dd>{{ $case->case_date->format('d-m-Y') }}</dd><dt>Investigator</dt><dd>{{ $case->investigator->name }}</dd><dt>Unit kerja</dt><dd>{{ $case->unit ?: '–' }}</dd><dt>Dibuat oleh</dt><dd>{{ $case->creator->name }}, {{ $case->created_at->format('d-m-Y H:i') }}</dd></dl></div>
        <div class="col-md-6"><dl class="facts"><dt>Deskripsi</dt><dd style="white-space:pre-line">{{ $case->description ?: '–' }}</dd><dt>Catatan</dt><dd style="white-space:pre-line">{{ $case->notes ?: '–' }}</dd></dl></div></div>
</div></div>
<div class="card mb-3"><div class="card-header">Barang bukti</div>@include('evidence._table', ['evidences' => $case->evidences, 'hideCase' => true])</div>
<div class="card mb-3"><div class="card-header">Riwayat pemeriksaan</div>@include('analyses._table', ['analyses' => $analyses->each(fn ($a) => $a->setRelation('evidence', $case->evidences->firstWhere('id', $a->evidence_id)->setRelation('case', $case))), 'plain' => true])</div>
<div class="card"><div class="card-header">Riwayat laporan</div>@include('reports._table', ['reports' => $case->reports->each(fn ($r) => $r->setRelation('case', $case)), 'plain' => true])</div>
@endsection

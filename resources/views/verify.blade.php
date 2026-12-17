@extends('layouts.guest')
@section('title', 'Verifikasi laporan')
@section('body')
<div class="container py-5" style="max-width:760px">
    <div class="text-center mb-4">@if (setting('logo_path'))<img src="{{ route('branding.logo') }}" alt="" height="60" class="mb-2">@endif<h1 class="h4">Verifikasi laporan forensik</h1><div class="mute">{{ setting('institution_name') }} {{ setting('lab_name') }}</div></div>
    @include('partials.flash')
    @if (! $report)<div class="card card-body"><strong>Laporan tidak ditemukan.</strong><span class="mute">Kode verifikasi ini tidak terdaftar. Periksa kembali tautan atau hubungi laboratorium penerbit.</span></div>
    @else
        @if ($result)@if ($result['match'] && $result['match']->id === $final?->id && $report->status === 'published')<div class="alert alert-success"><strong>Dokumen cocok.</strong> Berkas yang diunggah identik dengan PDF final yang diterbitkan.</div>
            @elseif ($result['match'])<div class="alert alert-warning"><strong>Dokumen dikenali, tetapi bukan versi yang berlaku.</strong> Berkas ini adalah versi {{ $result['match']->version }}{{ $result['match']->kind === 'final' ? ' yang sudah digantikan atau sedang direvisi' : ', sebuah draft' }}.</div>
            @else<div class="alert-integrity mb-3">Dokumen TIDAK cocok dengan versi mana pun dari laporan ini. Isinya mungkin telah diubah.</div>@endif<p class="small">SHA-256 berkas yang diunggah: <span class="hash">{{ $result['hash'] }}</span></p>@endif
        <div class="card mb-3"><div class="card-header">{{ $report->report_number }} <span class="tag tag-{{ $report->status }} ms-auto">{{ App\Models\ForensicReport::STATUSES[$report->status] }}</span></div><div class="card-body"><dl class="facts">
            <dt>Nomor kasus</dt><dd>{{ $report->case->case_number }}</dd><dt>Nomor barang bukti</dt><dd>{{ $report->evidence->evidence_number }}</dd><dt>Pemeriksa</dt><dd>{{ $report->examiner->name }}</dd>
            @if ($report->status === 'published' && $final)<dt>Reviewer</dt><dd>{{ $report->reviewer?->name }}</dd><dt>Diterbitkan</dt><dd>{{ $report->published_at->format('d-m-Y H:i') }}</dd><dt>Versi final</dt><dd>{{ $final->version }}</dd><dt>SHA-256 PDF final</dt><dd class="hash">{{ $final->pdf_sha256 }}</dd>@endif</dl>
            @if ($report->status !== 'published')<div class="alert alert-warning mt-3 mb-0">Laporan ini belum berstatus terbit. Salinannya belum dapat dianggap sebagai dokumen resmi.</div>@endif</div></div>
        <div class="card"><div class="card-header">Cocokkan dokumen</div><div class="card-body"><p>Unggah PDF yang Anda terima. Hash-nya dihitung dan dibandingkan; berkasnya tidak disimpan.</p><form method="post" action="{{ route('verify.check', $report->verification_token) }}" enctype="multipart/form-data" class="d-flex flex-wrap gap-2">@csrf<input class="form-control" type="file" name="pdf" accept="application/pdf" required aria-label="Berkas PDF" style="flex:1;min-width:220px"><button class="btn btn-primary">Periksa dokumen</button></form></div></div>
    @endif
</div>
@endsection

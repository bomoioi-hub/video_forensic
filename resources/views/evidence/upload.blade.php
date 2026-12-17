@extends('layouts.app')
@section('title', 'Terima barang bukti')
@section('content')
@if ($cases->isEmpty())
    <div class="card"><div class="card-body">Barang bukti harus dimasukkan ke sebuah kasus. @can('cases.create')<a href="{{ route('cases.create') }}">Buat kasus</a> terlebih dahulu.@endcan</div></div>
@else
<form id="upload-form" data-store="{{ route('uploads.store') }}" data-base="{{ url('uploads') }}" data-formats="{{ implode(',', array_keys(config('vfa.upload.formats'))) }}" data-max="{{ (int) setting('max_upload_mb') * 1048576 }}">
<div class="row g-3">
    <div class="col-lg-5"><div class="card"><div class="card-header">Data penerimaan</div><div class="card-body row g-3">
        <div class="col-12"><label class="form-label" for="case">Kasus</label><select class="form-select" id="case" name="case" required>@foreach ($cases as $c)<option value="{{ $c->uuid }}" @selected($selected === $c->uuid)>{{ $c->case_number }} – {{ $c->name }}</option>@endforeach</select></div>
        <div class="col-md-6"><label class="form-label" for="received_at">Waktu diterima</label><input class="form-control" id="received_at" type="datetime-local" name="received_at" value="{{ now()->format('Y-m-d\TH:i') }}" max="{{ now()->format('Y-m-d\TH:i') }}" required></div>
        <div class="col-md-6"><label class="form-label" for="received_by">Penerima</label><input class="form-control" id="received_by" name="received_by" value="{{ auth()->user()->name }}" required></div>
        <div class="col-12"><label class="form-label" for="received_from">Diserahkan oleh</label><input class="form-control" id="received_from" name="received_from"></div>
        <div class="col-12"><label class="form-label" for="description">Keterangan barang bukti</label><textarea class="form-control" id="description" name="description" rows="3"></textarea></div>
        <div class="col-12 notice">Nomor barang bukti dibuat otomatis bila dikosongkan. Bila pihak penyerah memberi hash SHA-256, isikan pada berkas terkait agar keutuhannya sejak penyerahan ikut diperiksa.</div>
    </div></div></div>
    <div class="col-lg-7"><div class="card"><div class="card-header">Berkas video</div><div class="card-body">
        <div class="drop" id="drop" tabindex="0" role="button" aria-label="Pilih atau letakkan berkas video"><i class="bi bi-cloud-arrow-up fs-1 text-primary"></i><div class="fw-semibold">Letakkan berkas di sini atau klik untuk memilih</div><div class="mute small mt-1">{{ strtoupper(implode(', ', array_keys(config('vfa.upload.formats')))) }} · maksimum {{ filesize_label((int) setting('max_upload_mb') * 1048576) }} per berkas</div></div>
        <input type="file" id="files" multiple hidden accept="{{ '.'.implode(',.', array_keys(config('vfa.upload.formats'))) }}">
        <div id="queue" class="mt-3"></div>
        <button class="btn btn-primary mt-2" id="start" disabled>Mulai unggah</button>
    </div></div></div>
</div></form>
@endif
@endsection
@push('scripts')<script src="{{ asset('js/upload.js') }}?v={{ config('vfa.version') }}"></script>@endpush

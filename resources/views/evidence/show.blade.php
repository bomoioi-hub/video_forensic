@extends('layouts.app')
@section('title', $evidence->evidence_number)
@section('actions')
    @can('evidence.verify')<button class="btn btn-sm btn-outline-primary" data-verify="{{ route('evidence.verify', $evidence) }}"><i class="bi bi-shield-check me-1"></i>VERIFY EVIDENCE INTEGRITY</button>@endcan
@endsection
@section('content')
@if ($evidence->integrity === 'compromised')<div class="alert-integrity mb-3" role="alert"><i class="bi bi-exclamation-octagon me-2"></i>INTEGRITAS GAGAL: SHA-256 berkas asli tidak sama dengan hash penerimaan. Jangan gunakan barang bukti ini sebelum penyebabnya ditelusuri.</div>@endif
@if ($evidence->hashes->contains(fn ($h) => $h->context === 'source_claim' && ! $h->matches))<div class="alert-integrity mb-3" role="alert">Hash dari pihak penyerah berbeda dari berkas yang diterima. Berkas mungkin berubah sebelum sampai ke laboratorium.</div>@endif
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card mb-3"><div class="card-body">
            @if ($evidence->status === 'ready')
                <div class="stage"><video controls preload="metadata" poster="{{ route('evidence.poster', $evidence) }}" src="{{ route('evidence.video', $evidence) }}"></video></div>
                <div class="small mute mt-2">{{ $evidence->preview_path ? 'Pratinjau ini adalah turunan MP4 untuk pemutaran di browser dan tidak dipakai dalam analisis.' : 'Diputar dari salinan kerja.' }}</div>
            @elseif ($evidence->status === 'processing')
                <div data-autoreload><div class="fw-semibold">{{ $evidence->error ? 'Pemrosesan tertunda' : 'Memverifikasi hash, membuat salinan kerja, dan membaca video…' }}</div><div class="mute">{{ $evidence->error ?? 'Halaman diperbarui otomatis. Bila berlangsung lama, pastikan start_queue.bat dan start_python_engine.bat berjalan.' }}</div></div>
            @else
                <div class="fw-semibold">Video tidak dapat diproses</div><div class="mute">{{ $evidence->error }}</div>
            @endif
            @if ($evidence->status !== 'ready' && ($evidence->error || $evidence->status === 'rejected'))@can('evidence.upload')<form method="post" action="{{ route('evidence.reprocess', $evidence) }}" class="mt-2">@csrf<button class="btn btn-sm btn-outline-primary">Proses ulang</button></form>@endcan @endif
        </div></div>
        @if ($evidence->status === 'ready') @can('analysis.run') @unless ($evidence->case->isArchived())
        <form class="card mb-3" method="post" action="{{ route('analyses.store', $evidence) }}">@csrf
            <div class="card-header">Analisis baru</div><div class="card-body row g-3">
                <div class="col-md-4"><label class="form-label" for="frame_step">Langkah frame</label><input class="form-control" id="frame_step" type="number" name="frame_step" min="1" max="1000" value="{{ old('frame_step', $defaults['frame_step']) }}"><div class="form-text">1 = periksa semua frame.</div></div>
                <div class="col-md-4"><label class="form-label" for="extract_interval">Interval simpan frame (detik)</label><input class="form-control" id="extract_interval" type="number" step="0.01" name="extract_interval" min="0" value="{{ old('extract_interval', $defaults['extract_interval']) }}"><div class="form-text">0 = simpan semua, sampai batas berkas.</div></div>
                <div class="col-md-4"><label class="form-label" for="analysis_width">Lebar frame kerja (piksel)</label><input class="form-control" id="analysis_width" type="number" name="analysis_width" min="160" max="1920" value="{{ old('analysis_width', $defaults['analysis_width']) }}"></div>
                <div class="col-md-4"><label class="form-label" for="scene_threshold">Ambang adegan</label><input class="form-control" id="scene_threshold" type="number" step="0.5" name="scene_threshold" min="1" max="100" value="{{ old('scene_threshold', $defaults['scene_threshold']) }}"></div>
                <div class="col-md-4"><label class="form-label" for="silence_db">Ambang senyap (dBFS)</label><input class="form-control" id="silence_db" type="number" name="silence_db" min="-100" max="-10" value="{{ old('silence_db', $defaults['silence_db']) }}"></div>
                <div class="col-md-4 d-flex flex-column justify-content-center"><div class="form-check"><input class="form-check-input" type="checkbox" id="ra" name="run_audio" value="1" checked><label class="form-check-label" for="ra">Forensik audio</label></div><div class="form-check"><input class="form-check-input" type="checkbox" id="rd" name="run_deepfake" value="1" checked><label class="form-check-label" for="rd">Model deepfake</label></div></div>
                <div class="col-12"><button class="btn btn-primary"><i class="bi bi-play-fill me-1"></i>Mulai analisis</button></div>
            </div></form>@endunless @endcan @endif
        <div class="card mb-3"><div class="card-header">Riwayat analisis</div>@include('analyses._table', ['analyses' => $analyses->each(fn ($a) => $a->setRelation('evidence', $evidence)), 'plain' => true])</div>
    </div>
    <div class="col-lg-5">
        <div class="card mb-3"><div class="card-header">Identitas <span class="tag tag-{{ $evidence->integrity }} ms-auto">{{ App\Models\Evidence::INTEGRITY[$evidence->integrity] }}</span></div><div class="card-body"><dl class="facts">
            <dt>Kasus</dt><dd><a href="{{ route('cases.show', $evidence->case) }}">{{ $evidence->case->case_number }}</a></dd><dt>Nama file asli</dt><dd>{{ $evidence->original_name }}</dd><dt>Nama internal</dt><dd class="hash">{{ basename($evidence->stored_path) }}</dd>
            <dt>Ukuran</dt><dd>{{ filesize_label($evidence->size) }} ({{ number_format($evidence->size, 0, ',', '.') }} byte)</dd><dt>Format</dt><dd>{{ $evidence->format ?? strtoupper($evidence->extension) }}</dd><dt>MIME</dt><dd>{{ $evidence->mime_type }}</dd>
            <dt>SHA-256</dt><dd class="hash">{{ $evidence->sha256 }}</dd>@if ($evidence->source_sha256)<dt>SHA-256 penyerah</dt><dd class="hash">{{ $evidence->source_sha256 }}</dd>@endif
            <dt>Diterima</dt><dd>{{ $evidence->received_at->format('d-m-Y H:i') }} oleh {{ $evidence->received_by }}@if ($evidence->received_from), dari {{ $evidence->received_from }}@endif</dd><dt>Diunggah oleh</dt><dd>{{ $evidence->uploader->name }}, {{ $evidence->created_at->format('d-m-Y H:i:s') }}</dd>
            <dt>Pemegang</dt><dd>{{ $evidence->custodian->name }}</dd><dt>Verifikasi terakhir</dt><dd>{{ $evidence->verified_at?->format('d-m-Y H:i:s') ?? '–' }}</dd><dt>Keterangan</dt><dd style="white-space:pre-line">{{ $evidence->description ?: '–' }}</dd></dl></div></div>
        @if ($evidence->metadata)<div class="card mb-3"><div class="card-header">Ringkasan video</div><div class="card-body">@include('analyses._metadata', ['m' => $evidence->metadata->summary, 'short' => true])</div></div>@endif
        @can('evidence.transfer') @unless ($evidence->case->isArchived())<div class="card mb-3"><div class="card-header">Pindahkan tanggung jawab</div><div class="card-body"><form method="post" action="{{ route('evidence.transfer', $evidence) }}" data-confirm="Pindahkan tanggung jawab atas barang bukti ini?">@csrf
            <label class="form-label" for="custodian_id">Penerima tanggung jawab</label><select class="form-select mb-2" id="custodian_id" name="custodian_id" required>@foreach ($custodians->where('id', '!=', $evidence->custodian_id) as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select>
            <label class="form-label" for="reason">Alasan</label><input class="form-control mb-2" id="reason" name="reason" required maxlength="1000"><button class="btn btn-sm btn-outline-primary">Pindahkan</button></form></div></div>@endunless @endcan
        <div class="card"><div class="card-header">Chain of custody @can('custody.view')<a class="ms-auto small" href="{{ route('custody.index', ['evidence' => $evidence->uuid]) }}">Lihat lengkap</a>@endcan</div>
            <div class="table-responsive" style="max-height:420px"><table class="table table-sm mb-0"><tbody>@foreach ($custody as $c)<tr><td class="ps-3 text-nowrap small mute">{{ $c->occurred_at->format('d-m-Y H:i:s') }}</td><td><strong @class(['text-danger' => $c->activity === 'hash_mismatch'])>{{ App\Models\CustodyEntry::ACTIVITIES[$c->activity] ?? $c->activity }}</strong> <span class="mute">oleh {{ $c->user?->name ?? 'Sistem' }}</span><div class="small">{{ $c->description }}</div></td></tr>@endforeach</tbody></table></div></div>
    </div>
</div>
@endsection

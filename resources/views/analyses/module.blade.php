@extends('layouts.app')
@section('title', $info[0])
@section('content')
<p class="mute">{{ $info[1] }}. Pilih analisis yang sudah selesai.</p>
<div class="card">@if ($analyses->isEmpty())<div class="card-body mute">Belum ada analisis yang selesai.</div>@else
<div class="table-responsive"><table class="table mb-0 datatable" data-order='[]'><thead><tr><th class="ps-3">Barang bukti</th><th>Kasus</th><th class="when">Selesai</th>
    @switch($module) @case('frames')<th>Frame</th><th>Frame tersimpan</th><th>Adegan</th><th>Temuan visual</th>@break @case('audio')<th>Status audio</th><th>RMS</th><th>Bagian senyap</th><th>Temuan audio</th>@break @case('deepfake')<th>Status model</th><th>Skor rata-rata</th>@break @default<th>Durasi</th><th>Temuan</th>@endswitch</tr></thead><tbody>
    @foreach ($analyses as $a)<tr><td class="id"><a href="{{ route('analyses.show', [$a, 'tab' => $module]) }}">{{ $a->evidence->evidence_number }}</a><div class="small mute">{{ $a->evidence->original_name }}</div></td><td class="id">{{ $a->evidence->case->case_number }}</td><td class="when" data-order="{{ $a->finished_at->timestamp }}">{{ $a->finished_at->format('d-m-Y H:i') }}</td>
        @switch($module) @case('frames')<td>{{ num($a->frames_summary['count']) }}</td><td>{{ $a->frames_count }}</td><td>{{ $a->scenes_count }}</td><td>{{ $a->visual_count }}</td>@break
        @case('audio')<td>{{ $a->audio->status === 'completed' ? 'Dianalisis' : $a->audio->note }}</td><td>{{ $a->audio->measurements ? num($a->audio->measurements['rms_dbfs'], 1).' dBFS' : '–' }}</td><td>{{ $a->audio->measurements['silence_count'] ?? '–' }}</td><td>{{ $a->audio_count }}</td>@break
        @case('deepfake')<td>@foreach ($a->deepfakes as $d)<span class="tag tag-{{ $d->status }}">{{ $d->status === 'MODEL NOT CONFIGURED' ? 'Model belum dikonfigurasi' : $d->status }}</span> @endforeach</td><td>{{ num($a->deepfakes->max('mean_score')) }}</td>@break
        @default<td><x-tc :time="$a->evidence->duration" /></td><td>{{ $a->finding_count }}</td>@endswitch</tr>@endforeach
</tbody></table></div>@endif</div>
@endsection

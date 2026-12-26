@php $brief = $brief ?? false; @endphp
@if ($analyses->isEmpty())
    <div class="card-body mute">Belum ada pemeriksaan. Unggah barang bukti, lalu mulai analisis dari halamannya.</div>
@else
<div class="table-responsive"><table class="table mb-0 {{ ($plain ?? false) ? '' : 'datatable' }}" data-order='[]'>
    <thead><tr>@if ($brief)<th class="when">Waktu</th><th>Diminta oleh</th>@else<th>Barang bukti</th><th>Kasus</th><th>Diminta oleh</th><th class="when">Waktu</th>@endif<th>Status</th><th>Temuan</th><th>Klasifikasi</th></tr></thead><tbody>
    @foreach ($analyses as $a)
        <tr>@if ($brief)<td class="when"><a href="{{ route('analyses.show', $a) }}">{{ $a->created_at->format('d-m-Y H:i') }}</a></td><td>{{ $a->requester->name }}</td>@else<td class="id"><a href="{{ route('analyses.show', $a) }}">{{ $a->evidence->evidence_number }}</a><div class="small mute text-truncate">{{ $a->evidence->original_name }}</div></td>
            <td class="id">{{ $a->evidence->case->case_number }}</td><td>{{ $a->requester->name }}</td><td class="when" data-order="{{ $a->created_at->timestamp }}">{{ $a->created_at->format('d-m-Y H:i') }}</td>@endif
            <td>@if ($a->status === 'completed')<span class="mute">Selesai</span>@else<span class="tag tag-{{ $a->status }}">{{ App\Models\AnalysisJob::STATUSES[$a->status] }}</span>@endif</td><td>{{ $a->status === 'completed' ? $a->finding_count : '–' }}</td>
            <td>@if ($a->classification)<span class="tag tag-{{ $a->classification }}">{{ App\Models\ForensicReport::CLASSIFICATIONS[$a->classification] }}</span>@else – @endif</td></tr>
    @endforeach
</tbody></table></div>
@endif

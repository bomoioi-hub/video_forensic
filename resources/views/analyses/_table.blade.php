@if ($analyses->isEmpty())
    <div class="card-body mute">Belum ada pemeriksaan. Unggah barang bukti, lalu mulai analisis dari halamannya.</div>
@else
<div class="table-responsive"><table class="table mb-0 {{ ($plain ?? false) ? '' : 'datatable' }}" data-order='[]'>
    <thead><tr><th class="ps-3">Barang bukti</th><th>Kasus</th><th>Diminta oleh</th><th>Waktu</th><th>Status</th><th>Temuan</th><th>Klasifikasi</th></tr></thead><tbody>
    @foreach ($analyses as $a)
        <tr><td class="ps-3"><a href="{{ route('analyses.show', $a) }}">{{ $a->evidence->evidence_number }}</a><div class="small mute text-truncate" style="max-width:240px">{{ $a->evidence->original_name }}</div></td>
            <td>{{ $a->evidence->case->case_number }}</td><td>{{ $a->requester->name }}</td><td data-order="{{ $a->created_at->timestamp }}">{{ $a->created_at->format('d-m-Y H:i') }}</td>
            <td><span class="tag tag-{{ $a->status }}">{{ App\Models\AnalysisJob::STATUSES[$a->status] }}</span></td><td>{{ $a->status === 'completed' ? $a->finding_count : '–' }}</td>
            <td>@if ($a->classification)<span class="tag tag-{{ $a->classification }}">{{ App\Models\ForensicReport::CLASSIFICATIONS[$a->classification] }}</span>@else – @endif</td></tr>
    @endforeach
</tbody></table></div>
@endif

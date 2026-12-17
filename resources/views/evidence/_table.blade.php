@if ($evidences->isEmpty())<div class="card-body mute">Belum ada barang bukti.</div>@else
<div class="table-responsive"><table class="table mb-0 {{ ($hideCase ?? false) ? '' : 'datatable' }}" data-order='[]'><thead><tr><th class="ps-3">Nomor</th><th>Nama file asli</th>@unless ($hideCase ?? false)<th>Kasus</th>@endunless<th>Ukuran</th><th>Durasi</th><th>Pemegang</th><th>Integritas</th><th>Status</th></tr></thead><tbody>
    @foreach ($evidences as $e)<tr><td class="ps-3"><a href="{{ route('evidence.show', $e) }}">{{ $e->evidence_number }}</a></td><td class="text-break">{{ $e->original_name }}</td>@unless ($hideCase ?? false)<td><a href="{{ route('cases.show', $e->case) }}">{{ $e->case->case_number }}</a></td>@endunless
        <td data-order="{{ $e->size }}" class="text-nowrap">{{ filesize_label($e->size) }}</td><td>{{ timecode($e->duration) }}</td><td>{{ $e->custodian->name }}</td>
        <td><span class="tag tag-{{ $e->integrity }}">{{ App\Models\Evidence::INTEGRITY[$e->integrity] }}</span></td><td><span class="tag tag-{{ $e->status }}">{{ App\Models\Evidence::STATUSES[$e->status] }}</span></td></tr>@endforeach
</tbody></table></div>@endif

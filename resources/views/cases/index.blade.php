@extends('layouts.app')
@section('title', $archived ? 'Arsip kasus' : 'Kasus')
@section('actions')
    <a class="btn btn-sm btn-outline-primary" href="{{ route('cases.index', $archived ? [] : ['view' => 'archived']) }}">{{ $archived ? 'Kasus aktif' : 'Arsip' }}</a>
    @can('cases.create')<a class="btn btn-sm btn-primary" href="{{ route('cases.create') }}"><i class="bi bi-plus-lg me-1"></i>Kasus baru</a>@endcan
@endsection
@section('content')
<div class="card">
    @if ($cases->isEmpty())<div class="card-body mute">{{ $archived ? 'Belum ada kasus yang diarsipkan.' : 'Belum ada kasus. Buat kasus pertama untuk mulai menerima barang bukti.' }}</div>@else
    <div class="table-responsive"><table class="table mb-0 datatable" data-order='[]'><thead><tr><th class="ps-3">Nomor</th><th>Nama kasus</th><th class="when">Tanggal</th><th>Investigator</th><th>Barang bukti</th><th>Laporan</th><th>Status</th></tr></thead><tbody>
        @foreach ($cases as $c)<tr><td class="id"><a href="{{ route('cases.show', $c) }}">{{ $c->case_number }}</a></td><td>{{ $c->name }}</td><td class="when" data-order="{{ $c->case_date->timestamp }}">{{ $c->case_date->format('d-m-Y') }}</td>
            <td>{{ $c->investigator->name }}</td><td>{{ $c->evidences_count }}</td><td>{{ $c->reports_count }}</td><td><span class="tag tag-{{ $c->status }}">{{ App\Models\ForensicCase::STATUSES[$c->status] }}</span></td></tr>@endforeach
    </tbody></table></div>@endif
</div>
@endsection

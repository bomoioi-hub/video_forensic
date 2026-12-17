@extends('layouts.app')
@section('title', 'Audit log')
@section('actions')<button class="btn btn-sm btn-outline-primary" data-chain="{{ route('settings.audit.verify') }}"><i class="bi bi-shield-check me-1"></i>Periksa rantai</button>@endsection
@section('content')
@include('settings._nav')
<form class="d-flex gap-2 mb-3" style="max-width:480px"><input class="form-control" name="q" value="{{ request('q') }}" placeholder="Cari aktivitas atau keterangan" aria-label="Cari"><button class="btn btn-primary">Cari</button></form>
<div class="card"><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th class="ps-3">ID</th><th>Waktu</th><th>Pengguna</th><th>Aktivitas</th><th>Keterangan</th><th>IP</th><th>Hash</th></tr></thead><tbody>@forelse ($logs as $l)<tr><td class="ps-3">{{ $l->id }}</td><td class="text-nowrap">{{ $l->occurred_at->format('d-m-Y H:i:s') }}</td><td>{{ $l->user?->name ?? 'Sistem' }}</td><td><code>{{ $l->activity }}</code></td><td>{{ $l->description }}@if ($l->details)<div class="small mute text-break">{{ Str::limit($l->details, 240) }}</div>@endif</td><td>{{ $l->ip_address }}</td><td class="hash" title="{{ $l->current_hash }}">{{ substr($l->current_hash, 0, 10) }}…</td></tr>@empty<tr><td colspan="7" class="p-3 mute">Tidak ada catatan.</td></tr>@endforelse</tbody></table></div></div><div class="mt-3">{{ $logs->links() }}</div>
@endsection

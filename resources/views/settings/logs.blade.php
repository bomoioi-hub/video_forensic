@extends('layouts.app')
@section('title', 'Log aplikasi')
@section('content')
@include('settings._nav')
<div class="card"><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th class="ps-3">Waktu</th><th>Tingkat</th><th>Sumber</th><th>Pesan</th></tr></thead><tbody>@forelse ($logs as $l)<tr><td class="ps-3 text-nowrap">{{ $l->created_at }}</td><td><span class="tag {{ in_array($l->level, ['error', 'critical']) ? 'tag-failed' : '' }}">{{ $l->level }}</span></td><td>{{ $l->source }}</td><td class="text-break">{{ $l->message }}@if ($l->context)<div class="small mute">{{ $l->context }}</div>@endif</td></tr>@empty<tr><td colspan="4" class="p-3 mute">Belum ada log.</td></tr>@endforelse</tbody></table></div></div><div class="mt-3">{{ $logs->links() }}</div>
@endsection

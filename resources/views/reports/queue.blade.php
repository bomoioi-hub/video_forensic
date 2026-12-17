@extends('layouts.app')
@section('title', 'Review laporan')
@section('content')<p class="mute">Laporan yang diajukan, sedang ditinjau, atau sudah disetujui dan menunggu penerbitan.</p><div class="card">@include('reports._table')</div>@endsection

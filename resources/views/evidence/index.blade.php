@extends('layouts.app')
@section('title', 'Barang bukti')
@section('actions')@can('evidence.upload')<a class="btn btn-sm btn-primary" href="{{ route('evidence.create') }}"><i class="bi bi-upload me-1"></i>Unggah video</a>@endcan @endsection
@section('content')<div class="card">@include('evidence._table')</div>@endsection

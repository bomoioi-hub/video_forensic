@extends('errors.layout', ['code' => 403, 'heading' => 'Akses ditolak'])
@section('title', 'Akses ditolak')
@section('message'){{ in_array($exception->getMessage(), ['', 'This action is unauthorized.'], true) ? 'Akun Anda tidak memiliki izin untuk melakukan ini.' : $exception->getMessage() }}@endsection

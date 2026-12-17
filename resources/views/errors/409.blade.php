@extends('errors.layout', ['code' => 409, 'heading' => 'Tidak dapat diproses'])
@section('title', 'Tidak dapat diproses')
@section('message'){{ in_array($exception->getMessage(), ['', 'This action is unauthorized.'], true) ? 'Keadaan data saat ini tidak mengizinkan tindakan tersebut.' : $exception->getMessage() }}@endsection

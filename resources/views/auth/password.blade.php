@extends('layouts.app')
@section('title', 'Akun dan kata sandi')
@section('content')
@if (auth()->user()->must_change_password)<div class="alert alert-warning">Anda memakai kata sandi sementara. Gantilah sebelum melanjutkan.</div>@endif
<div class="row g-3">
    <div class="col-lg-5"><div class="card"><div class="card-header">Ganti kata sandi</div><div class="card-body">
        <form method="post" action="{{ route('password.update') }}">
            @csrf @method('put')
            <div class="mb-3"><label class="form-label" for="cp">Kata sandi saat ini</label><input class="form-control" id="cp" type="password" name="current_password" required autocomplete="current-password"></div>
            <div class="mb-3"><label class="form-label" for="np">Kata sandi baru</label><input class="form-control" id="np" type="password" name="password" required autocomplete="new-password"><div class="form-text">Minimal 12 karakter dengan huruf besar, huruf kecil, dan angka.</div></div>
            <div class="mb-3"><label class="form-label" for="rp">Ulangi kata sandi baru</label><input class="form-control" id="rp" type="password" name="password_confirmation" required autocomplete="new-password"></div>
            <button class="btn btn-primary">Simpan kata sandi</button>
        </form>
    </div></div></div>
    @unless (auth()->user()->must_change_password)
    <div class="col-lg-7"><div class="card"><div class="card-header">Token REST API</div><div class="card-body">
        <p class="mute">Token memberi akses baca ke <code>/api/v1</code> dengan izin akun ini dan berlaku 90 hari.</p>
        @if (session('token'))<div class="alert alert-success">Salin token ini sekarang; ia tidak akan ditampilkan lagi.<div class="hash mt-1 user-select-all">{{ session('token') }}</div></div>@endif
        <form class="d-flex gap-2 mb-3" method="post" action="{{ route('tokens.store') }}">@csrf<input class="form-control" name="name" placeholder="Nama token, misalnya: skrip statistik" required aria-label="Nama token"><button class="btn btn-outline-primary text-nowrap">Buat token</button></form>
        @if ($tokens->isNotEmpty())
        <table class="table"><thead><tr><th>Nama</th><th>Terakhir dipakai</th><th>Berlaku sampai</th><th></th></tr></thead><tbody>
            @foreach ($tokens as $t)<tr><td>{{ $t->name }}</td><td>{{ $t->last_used_at?->format('d-m-Y H:i') ?? 'Belum pernah' }}</td><td>{{ $t->expires_at?->format('d-m-Y') }}</td>
                <td class="text-end"><form method="post" action="{{ route('tokens.destroy', $t->id) }}" data-confirm="Cabut token ini?">@csrf @method('delete')<button class="btn btn-sm btn-outline-danger">Cabut</button></form></td></tr>@endforeach
        </tbody></table>@endif
    </div></div></div>
    @endunless
</div>
@endsection

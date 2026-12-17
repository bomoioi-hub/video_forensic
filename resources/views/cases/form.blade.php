@extends('layouts.app')
@section('title', $case->exists ? 'Ubah kasus '.$case->case_number : 'Kasus baru')
@section('content')
<form class="card" method="post" action="{{ $case->exists ? route('cases.update', $case) : route('cases.store') }}">
    @csrf @if ($case->exists) @method('put') @endif
    <div class="card-body row g-3">
        <div class="col-md-4"><label class="form-label" for="case_number">Nomor kasus</label><input class="form-control" id="case_number" name="case_number" value="{{ old('case_number', $case->case_number) }}" maxlength="100"><div class="form-text">Kosongkan untuk nomor otomatis.</div></div>
        <div class="col-md-5"><label class="form-label" for="name">Nama kasus</label><input class="form-control" id="name" name="name" value="{{ old('name', $case->name) }}" required></div>
        <div class="col-md-3"><label class="form-label" for="case_date">Tanggal kasus</label><input class="form-control" id="case_date" type="date" name="case_date" value="{{ old('case_date', $case->case_date?->format('Y-m-d')) }}" required></div>
        <div class="col-md-4"><label class="form-label" for="investigator_id">Investigator</label>
            @can('cases.view_all')<select class="form-select" id="investigator_id" name="investigator_id" required>@foreach ($investigators as $u)<option value="{{ $u->id }}" @selected(old('investigator_id', $case->investigator_id ?? auth()->id()) == $u->id)>{{ $u->name }}</option>@endforeach</select>
            @else<input class="form-control" value="{{ $case->investigator?->name ?? auth()->user()->name }}" disabled><input type="hidden" name="investigator_id" value="{{ $case->investigator_id ?? auth()->id() }}">@endcan</div>
        <div class="col-md-4"><label class="form-label" for="unit">Unit kerja</label><input class="form-control" id="unit" name="unit" value="{{ old('unit', $case->unit ?? auth()->user()->unit) }}"></div>
        @if ($case->exists)<div class="col-md-4"><label class="form-label" for="status">Status</label><select class="form-select" id="status" name="status">@foreach (['open', 'in_progress', 'completed'] as $s)<option value="{{ $s }}" @selected(old('status', $case->status) === $s)>{{ App\Models\ForensicCase::STATUSES[$s] }}</option>@endforeach</select></div>@endif
        <div class="col-12"><label class="form-label" for="description">Deskripsi</label><textarea class="form-control" id="description" name="description" rows="4">{{ old('description', $case->description) }}</textarea></div>
        <div class="col-12"><label class="form-label" for="notes">Catatan</label><textarea class="form-control" id="notes" name="notes" rows="3">{{ old('notes', $case->notes) }}</textarea></div>
        <div class="col-12"><button class="btn btn-primary">Simpan kasus</button> <a class="btn btn-light" href="{{ $case->exists ? route('cases.show', $case) : route('cases.index') }}">Batal</a></div>
    </div>
</form>
@endsection

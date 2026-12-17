@if (session('ok'))<div class="alert alert-success" role="status">{{ session('ok') }}</div>@endif
@if ($errors->any())
    <div class="alert alert-danger" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif

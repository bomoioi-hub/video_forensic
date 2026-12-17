<table class="kv">@foreach ($rows as $k => $x)<tr><td>{{ $k }}</td><td>{{ $x === null || $x === '' ? '–' : $x }}</td></tr>@endforeach</table>

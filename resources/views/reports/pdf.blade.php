@php
    use App\Models\CustodyEntry; use App\Models\ForensicReport; use App\Models\ManipulationIndicator as Indicator;
    $e = $s['evidence']; $m = $s['metadata']; $a = $s['analysis']; $id = $s['identity']; $env = $a['environment']; $methods = collect($s['methods'])->keyBy('code'); $findings = collect($s['findings']);
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y H:i:s') : '–';
    $of = fn (string ...$codes) => $findings->whereIn('code', $codes)->where('severity', '!=', 'info');
    $kv = fn (array $rows) => view('reports.pdf-kv', ['rows' => $rows]);
    $list = fn ($items, $empty = 'Tidak ada temuan pada bagian ini.') => view('reports.pdf-findings', ['items' => $items, 'empty' => $empty]);
    $flat = fn (?array $x) => collect($x)->except(['images', 'points', 'signs_available'])->map(fn ($v) => num($v))->all();
@endphp
<!doctype html>
<html lang="id"><head><meta charset="utf-8"><style>
@page{margin:54pt 45pt 58pt}
body{font-family:"DejaVu Sans",sans-serif;font-size:8.6pt;color:#1f2937;line-height:1.42}
h1{font-size:14pt;color:#12305a;border-bottom:1.5pt solid #12305a;padding-bottom:4px;margin:0 0 12px;page-break-before:always}
h2{font-size:10.5pt;color:#12305a;margin:15px 0 6px;page-break-after:avoid}
p{margin:0 0 7px}
table{width:100%;border-collapse:collapse;margin:0 0 10px}
td,th{border:.5pt solid #cfd6e0;padding:3.5px 6px;vertical-align:top;text-align:left;word-wrap:break-word}
th{background:#e8eef7;color:#12305a;font-weight:bold;font-size:8pt}
tr{page-break-inside:avoid}
thead{display:table-header-group}
.kv td:first-child{width:33%;background:#f6f8fb;color:#475467}
.mono{font-family:"DejaVu Sans Mono",monospace;font-size:7.2pt;word-break:break-all}
.small{font-size:7.4pt;color:#667085}
.f{border:.5pt solid #cfd6e0;border-left:3pt solid #8a94a3;padding:6px 9px;margin-bottom:7px;page-break-inside:avoid}
.f-high{border-left-color:#b42318}.f-medium{border-left-color:#d99a2b}.f-low{border-left-color:#6d9bcc}
.box{border:.8pt solid #12305a;background:#f6f8fb;padding:9px 12px;margin:6px 0 11px;page-break-inside:avoid}
.red{color:#b42318;font-weight:bold}
img.chart{width:100%;margin-bottom:5px}
.cover{text-align:center;padding-top:14px}
.cover .kv{width:84%;margin:26px auto 0;text-align:left}
.frames td{width:33.3%;text-align:center;font-size:7.2pt;border:none;padding:4px}
.frames img{width:100%;border:.5pt solid #cfd6e0}
.sign td{width:50%;border:none;text-align:center;padding-top:8px}
</style></head><body>
<div class="cover">
    @if ($logo)<img src="{{ $logo }}" style="height:84px;margin-bottom:12px"><br>@endif
    @if ($id['institution_name'])<div style="font-size:14pt;font-weight:bold">{{ $id['institution_name'] }}</div>@endif
    <div style="font-size:11pt">{{ $id['lab_name'] }}</div><div class="small">{{ implode(' · ', array_filter([$id['institution_address'], $id['institution_contact']])) }}</div>
    <div style="margin:50px 0 8px;font-size:20pt;font-weight:bold;color:#12305a">VIDEO FORENSIC<br>EXAMINATION REPORT</div>
    <div>Laporan Pemeriksaan Forensik Video Digital</div>
    @if ($v->kind !== 'final')<div class="red" style="margin-top:12px">DRAFT – BELUM DISETUJUI</div>@endif
    {{ $kv(['Nomor laporan' => $r->report_number.' (versi '.$v->version.')', 'Nomor kasus' => $s['case']['number'], 'Nomor barang bukti' => $e['evidence_number'], 'Pemeriksa' => $s['examiner']['name'], 'Tanggal pemeriksaan' => $date($a['finished_at']), 'Tanggal '.($v->kind === 'final' ? 'penerbitan' : 'pembuatan draft') => now()->format('d-m-Y')]) }}
    <img src="{{ $qr }}" style="width:104px;margin-top:22px"><div class="small">Pindai untuk memverifikasi laporan<br>{{ $url }}</div>
</div>

<h1>BAB I – IDENTITAS PEMERIKSAAN</h1>
<h2>Kasus</h2>{{ $kv(['Nomor dan nama kasus' => $s['case']['number'].' – '.$s['case']['name'], 'Tanggal kasus' => \Illuminate\Support\Carbon::parse($s['case']['date'])->format('d-m-Y'), 'Investigator' => $s['case']['investigator'], 'Unit kerja' => $s['case']['unit']]) }}
<h2>Barang bukti</h2>
{{ $kv(['Nomor barang bukti' => $e['evidence_number'], 'Keterangan' => $e['description'], 'Diterima' => $date($e['received_at']).' oleh '.$e['received_by'].($e['received_from'] ? ', dari '.$e['received_from'] : ''), 'Nama file asli' => $e['original_name'], 'Ukuran' => filesize_label($e['size']).' ('.number_format($e['size'], 0, ',', '.').' byte)',
    'Format' => $e['format'].' (.'.$e['extension'].', '.$e['mime_type'].')', 'Durasi' => timecode($m['duration']), 'Resolusi' => $m['video']['width'].' × '.$m['video']['height'].' piksel', 'Codec video' => $m['video']['codec_long'], 'Frame rate' => num($m['video']['avg_frame_rate']).' fps (terukur '.num($a['frames']['measured_fps']).' fps)']) }}
<table class="kv"><tr><td>SHA-256 barang bukti</td><td class="mono">{{ $e['sha256'] }}</td></tr>@if ($e['source_sha256'])<tr><td>SHA-256 dari penyerah</td><td class="mono">{{ $e['source_sha256'] }} <span @class(['red' => strtolower($e['source_sha256']) !== $e['sha256']])>{{ strtolower($e['source_sha256']) === $e['sha256'] ? '(sesuai)' : '(BERBEDA)' }}</span></td></tr>@endif
<tr><td>SHA-256 salinan yang dianalisis</td><td class="mono">{{ $a['input_sha256'] }} {{ $a['input_sha256'] === $e['sha256'] ? '(sesuai)' : '(BERBEDA)' }}</td></tr></table>

<h1>BAB II – METODOLOGI</h1>
<p>Pemeriksaan dilakukan terhadap salinan kerja yang SHA-256-nya sama dengan barang bukti asli. Berkas asli hanya dibaca untuk verifikasi hash. Laporan ini membedakan empat hal: fakta terukur, anomali, interpretasi teknis, dan kesimpulan.</p>
<h2>Lingkungan dan perangkat lunak</h2>{{ $kv(['Aplikasi' => $id['app_name'].' '.config('vfa.version'), 'Mesin analisis' => $env['engine_version'].' pada Python '.$env['python'], 'Sistem operasi' => $env['platform'], 'Pustaka' => collect($env['tools'])->filter()->map(fn ($ver, $n) => "$n $ver")->join('; '), 'Waktu analisis' => $date($a['started_at']).' sampai '.$date($a['finished_at']), 'ID analisis' => $a['uuid']]) }}
<h2>Metode</h2><table><thead><tr><th style="width:23%">Metode</th><th>Uraian</th><th style="width:15%">Keadaan</th></tr></thead><tbody>@foreach ($s['methods'] as $x)<tr><td>{{ $x['name'] }}</td><td>{{ $x['description'] }}</td><td>{{ $x['status'] === 'completed' ? 'Dijalankan' : 'Tidak dijalankan' }}</td></tr>@endforeach</tbody></table>
<h2>Parameter pemeriksaan</h2>{{ $kv($flat($a['parameters'])) }}
<h2>Model AI</h2>@php $used = collect($s['deepfake'])->filter(fn ($d) => $d['model']); @endphp
@forelse ($used as $d)<p>{{ $d['model']['name'] }} versi {{ $d['model']['version'] }}, lisensi {{ $d['model']['license'] }}, SHA-256 <span class="mono">{{ $d['model']['sha256'] }}</span>.</p>@empty<p>Tidak ada model AI yang digunakan (MODEL NOT CONFIGURED).</p>@endforelse
@foreach ($a['warnings'] ?? [] as $w)<p><strong>Catatan pelaksanaan:</strong> {{ $w }}</p>@endforeach

<h1>BAB III – METADATA ANALYSIS</h1>
{{ $kv(['Container' => $m['format_long_name'], 'Waktu pembuatan' => $m['creation_time'] ?? $m['video']['creation_time'] ?? 'Tidak tersedia', 'Encoder' => $m['encoder'] ?? 'Tidak tersedia', 'Bitrate total' => $m['bit_rate'] ? num($m['bit_rate'] / 1000, 0).' kbps' : 'Tidak tersedia', 'Jumlah stream' => $m['stream_count'], 'Codec dan profil' => $m['video']['codec'].' '.$m['video']['profile'],
    'Frame rate nominal / rata-rata' => num($m['video']['r_frame_rate']).' / '.num($m['video']['avg_frame_rate']).' fps', 'Rasio tampilan' => $m['video']['display_aspect_ratio'] ?? 'Tidak tersedia', 'Format piksel' => $m['video']['pix_fmt'], 'Ruang warna' => $m['video']['color_space'] ?? 'Tidak tersedia', 'Waktu mulai stream video' => num($m['video']['start_time']).' detik', 'Frame menurut container / didekode' => ($m['video']['nb_frames'] ?? 'tidak tercatat').' / '.$a['frames']['count']]) }}
<h2>Pemeriksaan konsistensi</h2>{{ $list($findings->where('code', 'metadata_consistency'), 'Tidak ada ketidakkonsistenan yang tercatat.') }}
<p class="small">Keterbatasan: {{ $methods['metadata_consistency']['limitations'] }}</p>

<h1>BAB IV – FRAME ANALYSIS</h1>
<p>Sebanyak {{ num($a['frames']['count']) }} frame didekode dan {{ num($a['frames']['analyzed']) }} frame dianalisis (setiap frame ke-{{ $a['frames']['step'] }}). Deteksi adegan menghasilkan {{ count($s['scenes']) }} adegan.</p>
<h2>Adegan</h2><table><thead><tr><th>Adegan</th><th>Mulai</th><th>Selesai</th><th>Durasi (detik)</th><th>Frame</th></tr></thead><tbody>@foreach (array_slice($s['scenes'], 0, 60) as $c)<tr><td>{{ $c['scene_number'] }}</td><td>{{ timecode($c['start_time']) }}</td><td>{{ timecode($c['end_time']) }}</td><td>{{ num($c['duration']) }}</td><td>{{ $c['start_frame'] }}–{{ $c['end_frame'] }}</td></tr>@endforeach</tbody></table>@if (count($s['scenes']) > 60)<p class="small">Ditampilkan 60 dari {{ count($s['scenes']) }} adegan.</p>@endif
<h2>Frame sekitar temuan</h2>
@php $important = collect($s['frames'])->filter(fn ($f) => in_array($f['reason'], ['finding', 'finding_context', 'bookmark']) || $f['is_bookmarked'])->take(12); @endphp
@if ($important->isEmpty())<p>Tidak ada frame yang terkait temuan atau ditandai pemeriksa. Frame berkala tersedia pada lampiran.</p>@else @include('reports.pdf-frames', ['frames' => $important]) @endif
<h2>Perbandingan antar-frame</h2><img class="chart" src="{{ $image($a['charts']['difference']) }}"><img class="chart" src="{{ $image($a['charts']['ssim']) }}">

<h1>BAB V – MANIPULATION ANALYSIS</h1>
<p>Anomali pada bab ini adalah ketidakwajaran teknis. Keberadaannya bukan bukti bahwa video sengaja dimanipulasi, dan ketiadaannya bukan bukti bahwa video asli.</p>
@foreach (['frame_duplication' => null, 'frame_insertion' => null, 'frame_deletion' => null, 'video_splicing' => null, 'compression_analysis' => 'frame_size', 'noise_analysis' => 'noise', 'optical_flow' => 'flow', 'color_lighting' => 'luma', 'error_level_analysis' => null] as $code => $chart)
    @php $x = $methods[$code]; @endphp<h2>{{ $x['name'] }}</h2><p><strong>Hasil:</strong> {{ $x['result'] }}</p>@if ($chart)<img class="chart" src="{{ $image($a['charts'][$chart]) }}">@endif
    @if ($code !== 'error_level_analysis'){{ $list($of($code), $x['interpretation']) }}@else<table class="frames"><tr>@foreach (array_slice($x['measurements']['images'] ?? [], 0, 3) as $im)<td><img src="{{ $image($im['file'], 420) }}"><br>Frame {{ $im['frame'] }}</td>@endforeach</tr></table>@endif
    <p class="small">Keterbatasan: {{ $x['limitations'] }}</p>@endforeach

<h1>BAB VI – DEEPFAKE ANALYSIS</h1>
@foreach ($s['deepfake'] as $d)@if ($d['model'])<h2>{{ $d['model']['name'] }}</h2>{{ $kv(['Versi' => $d['model']['version'], 'Lisensi' => $d['model']['license'], 'Keadaan' => $d['status'], 'Hasil' => $d['message'], 'Frame yang dianalisis' => $d['frames_examined'], 'Confidence score rata-rata' => num($d['mean_score']), 'Confidence score maksimum' => num($d['max_score']), 'Evaluasi menurut pembuat' => $d['model']['evaluation'] ?: 'Tidak dicantumkan', 'Keterbatasan model' => $d['model']['limitations'] ?: 'Tidak dicantumkan']) }}@else<div class="box"><strong>{{ $d['status'] }}</strong><br>{{ $d['message'] }}</div>@endif @endforeach
{{ $list($of('deepfake_detection'), 'Tidak ada temuan dari model deteksi.') }}<p class="small">Keterbatasan: {{ $methods['deepfake_detection']['limitations'] }}</p>

<h1>BAB VII – AUDIO FORENSICS</h1>
@if ($au = $s['audio']['measurements'])
{{ $kv(['Codec' => $m['audio']['codec_long'], 'Laju sampel / kanal' => num($m['audio']['sample_rate'], 0).' Hz / '.$m['audio']['channels'], 'Durasi' => timecode($au['duration']), 'RMS / puncak' => num($au['rms_dbfs'], 1).' / '.num($au['peak_dbfs'], 1).' dBFS', 'Lantai noise' => num($au['noise_floor_dbfs'], 1).' dBFS', 'Frekuensi dominan' => num($au['dominant_frequency_hz'], 0).' Hz', 'Lebar pita 99%' => num($au['bandwidth_99_hz'], 0).' Hz', 'Bagian senyap' => $au['silence_count'].' ('.num($au['silence_total'], 2).' detik)', 'Sampel clipping' => num($au['clipped_samples'])]) }}
<img class="chart" src="{{ $image($a['charts']['waveform']) }}"><img class="chart" src="{{ $image($a['charts']['spectrogram']) }}">
<h2>Anomali audio</h2>{{ $list($of('audio_discontinuity', 'audio_splicing')) }}
<h2>Sinkronisasi audio dan video</h2>@php $sy = $s['audio']['sync']; @endphp<table><thead><tr><th></th><th>Video</th><th>Audio</th><th>Selisih</th></tr></thead><tbody><tr><td>Waktu mulai (detik)</td><td>{{ num($sy['video_start']) }}</td><td>{{ num($sy['audio_start']) }}</td><td>{{ num($sy['start_delta']) }}</td></tr><tr><td>Durasi (detik)</td><td>{{ num($sy['video_duration']) }}</td><td>{{ num($sy['audio_duration']) }}</td><td>{{ num($sy['duration_delta']) }}</td></tr></tbody></table>
{{ $list($of('av_sync'), 'Waktu mulai dan durasi kedua stream berada dalam toleransi.') }}<p class="small">Keterbatasan: {{ $methods['av_sync']['limitations'] }} {{ $methods['audio_splicing']['limitations'] }}</p>
@else<p>{{ $s['audio']['note'] }}</p>@endif

<h1>BAB VIII – CHAIN OF CUSTODY</h1>
<p>Keadaan catatan pada {{ $date($s['generated_at']) }}. Rantai HMAC: <strong @class(['red' => ! $s['custody_check']['ok']])>{{ $s['custody_check']['ok'] ? 'utuh, '.$s['custody_check']['checked'].' catatan diperiksa' : 'BERMASALAH – '.$s['custody_check']['problem'] }}</strong>.</p>
<table><thead><tr><th style="width:17%">Waktu</th><th style="width:17%">Pengguna</th><th style="width:16%">Aktivitas</th><th>Keterangan</th><th style="width:13%">Hash catatan</th></tr></thead><tbody>@foreach ($s['custody'] as $c)<tr><td>{{ $date($c['time']) }}</td><td>{{ $c['user'] }}</td><td>{{ CustodyEntry::ACTIVITIES[$c['activity']] ?? $c['activity'] }}</td><td>{{ $c['description'] }}</td><td class="mono">{{ substr($c['hash'], 0, 12) }}</td></tr>@endforeach</tbody></table>
<h2>Riwayat verifikasi hash</h2><table><thead><tr><th style="width:17%">Waktu</th><th style="width:17%">Konteks</th><th>SHA-256</th><th style="width:11%">Hasil</th></tr></thead><tbody>@foreach ($s['hashes'] as $h)<tr><td>{{ $date($h['time']) }}</td><td>{{ ['reception' => 'Penerimaan', 'source_claim' => 'Hash penyerah', 'storage' => 'Berkas di disk', 'working_copy' => 'Salinan kerja', 'before_analysis' => 'Sebelum analisis', 'manual' => 'Manual'][$h['context']] ?? $h['context'] }}</td><td class="mono">{{ $h['hash'] }}</td><td @class(['red' => ! $h['matches']])>{{ $h['matches'] ? 'Sesuai' : 'BERBEDA' }}</td></tr>@endforeach</tbody></table>

<h1>BAB IX – KESIMPULAN</h1>
<div class="box"><div style="font-size:12pt;font-weight:bold;color:#12305a">{{ ForensicReport::CLASSIFICATIONS[$v->classification] }}</div><p style="margin:5px 0 0">{{ App\Services\ConclusionEngine::meaning($v->classification) }}</p></div>
@if ($v->classification !== $v->system_classification)<p><strong>Klasifikasi sistem:</strong> {{ ForensicReport::CLASSIFICATIONS[$v->system_classification] }}. Pemeriksa menetapkan klasifikasi berbeda dengan alasan: {{ $v->justification }}</p>@endif
<h2>Dasar kesimpulan</h2>@foreach ($s['system']['reasons'] as $x)<p>{{ $x }}</p>@endforeach
@php $strong = $findings->whereIn('severity', ['high', 'medium']); @endphp
@if ($strong->isNotEmpty())<table><thead><tr><th>Temuan</th><th style="width:21%">Metode</th><th style="width:22%">Posisi</th><th style="width:9%">Tingkat</th></tr></thead><tbody>@foreach ($strong as $x)<tr><td>{{ $x['title'] }}</td><td>{{ $x['method'] }}</td><td>{{ $x['start_time'] === null ? '–' : timecode($x['start_time']).', frame '.$x['start_frame'] }}</td><td>{{ Indicator::SEVERITIES[$x['severity']] }}</td></tr>@endforeach</tbody></table>@endif
@if ($v->examiner_notes)<h2>Uraian pemeriksa</h2><p>{!! nl2br(e($v->examiner_notes)) !!}</p>@endif
<h2>Batas pemeriksaan</h2><p>Tidak ada satu algoritma yang dapat menjamin autentisitas video dalam semua kondisi. Tidak adanya anomali bukan bukti video asli, dan adanya anomali bukan bukti manipulasi yang disengaja. Laporan ini tidak menilai maksud, pelaku, atau kesalahan hukum.</p>
<table class="sign" style="margin-top:20px;page-break-inside:avoid"><tr><td>Pemeriksa<br><br><br><br><br>________________________________<br><strong>{{ $s['examiner']['name'] }}</strong><br>{{ $s['examiner']['title'] }}</td>
<td>Reviewer<br>@if (isset($s['approval']))<span class="small">Disetujui dalam sistem {{ $date($s['approval']['approved_at']) }}</span>@endif<br><br><br><br>________________________________<br><strong>{{ $s['approval']['reviewer'] ?? '(belum ditetapkan)' }}</strong><br>{{ $s['approval']['reviewer_title'] ?? '' }}</td></tr></table>

<h1>LAMPIRAN</h1>
<h2>A. Frame tersimpan</h2>@include('reports.pdf-frames', ['frames' => collect($s['frames'])])
<h2>B. Temuan tingkat informasi</h2>{{ $list($findings->where('severity', 'info')->where('code', '!=', 'metadata_consistency')) }}
<h2>C. Parameter dan pengukuran tiap metode</h2>@foreach ($s['methods'] as $x)@if ($x['status'] === 'completed')<p style="margin:8px 0 3px"><strong>{{ $x['name'] }}</strong></p>{{ $kv(collect($flat($x['parameters']))->mapWithKeys(fn ($val, $k) => ["Parameter: $k" => $val])->all() + $flat($x['measurements'])) }}@endif @endforeach
<h2>D. Aturan klasifikasi otomatis</h2>@foreach ($s['rules'] as $x)<p>{{ $x }}</p>@endforeach
<h2>E. Metadata lengkap (FFprobe)</h2>@foreach (array_merge([['codec_type' => 'container'] + ($s['metadata_raw']['format'] ?? [])], $s['metadata_raw']['streams'] ?? []) as $x)<p style="margin:8px 0 3px"><strong>{{ ucfirst($x['codec_type'] ?? 'stream') }}</strong></p>{{ $kv(collect($x)->except(['disposition', 'extradata'])->flatMap(fn ($val, $k) => is_array($val) ? collect(Arr::dot($val))->mapWithKeys(fn ($w, $q) => ["$k.$q" => (string) $w]) : [$k => (string) $val])->all()) }}@endforeach
</body></html>

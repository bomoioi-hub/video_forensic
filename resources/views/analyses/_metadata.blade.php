@php
    $v = $m['video']; $a = $m['audio'];
    $rows = ['Container' => $m['format_long_name'] ?? $m['format_name'], 'Durasi' => timecode($m['duration']), 'Codec video' => trim(($v['codec_long'] ?? $v['codec']).($v['profile'] ? " ({$v['profile']})" : '')),
        'Resolusi' => "{$v['width']} × {$v['height']}".($v['rotation'] ? " (rotasi {$v['rotation']}°)" : ''), 'Frame rate nominal' => num($v['r_frame_rate']).' fps', 'Frame rate rata-rata' => num($v['avg_frame_rate']).' fps',
        'Bitrate total' => $m['bit_rate'] ? num($m['bit_rate'] / 1000, 0).' kbps' : null, 'Waktu pembuatan' => $m['creation_time'] ?? $v['creation_time'], 'Encoder' => $m['encoder']];
    if (! ($short ?? false)) {
        $rows += ['Jumlah stream' => $m['stream_count'], 'Waktu mulai' => num($m['start_time']).' detik', 'Bitrate video' => $v['bit_rate'] ? num($v['bit_rate'] / 1000, 0).' kbps' : null, 'Jumlah frame menurut container' => $v['nb_frames'],
            'Rasio tampilan' => $v['display_aspect_ratio'], 'Rasio piksel' => $v['sample_aspect_ratio'], 'Format piksel' => $v['pix_fmt'], 'Ruang warna' => $v['color_space'], 'Rentang warna' => $v['color_range'], 'Color primaries' => $v['color_primaries'],
            'Color transfer' => $v['color_transfer'], 'Field order' => $v['field_order'], 'Level codec' => $v['level'], 'Codec tag' => $v['codec_tag'], 'Time base' => $v['time_base'], 'Waktu mulai video' => $v['start_time'] === null ? null : num($v['start_time']).' detik',
            'Encoder video' => $v['encoder'], 'Handler video' => $v['handler']];
    }
    $rows += $a ? ['Codec audio' => $a['codec_long'] ?? $a['codec'], 'Audio' => num($a['sample_rate'], 0).' Hz, '.($a['channel_layout'] ?? $a['channels'].' kanal').($a['bit_rate'] ? ', '.num($a['bit_rate'] / 1000, 0).' kbps' : '')] : ['Audio' => 'Tidak ada stream audio'];
    if ($a && ! ($short ?? false)) { $rows += ['Durasi audio' => timecode($a['duration']), 'Waktu mulai audio' => $a['start_time'] === null ? null : num($a['start_time']).' detik', 'Encoder audio' => $a['encoder']]; }
@endphp
<dl class="facts">@foreach ($rows as $k => $x)<dt>{{ $k }}</dt><dd>{{ $x ?? 'Tidak tersedia' }}</dd>@endforeach</dl>

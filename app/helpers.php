<?php

use App\Services\Settings;

if (! function_exists('setting')) {
    function setting(string $key): string
    {
        return app(Settings::class)->get($key);
    }
}

if (! function_exists('timecode')) {
    /** Detik -> HH:MM:SS.mmm */
    function timecode(float|int|string|null $seconds): string
    {
        if ($seconds === null || $seconds === '') {
            return '–';
        }
        $ms = (int) round(abs((float) $seconds) * 1000);

        return ((float) $seconds < 0 ? '-' : '').sprintf('%02d:%02d:%02d.%03d', intdiv($ms, 3600000), intdiv($ms, 60000) % 60, intdiv($ms, 1000) % 60, $ms % 1000);
    }
}

if (! function_exists('filesize_label')) {
    function filesize_label(int|float|null $bytes): string
    {
        if ($bytes === null) {
            return '–';
        }
        $unit = 0;
        while ($bytes >= 1024 && $unit < 4) {
            $bytes /= 1024;
            $unit++;
        }

        return number_format($bytes, $unit ? 2 : 0, ',', '.').' '.['B', 'KiB', 'MiB', 'GiB', 'TiB'][$unit];
    }
}

if (! function_exists('num')) {
    /** Angka hasil pengukuran: ringkas tetapi tidak menyembunyikan nilai kecil. */
    function num(mixed $value, int $decimals = 3): string
    {
        if ($value === null || $value === '') {
            return '–';
        }
        if (is_bool($value)) {
            return $value ? 'ya' : 'tidak';
        }
        if (! is_numeric($value)) {
            return is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $value;
        }
        $text = number_format((float) $value, floor((float) $value) == (float) $value ? 0 : $decimals, ',', '.');

        return str_contains($text, ',') ? rtrim(rtrim($text, '0'), ',') : $text;
    }
}

if (! function_exists('asset_v')) {
    /** Alamat aset dengan penanda waktu berkas, agar browser mengambil ulang CSS dan JS begitu berkasnya berubah. */
    function asset_v(string $path): string
    {
        return asset($path).'?v='.(@filemtime(public_path($path)) ?: config('vfa.version'));
    }
}

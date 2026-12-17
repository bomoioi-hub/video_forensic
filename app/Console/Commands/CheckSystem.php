<?php

namespace App\Console\Commands;

use App\Services\EngineClient;
use App\Services\Ledger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CheckSystem extends Command
{
    protected $signature = 'vfa:check {--engine : Wajibkan mesin Python dapat dihubungi}';

    protected $description = 'Memeriksa database, storage, kunci, rantai audit, dan koneksi mesin Python.';

    public function handle(EngineClient $engine, Ledger $ledger): int
    {
        $bad = 0;
        $report = function (string $label, bool $ok, string $detail = '', bool $required = true) use (&$bad) {
            $this->line(sprintf('%s %-28s %s', $ok ? '<info>[OK]</info>   ' : ($required ? '<error>[GAGAL]</error>' : '<comment>[INFO]</comment> '), $label, $detail));
            $bad += ! $ok && $required;
        };
        try {
            $report('Database', true, DB::getDriverName().' '.DB::connection()->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION));
            foreach (['chain_of_custody', 'audit_logs'] as $t) {
                $r = $ledger->verify($t);
                $report("Rantai $t", $r['ok'], $r['ok'] ? "{$r['checked']} catatan" : $r['problem']);
            }
        } catch (Throwable $e) {
            $report('Database', false, mb_substr($e->getMessage(), 0, 160));
        }
        $report('Penyimpanan privat', Storage::put('tmp/.tulis', 'x') && Storage::delete('tmp/.tulis'), Storage::path(''));
        $report('Kunci rantai audit', strlen((string) config('vfa.chain_key')) >= 32);
        $report('Token mesin', strlen((string) config('vfa.engine.token')) >= 32);
        foreach (['gd', 'fileinfo', 'pdo_mysql', 'mbstring', 'openssl', 'curl'] as $ext) {
            $report("Ekstensi PHP $ext", extension_loaded($ext));
        }
        $h = $engine->health();
        $ok = ($h['status'] ?? null) === 'ok';
        $report('Mesin Python', $ok, $ok ? "versi {$h['version']}, FFmpeg {$h['ffmpeg']}" : ($h['message'] ?? 'tidak dapat dihubungi di '.config('vfa.engine.url')), (bool) $this->option('engine'));
        if ($ok) {
            $report('FFmpeg dan FFprobe', $h['ffmpeg'] && $h['ffprobe'], '', true);
        }

        return $bad ? self::FAILURE : self::SUCCESS;
    }
}

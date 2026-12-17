<?php

namespace App\Console\Commands;

use App\Services\Backup;
use App\Services\Ledger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class RestoreCommand extends Command
{
    protected $signature = 'vfa:restore {name? : Nama folder cadangan} {--force : Lewati konfirmasi}';

    protected $description = 'Memulihkan cadangan setelah seluruh hash berkasnya diperiksa.';

    public function handle(Backup $backup, Ledger $ledger): int
    {
        $available = array_column($backup->list(), 'name');
        if (! $available) {
            $this->error('Belum ada cadangan di '.config('vfa.backup.path'));

            return self::FAILURE;
        }
        $name = $this->argument('name') ?: $this->choice('Pilih cadangan', $available, 0);
        if (! in_array($name, $available, true)) {
            $this->error('Cadangan tidak ditemukan.');

            return self::FAILURE;
        }
        try {
            $dir = config('vfa.backup.path').DIRECTORY_SEPARATOR.$name;
            $this->line('Memeriksa keutuhan cadangan...');
            $backup->inspect($dir);
            if (! $this->option('force') && ! $this->confirm('Seluruh isi database saat ini akan DIGANTI. Lanjutkan?')) {
                return self::FAILURE;
            }
            $backup->restore($dir, fn ($m) => $this->line($m));
            Cache::flush();
            $ledger->audit('database.restore', "Database dipulihkan dari cadangan $name");
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        foreach (['chain_of_custody', 'audit_logs'] as $table) {
            $r = $ledger->verify($table);
            $r['ok'] ? $this->info("$table: rantai utuh ({$r['checked']} catatan)") : $this->error("$table: {$r['problem']}");
        }

        return self::SUCCESS;
    }
}

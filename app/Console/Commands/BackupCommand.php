<?php

namespace App\Console\Commands;

use App\Services\Backup;
use App\Services\Ledger;
use Illuminate\Console\Command;
use Throwable;

class BackupCommand extends Command
{
    protected $signature = 'vfa:backup {--with-files : Sertakan barang bukti asli, hasil analisis, dan laporan}';

    protected $description = 'Mencadangkan database dan, bila diminta, berkas laboratorium.';

    public function handle(Backup $backup, Ledger $ledger): int
    {
        try {
            $dir = $backup->create((bool) $this->option('with-files'), fn ($m) => $this->line($m));
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $ledger->audit('database.backup', 'Cadangan dibuat dari baris perintah: '.basename($dir));
        $this->info("Cadangan tersimpan di $dir");
        $this->warn('Simpan juga berkas .env di tempat terpisah. Tanpa VFA_CHAIN_KEY, rantai audit pada cadangan ini tidak dapat diverifikasi.');

        return self::SUCCESS;
    }
}

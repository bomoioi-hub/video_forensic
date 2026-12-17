<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\AppLog;
use App\Services\Backup;
use App\Services\Ledger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class CreateBackup implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 0;

    public function __construct(public bool $withFiles, public int $userId) {}

    public function handle(Backup $backup, Ledger $ledger): void
    {
        $dir = $backup->create($this->withFiles);
        $ledger->audit('database.backup', 'Cadangan dibuat: '.basename($dir), null, ['with_files' => $this->withFiles], User::find($this->userId));
        AppLog::write('info', 'backup', 'Cadangan selesai: '.basename($dir));
    }

    public function failed(?Throwable $e): void
    {
        AppLog::write('error', 'backup', 'Cadangan gagal: '.$e?->getMessage());
    }
}

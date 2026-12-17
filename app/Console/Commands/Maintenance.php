<?php

namespace App\Console\Commands;

use App\Models\AnalysisJob;
use App\Models\UploadSession;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class Maintenance extends Command
{
    protected $signature = 'vfa:maintenance';

    protected $description = 'Menandai analisis yang terputus dan membersihkan berkas sementara.';

    public function handle(): int
    {
        $stale = AnalysisJob::where('status', 'running')->where('heartbeat_at', '<', now()->subMinutes(15))
            ->update(['status' => 'failed', 'stage' => null, 'finished_at' => now(), 'error' => 'Analisis terputus karena queue worker berhenti. Tekan Ulangi untuk menjalankannya lagi.']);

        $limit = now()->subDays(config('vfa.analysis.temp_days'));
        $uploads = UploadSession::where('status', 'open')->where('updated_at', '<', $limit)->get();
        foreach ($uploads as $u) {
            Storage::delete($u->path());
            $u->update(['status' => 'expired', 'hash_state' => null]);
        }
        // Cache frame dapat dibuat ulang kapan saja. Barang bukti, hasil, dan laporan tidak pernah disentuh di sini.
        $files = 0;
        foreach (Storage::directories('evidence/derived') as $dir) {
            foreach (Storage::files("$dir/frames") as $file) {
                if (Storage::lastModified($file) < $limit->timestamp) {
                    Storage::delete($file);
                    $files++;
                }
            }
        }
        DB::table('application_logs')->where('created_at', '<', now()->subDays(180))->delete();
        $this->info("Analisis terputus: $stale. Unggahan kedaluwarsa: {$uploads->count()}. Cache frame dihapus: $files.");

        return self::SUCCESS;
    }
}

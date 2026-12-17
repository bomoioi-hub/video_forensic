<?php

namespace App\Jobs;

use App\Models\Evidence;
use App\Models\VideoMetadata;
use App\Services\AppLog;
use App\Services\EngineClient;
use App\Services\EngineException;
use App\Services\EvidenceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Setelah penerimaan: verifikasi hash dari disk, salinan kerja, validasi isi, poster, dan pratinjau. */
class ProcessEvidenceIntake implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 0;

    public array $backoff = [10, 30, 60, 120];

    public function __construct(public int $evidenceId) {}

    public function handle(EvidenceService $service, EngineClient $engine): void
    {
        $evidence = Evidence::findOrFail($this->evidenceId);
        if (! $service->verify($evidence, $evidence->uploader, 'storage')) {
            $evidence->update(['status' => 'rejected', 'error' => 'Hash berkas di disk berbeda dari byte yang diterima.']);

            return;
        }
        $working = $service->ensureWorkingCopy($evidence, $evidence->uploader);
        try {
            $info = $engine->intake($working, $evidence->derivedDir());
        } catch (EngineException $e) {
            if ($e->getCode() !== 422) {
                throw $e;
            }
            $evidence->update(['status' => 'rejected', 'error' => $e->getMessage()]);

            return;
        }
        $meta = $info['summary'];
        VideoMetadata::updateOrCreate(['evidence_id' => $evidence->id, 'analysis_job_id' => null], ['summary' => $meta]);
        $evidence->update([
            'status' => 'ready', 'error' => null, 'format' => mb_substr((string) ($meta['format_long_name'] ?? $meta['format_name']), 0, 250), 'duration' => $meta['duration'],
            'width' => $meta['video']['width'], 'height' => $meta['video']['height'], 'codec' => $meta['video']['codec'],
            'frame_rate' => $meta['video']['avg_frame_rate'] ?: $meta['video']['r_frame_rate'],
            'poster_path' => $evidence->derivedDir().'/'.$info['poster'], 'preview_path' => $info['preview'] ? $evidence->derivedDir().'/'.$info['preview'] : null,
        ]);
    }

    public function failed(?Throwable $e): void
    {
        Evidence::whereKey($this->evidenceId)->where('status', 'processing')->update(['error' => 'Mesin analisis tidak dapat dihubungi. Jalankan start_python_engine.bat lalu tekan Proses ulang.']);
        AppLog::write('error', 'intake', $e?->getMessage() ?? 'Gagal tanpa pesan', ['evidence_id' => $this->evidenceId]);
    }
}

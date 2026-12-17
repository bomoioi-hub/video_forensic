<?php

namespace App\Jobs;

use App\Models\AiModel;
use App\Models\AnalysisJob;
use App\Services\AppLog;
use App\Services\EngineClient;
use App\Services\EvidenceService;
use App\Services\Ledger;
use App\Services\ResultImporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Throwable;

/**
 * Menjalankan satu analisis di mesin Python dan menunggu hasilnya.
 * Batas waktu dijaga di sini karena timeout bawaan queue Laravel membutuhkan ekstensi pcntl yang tidak ada di Windows.
 */
class RunAnalysis implements ShouldQueue
{
    use Queueable;

    public int $tries = 0;

    public int $maxExceptions = 3;

    public int $timeout = 0;

    public array $backoff = [15, 45];

    public function __construct(public int $jobId)
    {
        $this->onQueue('analysis');
    }

    public function handle(EngineClient $engine, EvidenceService $service, Ledger $ledger, ResultImporter $importer): void
    {
        $job = AnalysisJob::with('evidence.case', 'requester')->findOrFail($this->jobId);
        if (! $job->isActive()) {
            return;
        }
        $evidence = $job->evidence;
        if (! $service->verify($evidence, $job->requester, 'before_analysis')) {
            $this->finish($job, 'failed', 'Integritas barang bukti gagal diverifikasi. Analisis tidak dijalankan.');

            return;
        }
        $input = $service->ensureWorkingCopy($evidence, $job->requester);
        try {
            $accepted = $engine->start(['id' => $job->uuid, 'input' => $input, 'output' => $job->dir(), 'expected_sha256' => $evidence->sha256,
                'parameters' => $job->parameters, 'models' => AiModel::where('is_enabled', true)->where('status', 'READY')->pluck('model_id')->all()]);
        } catch (ConnectionException $e) {
            $job->update(['stage' => 'Mesin analisis tidak dapat dihubungi, mencoba lagi sebentar lagi', 'heartbeat_at' => now()]);
            throw $e;
        }
        if (! $accepted) {
            $job->update(['stage' => 'Menunggu mesin selesai mengerjakan analisis lain', 'heartbeat_at' => now()]);
            $this->release(15);

            return;
        }
        $job->update(['status' => 'running', 'started_at' => $job->started_at ?? now(), 'heartbeat_at' => now(), 'error' => null]);
        $ledger->custody($evidence, 'examined', "Analisis {$job->uuid} dimulai terhadap salinan kerja.", ['parameters' => $job->parameters], $job->requester);

        $deadline = time() + config('vfa.analysis.timeout');
        $lost = 0;
        while (true) {
            sleep(config('vfa.analysis.poll_seconds'));
            if ($job->refresh()->status === 'cancelled') {
                $engine->cancel($job->uuid, $job->dir());

                return;
            }
            try {
                $state = $engine->status($job->uuid, $job->dir());
                $lost = 0;
            } catch (ConnectionException $e) {
                if (++$lost > 15) {
                    throw $e;
                }

                continue;
            }
            if ($state['status'] === 'completed') {
                break;
            }
            if ($state['status'] !== 'running') {
                $this->finish($job, 'failed', $state['error'] ?? 'Analisis berhenti tanpa hasil.');

                return;
            }
            AnalysisJob::whereKey($job->id)->where('status', 'running')->update(['progress' => min(99, $state['progress']), 'stage' => $state['stage'], 'heartbeat_at' => now()]);
            if (time() > $deadline) {
                $engine->cancel($job->uuid, $job->dir());
                $this->finish($job, 'failed', 'Analisis melewati batas waktu '.config('vfa.analysis.timeout').' detik. Naikkan langkah frame atau batas waktunya.');

                return;
            }
        }
        $importer->import($job);
        $ledger->custody($evidence, 'examined', "Analisis {$job->uuid} selesai dengan {$job->finding_count} temuan.", ['classification' => $job->classification], $job->requester);
        $ledger->audit('analysis.completed', "Analisis {$evidence->evidence_number} selesai", $job, [], $job->requester);
    }

    private function finish(AnalysisJob $job, string $status, string $error): void
    {
        $job->update(['status' => $status, 'error' => $error, 'stage' => null, 'finished_at' => now()]);
        AppLog::write('error', 'analysis', $error, ['analysis' => $job->uuid]);
    }

    public function failed(?Throwable $e): void
    {
        $job = AnalysisJob::find($this->jobId);
        if ($job?->isActive()) {
            $this->finish($job, 'failed', $e instanceof ConnectionException
                ? 'Mesin analisis Python tidak dapat dihubungi. Jalankan start_python_engine.bat lalu ulangi analisis.'
                : 'Analisis gagal: '.mb_substr((string) $e?->getMessage(), 0, 500));
        }
    }
}

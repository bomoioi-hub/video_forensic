<?php

namespace App\Jobs;

use App\Models\ReportVersion;
use App\Services\AppLog;
use App\Services\ReportPdf;
use App\Services\ReportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GenerateReportPdf implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 0;

    public function __construct(public int $versionId) {}

    public function handle(ReportPdf $pdf, ReportService $reports): void
    {
        $version = ReportVersion::with('report')->findOrFail($this->versionId);
        if ($version->status === 'ready') {
            return;
        }
        $bytes = $pdf->render($version);
        $path = "reports/{$version->report->uuid}/v{$version->version}.pdf";
        Storage::put($path, $bytes);
        DB::transaction(function () use ($version, $path, $bytes, $reports) {
            $version->update(['status' => 'ready', 'error' => null, 'pdf_path' => $path, 'pdf_size' => strlen($bytes), 'pdf_sha256' => hash('sha256', $bytes), 'generated_at' => now()]);
            if ($version->kind === 'final') {
                $reports->markPublished($version);
            }
        });
        @chmod(Storage::path($path), 0444);
    }

    public function failed(?Throwable $e): void
    {
        ReportVersion::whereKey($this->versionId)->where('status', '!=', 'ready')->update(['status' => 'failed', 'error' => mb_substr((string) $e?->getMessage(), 0, 1000)]);
        AppLog::write('error', 'report', 'PDF gagal dibuat: '.$e?->getMessage(), ['version' => $this->versionId]);
    }
}

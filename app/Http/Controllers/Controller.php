<?php

namespace App\Http\Controllers;

use App\Models\AnalysisJob;
use App\Models\Evidence;
use App\Models\ForensicCase;
use App\Models\ForensicReport;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

abstract class Controller
{
    /** Objek di luar jangkauan pengguna dijawab 404 agar keberadaannya tidak terungkap. */
    protected function ensureVisible(ForensicCase|Evidence|AnalysisJob|ForensicReport $item): void
    {
        $case = match (true) {
            $item instanceof ForensicCase => $item,
            $item instanceof AnalysisJob => $item->evidence->case,
            default => $item->case,
        };
        abort_unless($case->isVisibleTo(request()->user()), 404);
    }

    protected function ensureNotArchived(ForensicCase $case): void
    {
        abort_if($case->isArchived(), 409, 'Kasus sudah diarsipkan. Buka arsipnya terlebih dahulu.');
    }

    /** Kirim berkas privat setelah pemeriksaan izin; mendukung HTTP Range untuk pemutar video. */
    protected function privateFile(?string $path, ?string $downloadName = null, ?string $mime = null): BinaryFileResponse
    {
        abort_unless($path && Storage::exists($path), 404);
        $response = new BinaryFileResponse(Storage::path($path), 200, array_filter(['Content-Type' => $mime]), false);
        $response->headers->set('Cache-Control', 'private, max-age=300');
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $downloadName ?: basename($path));

        return $response->setContentDisposition(request()->boolean('download') ? 'attachment' : 'inline', $name);
    }
}

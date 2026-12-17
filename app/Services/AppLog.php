<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Log operasional yang dapat dibaca Super Admin dari aplikasi; salinannya masuk ke log Laravel. */
class AppLog
{
    public static function write(string $level, string $source, string $message, array $context = []): void
    {
        Log::log($level, "[$source] $message", $context);
        try {
            DB::table('application_logs')->insert(['level' => $level, 'source' => $source, 'message' => mb_substr($message, 0, 5000),
                'context' => $context ? json_encode($context, JSON_PARTIAL_OUTPUT_ON_ERROR) : null, 'created_at' => now()]);
        } catch (Throwable) {
            // Basis data tidak tersedia: log berkas di atas sudah cukup.
        }
    }
}

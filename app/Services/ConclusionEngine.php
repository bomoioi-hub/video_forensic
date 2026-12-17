<?php

namespace App\Services;

use App\Models\AnalysisJob;
use App\Models\ForensicReport;

/**
 * Klasifikasi otomatis dengan aturan terbuka. Aturannya dicetak pada laporan agar dapat dinilai pihak lain.
 * Tidak ada hasil yang menyatakan video "asli" atau "palsu".
 */
class ConclusionEngine
{
    public const RULES = [
        'Inconclusive bila video memuat kurang dari 16 frame atau metode wajib tidak selesai.',
        'Potential Manipulation Indicators Detected bila ada temuan bertingkat tinggi, atau temuan sedang dari minimal dua metode berbeda.',
        'Further Examination Required bila temuan sedang hanya berasal dari satu metode, atau bila frame diperiksa secara sampling sehingga cakupannya tidak penuh.',
        'No Significant Anomaly Detected bila seluruh metode wajib selesai pada semua frame dan hanya ada temuan rendah atau informasi.',
    ];

    /** @return array{code: string, label: string, reasons: list<string>} */
    public function classify(AnalysisJob $job): array
    {
        $indicators = $job->indicators()->with('method')->get();
        $high = $indicators->where('severity', 'high');
        $medium = $indicators->where('severity', 'medium');
        $methods = $high->concat($medium)->pluck('method.name')->unique()->values();
        $unfinished = $job->results()->with('method')->get()->filter(fn ($r) => $r->method->is_required && $r->status !== 'completed')->pluck('method.name');
        $frames = $job->frames_summary ?? [];
        $reasons = [];

        if (($frames['count'] ?? 0) < 16 || $unfinished->isNotEmpty()) {
            $code = 'inconclusive';
            $reasons[] = $unfinished->isNotEmpty() ? 'Metode wajib tidak selesai: '.$unfinished->join(', ').'.' : "Video hanya memuat {$frames['count']} frame.";
        } elseif ($high->isNotEmpty() || $methods->count() >= 2) {
            $code = 'indicators';
            $reasons[] = "{$high->count()} temuan tinggi dan {$medium->count()} temuan sedang dari metode: ".$methods->join(', ').'.';
        } elseif ($medium->isNotEmpty() || ($frames['step'] ?? 1) > 1) {
            $code = 'further';
            if ($medium->isNotEmpty()) {
                $reasons[] = "{$medium->count()} temuan sedang hanya berasal dari satu metode ({$methods->first()}).";
            }
            if (($frames['step'] ?? 1) > 1) {
                $reasons[] = "Hanya setiap frame ke-{$frames['step']} yang diperiksa.";
            }
        } else {
            $code = 'no_anomaly';
            $low = $indicators->where('severity', 'low')->count();
            $reasons[] = "Seluruh metode wajib selesai tanpa temuan sedang atau tinggi ($low temuan rendah).";
        }
        if ($job->deepfakes()->where('status', 'COMPLETED')->doesntExist()) {
            $reasons[] = 'Pemeriksaan deepfake tidak menghasilkan skor, sehingga kemungkinan tersebut tidak dinilai.';
        }

        return ['code' => $code, 'label' => ForensicReport::CLASSIFICATIONS[$code], 'reasons' => $reasons];
    }

    /** Kalimat penjelas tiap klasifikasi untuk BAB IX laporan. */
    public static function meaning(string $code): string
    {
        return match ($code) {
            'no_anomaly' => 'Pemeriksaan tidak menemukan ketidakwajaran yang signifikan pada metode dan parameter yang digunakan. Hasil ini tidak membuktikan bahwa video asli.',
            'indicators' => 'Pemeriksaan menemukan ketidakwajaran teknis yang konsisten dengan kemungkinan penyuntingan. Hasil ini tidak membuktikan adanya manipulasi yang disengaja, pelakunya, atau tujuannya.',
            'inconclusive' => 'Data yang tersedia tidak cukup untuk menarik kesimpulan ke arah mana pun.',
            'further' => 'Terdapat petunjuk atau keterbatasan cakupan yang menuntut pemeriksaan lanjutan sebelum kesimpulan ditarik.',
        };
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\AnalysisJob;
use App\Models\Evidence;
use App\Models\ForensicCase;
use App\Models\ForensicReport;
use App\Models\ManipulationIndicator;
use App\Services\EngineClient;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    public function __invoke(Request $request, EngineClient $engine)
    {
        $user = $request->user();
        $cases = fn () => ForensicCase::visibleTo($user);
        $evidence = fn () => Evidence::visibleTo($user);
        $jobs = fn () => AnalysisJob::visibleTo($user);
        $reports = fn () => ForensicReport::visibleTo($user);
        $findings = fn () => ManipulationIndicator::where('severity', '!=', 'info')->whereIn('analysis_job_id', $jobs()->where('status', 'completed')->select('id'));

        $months = collect(range(11, 0))->map(fn ($i) => now()->startOfMonth()->subMonths($i));
        // Dikelompokkan di PHP agar kueri sama di MySQL, MariaDB, dan SQLite.
        $monthly = function ($query, string $column) use ($months) {
            $counts = $query->where($column, '>=', $months->first())->pluck($column)->countBy(fn ($d) => Carbon::parse($d)->format('Y-m'));

            return $months->map(fn ($m) => $counts[$m->format('Y-m')] ?? 0)->all();
        };
        $classes = $jobs()->where('status', 'completed')->selectRaw('classification, COUNT(*) n')->groupBy('classification')->pluck('n', 'classification');

        return view('dashboard', [
            'tasks' => [
                ['Menunggu review', $reports()->whereIn('status', ['submitted', 'under_review'])->count(), $user->can('reports.review') ? route('review.index') : route('reports.index')],
                ['Analisis berlangsung', $jobs()->whereIn('status', ['queued', 'running'])->count(), route('analyses.index')],
                ['Analisis gagal', $jobs()->where('status', 'failed')->count(), route('analyses.index')],
            ],
            'stats' => [
                ['Total kasus', $cases()->count(), route('cases.index')],
                ['Barang bukti video', $evidence()->count(), route('evidence.index')],
                ['Video diperiksa', $evidence()->whereHas('analyses', fn ($q) => $q->where('status', 'completed'))->count(), route('evidence.index')],
                ['Analisis selesai', $jobs()->where('status', 'completed')->count(), route('analyses.index')],
                ['Temuan anomali', $findings()->count(), route('analyses.index')],
                ['Laporan diterbitkan', $reports()->where('status', 'published')->count(), route('reports.index')],
            ],
            'charts' => [
                'months' => $months->map(fn ($m) => $m->translatedFormat('M Y'))->all(),
                'analyses' => $monthly($jobs()->where('status', 'completed'), 'finished_at'),
                'cases' => $monthly($cases(), 'created_at'),
            ],
            'ranks' => [
                'Format video' => $evidence()->selectRaw('UPPER(extension) k, COUNT(*) n')->groupBy('extension')->orderByDesc('n')->pluck('n', 'k'),
                'Temuan per metode' => $findings()->join('analysis_methods as m', 'm.id', '=', 'manipulation_indicators.analysis_method_id')->selectRaw('m.name k, COUNT(*) n')->groupBy('m.name')->orderByDesc('n')->pluck('n', 'k'),
                'Klasifikasi hasil pemeriksaan' => collect(ForensicReport::CLASSIFICATIONS)->mapWithKeys(fn ($label, $code) => [$label => $classes[$code] ?? 0]),
            ],
            'recent' => $jobs()->with('evidence.case', 'requester')->latest('id')->limit(8)->get(),
            'engine' => Cache::remember('vfa.health', 15, fn () => $engine->health() ?? false),
        ]);
    }
}

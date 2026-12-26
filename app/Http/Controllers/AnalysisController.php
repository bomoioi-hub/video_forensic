<?php

namespace App\Http\Controllers;

use App\Jobs\RunAnalysis;
use App\Models\AnalysisJob;
use App\Models\Evidence;
use App\Models\ManipulationIndicator;
use App\Services\Assistant;
use App\Services\ConclusionEngine;
use App\Services\Ledger;
use App\Services\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AnalysisController extends Controller
{
    public const MODULES = [
        'frames' => ['Analisis frame', 'Galeri, penampil, dan perbandingan frame', 'images'], 'audio' => ['Forensik audio', 'Waveform, spektrogram, dan sinkronisasi', 'soundwave'],
        'deepfake' => ['Deteksi deepfake', 'Hasil model deteksi lokal', 'person-bounding-box'], 'timeline' => ['Timeline forensik', 'Seluruh temuan pada garis waktu', 'bar-chart-steps'],
    ];

    public function __construct(private Ledger $ledger) {}

    public function index(Request $request)
    {
        return view('analyses.index', ['analyses' => AnalysisJob::visibleTo($request->user())->with('evidence.case', 'requester')->latest('id')->get()]);
    }

    public function module(Request $request, string $module)
    {
        $analyses = AnalysisJob::visibleTo($request->user())->where('status', 'completed')->with('evidence.case', 'audio', 'deepfakes')->withCount(['frames', 'scenes',
            'indicators as visual_count' => fn ($q) => $q->where('domain', 'visual')->where('severity', '!=', 'info'),
            'indicators as audio_count' => fn ($q) => $q->where('domain', 'audio')->where('severity', '!=', 'info')])->latest('id')->get();

        return view('analyses.module', ['module' => $module, 'info' => self::MODULES[$module], 'analyses' => $analyses]);
    }

    public function store(Request $request, Evidence $evidence, Settings $settings)
    {
        $this->ensureVisible($evidence);
        $this->ensureNotArchived($evidence->case);
        abort_unless($evidence->status === 'ready', 409, 'Barang bukti belum siap dianalisis.');
        $data = $request->validate([
            'analysis_width' => 'required|integer|between:160,1920', 'frame_step' => 'required|integer|between:1,1000', 'extract_interval' => 'required|numeric|between:0,3600',
            'scene_threshold' => 'required|numeric|between:1,100', 'silence_db' => 'required|numeric|between:-100,-10', 'run_audio' => 'boolean', 'run_deepfake' => 'boolean',
        ]);
        if ($evidence->analyses()->whereIn('status', ['queued', 'running'])->exists()) {
            return back()->withErrors(['analysis' => 'Analisis untuk barang bukti ini masih berjalan.']);
        }
        $parameters = array_merge($settings->analysisDefaults(), $data, ['run_audio' => $request->boolean('run_audio'), 'run_deepfake' => $request->boolean('run_deepfake')]);
        $job = DB::transaction(function () use ($evidence, $request, $parameters) {
            $job = AnalysisJob::create(['uuid' => (string) Str::uuid(), 'evidence_id' => $evidence->id, 'requested_by' => $request->user()->id, 'parameters' => $parameters, 'stage' => 'Menunggu antrean']);
            $this->ledger->audit('analysis.requested', "Analisis {$evidence->evidence_number} dijadwalkan", $job, $parameters);

            return $job;
        });
        RunAnalysis::dispatch($job->id);

        return redirect()->route('analyses.show', $job);
    }

    public function show(Request $request, AnalysisJob $analysis, ConclusionEngine $conclusion)
    {
        $this->ensureVisible($analysis);
        $analysis->load('evidence.case', 'requester');
        if ($analysis->status !== 'completed') {
            return view('analyses.progress', ['job' => $analysis]);
        }
        $this->ledger->access($analysis->evidence, 'Hasil analisis dibuka.');
        $analysis->load('results.method', 'scenes', 'audio', 'deepfakes.model', 'metadata', 'reports');
        $indicators = $analysis->indicators()->with('method')->orderByRaw("CASE severity WHEN 'high' THEN 0 WHEN 'medium' THEN 1 WHEN 'low' THEN 2 ELSE 3 END")->orderBy('start_time')->get();

        // Cuplikan pada garis waktu: frame tersimpan yang paling dekat dengan tengah tiap ruas.
        $saved = $analysis->frames()->whereNotNull('thumb')->orderBy('timestamp')->get(['frame_number', 'timestamp', 'thumb']);
        [$from, $to] = [(float) $analysis->frames_summary['first_pts'], (float) $analysis->frames_summary['last_pts']];
        $strip = $saved->isEmpty() ? collect() : collect(range(0, 13))->map(fn ($i) => $saved->sortBy(fn ($f) => abs($f->timestamp - ($from + ($to - $from) * ($i + 0.5) / 14)))->first());

        return view('analyses.show', ['strip' => $strip, 'job' => $analysis, 'evidence' => $analysis->evidence, 'indicators' => $indicators, 'conclusion' => $conclusion->classify($analysis),
            'topics' => Assistant::TOPICS, 'messages' => $analysis->messages()->with('user')->latest('id')->limit(20)->get()->reverse(),
            'tab' => in_array($request->query('tab'), ['overview', 'frames', 'methods', 'audio', 'deepfake', 'timeline', 'metadata', 'assistant'], true) ? $request->query('tab') : 'overview',
            'timeline' => $analysis->timeline()->orderBy('start_time')->get()->map(fn ($e) => ['id' => $e->id, 'lane' => $e->lane, 'title' => $e->title, 'severity' => $e->severity,
                'start' => $e->start_time, 'end' => $e->end_time, 'frame' => $e->frame_number, 'scene' => $e->scene_number, 'finding' => $e->manipulation_indicator_id])]);
    }

    public function status(AnalysisJob $analysis)
    {
        $this->ensureVisible($analysis);
        $waiting = $analysis->status === 'queued' && $analysis->created_at->lt(now()->subSeconds(30)) && ! $analysis->heartbeat_at;

        return response()->json($analysis->only(['status', 'progress', 'stage', 'error'])
            + ['hint' => $waiting ? 'Pekerjaan belum diambil. Pastikan start_queue.bat sedang berjalan.' : null]);
    }

    /** Deret waktu untuk grafik interaktif, dibaca dari hasil mesin. */
    public function series(AnalysisJob $analysis)
    {
        $this->ensureVisible($analysis);
        $result = json_decode((string) Storage::get($analysis->dir().'/result.json'), true);
        abort_unless($result, 404);

        return response()->json(['series' => $result['series'], 'waveform' => $result['audio']['waveform'] ?? null, 'rms' => $result['audio']['rms'] ?? null]);
    }

    public function file(Request $request, AnalysisJob $analysis, string $path)
    {
        $this->ensureVisible($analysis);
        if ($request->boolean('download')) {
            $this->ledger->custody($analysis->evidence, 'exported', "Berkas turunan $path diunduh.");
        }

        return $this->privateFile($analysis->dir().'/'.$path, $analysis->evidence->evidence_number.'-'.str_replace('/', '-', $path));
    }

    public function cancel(AnalysisJob $analysis)
    {
        $this->ensureVisible($analysis);
        $changed = AnalysisJob::whereKey($analysis->id)->whereIn('status', ['queued', 'running'])->update(['status' => 'cancelled', 'stage' => null, 'finished_at' => now()]);
        if ($changed) {
            $this->ledger->audit('analysis.cancelled', 'Analisis dibatalkan', $analysis);
        }

        return back()->with('ok', $changed ? 'Analisis dibatalkan.' : 'Analisis sudah selesai.');
    }

    public function retry(AnalysisJob $analysis)
    {
        $this->ensureVisible($analysis);
        $this->ensureNotArchived($analysis->evidence->case);
        abort_unless(in_array($analysis->status, ['failed', 'cancelled'], true), 409, 'Hanya analisis yang gagal atau dibatalkan yang dapat diulang.');
        $analysis->update(['status' => 'queued', 'progress' => 0, 'stage' => 'Menunggu antrean', 'error' => null, 'started_at' => null, 'finished_at' => null, 'heartbeat_at' => null]);
        $this->ledger->audit('analysis.retried', 'Analisis diulang', $analysis);
        RunAnalysis::dispatch($analysis->id);

        return redirect()->route('analyses.show', $analysis);
    }

    public function note(Request $request, AnalysisJob $analysis, ManipulationIndicator $indicator)
    {
        $this->ensureVisible($analysis);
        abort_unless($indicator->analysis_job_id === $analysis->id, 404);
        $data = $request->validate(['note' => 'nullable|string|max:3000']);
        $indicator->update(['examiner_note' => $data['note'], 'noted_by' => $request->user()->id]);
        $this->ledger->audit('finding.noted', "Catatan pemeriksa pada temuan \"{$indicator->title}\"", $indicator, Arr::only($data, 'note'));

        return response()->json(['ok' => true]);
    }
}

<?php

namespace App\Services;

use App\Jobs\GenerateReportPdf;
use App\Models\AnalysisJob;
use App\Models\ForensicReport;
use App\Models\ManipulationIndicator;
use App\Models\ReportVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Siklus hidup laporan. Setiap PDF berasal dari snapshot beku, bukan dari data yang masih dapat berubah. */
class ReportService
{
    /** Perpindahan status yang sah. */
    private const FLOW = ['draft' => ['submitted'], 'revision_required' => ['submitted'], 'submitted' => ['under_review'],
        'under_review' => ['approved', 'revision_required'], 'approved' => ['published', 'draft'], 'published' => ['draft']];

    public function __construct(private Ledger $ledger, private ConclusionEngine $conclusion) {}

    public function create(AnalysisJob $job, User $user, array $input): ForensicReport
    {
        if ($job->status !== 'completed') {
            throw ValidationException::withMessages(['analysis' => 'Laporan hanya dapat dibuat dari analisis yang selesai.']);
        }
        $report = DB::transaction(function () use ($job, $user, $input) {
            $year = now()->year;
            $number = sprintf('%s/%d/%02d/%04d', setting('report_prefix') ?: 'VFA-LAB', $year, now()->month, $this->ledger->next("report-$year"));
            $report = ForensicReport::create(['uuid' => (string) Str::uuid(), 'report_number' => $number, 'verification_token' => Str::random(40), 'analysis_job_id' => $job->id,
                'evidence_id' => $job->evidence_id, 'case_id' => $job->evidence->case_id, 'examiner_id' => $user->id]);
            $this->addVersion($report, $user, $input + ['change_note' => 'Versi awal']);
            $this->log($report, $user, 'created', null, 'draft', null);

            return $report;
        });
        $this->render($report->latest());

        return $report;
    }

    /** Versi baru. Laporan yang sudah disetujui atau terbit tetap tersimpan, dan laporan kembali ke status draft. */
    public function revise(ForensicReport $report, User $user, array $input): ReportVersion
    {
        $version = DB::transaction(function () use ($report, $user, $input) {
            $report = ForensicReport::lockForUpdate()->findOrFail($report->id);
            if (in_array($report->status, ['submitted', 'under_review'], true)) {
                throw ValidationException::withMessages(['status' => 'Laporan sedang ditinjau dan tidak dapat diubah.']);
            }
            $from = $report->status;
            $version = $this->addVersion($report, $user, $input);
            if ($from !== 'draft' && $from !== 'revision_required') {
                $report->update(['status' => 'draft', 'approved_at' => null, 'published_at' => null, 'reviewer_id' => null]);
            }
            $this->log($report, $user, 'revised', $from, $report->status, $input['change_note'] ?? null, $version);

            return $version;
        });
        $this->render($version);

        return $version;
    }

    private function addVersion(ForensicReport $report, User $user, array $input): ReportVersion
    {
        $system = $this->conclusion->classify($report->job);
        $chosen = $input['classification'] ?? $system['code'];
        if ($chosen !== $system['code'] && blank($input['justification'] ?? null)) {
            throw ValidationException::withMessages(['justification' => 'Klasifikasi berbeda dari hasil sistem; alasannya wajib ditulis dan akan dicetak pada laporan.']);
        }
        $version = $report->versions()->create(['version' => $report->current_version + 1, 'system_classification' => $system['code'], 'classification' => $chosen,
            'justification' => $chosen === $system['code'] ? null : $input['justification'], 'examiner_notes' => $input['examiner_notes'] ?? null,
            'change_note' => $input['change_note'] ?? null, 'created_by' => $user->id, 'snapshot' => $this->snapshot($report, $system)]);
        $report->update(['current_version' => $version->version]);

        return $version;
    }

    public function transition(ForensicReport $report, User $user, string $to, ?string $comment = null): void
    {
        $final = DB::transaction(function () use ($report, $user, $to, $comment) {
            $report = ForensicReport::lockForUpdate()->findOrFail($report->id);
            $from = $report->status;
            if (! in_array($to, self::FLOW[$from] ?? [], true) || $to === 'draft') {
                throw ValidationException::withMessages(['status' => 'Perubahan status dari '.ForensicReport::STATUSES[$from].' ke '.ForensicReport::STATUSES[$to].' tidak diizinkan.']);
            }
            $version = $report->latest();
            if ($to === 'submitted' && $version->status !== 'ready') {
                throw ValidationException::withMessages(['status' => 'PDF versi ini belum selesai dibuat.']);
            }
            if (in_array($to, ['under_review', 'approved', 'revision_required'], true) && $report->examiner_id === $user->id) {
                throw ValidationException::withMessages(['status' => 'Pemeriksa tidak boleh meninjau laporannya sendiri.']);
            }
            if ($to === 'revision_required' && blank($comment)) {
                throw ValidationException::withMessages(['comment' => 'Jelaskan revisi yang diminta.']);
            }
            if ($to === 'published') { // status berubah setelah PDF final benar-benar jadi
                if ($version->kind === 'final' && $version->status !== 'failed') {
                    throw ValidationException::withMessages(['status' => 'PDF final sedang dibuat.']);
                }
                $source = $report->versions()->where('kind', 'draft')->first();
                $approval = ['reviewer' => $report->reviewer->name, 'reviewer_title' => $report->reviewer->title, 'approved_at' => $report->approved_at->format('Y-m-d H:i:s'),
                    'published_by' => $user->name, 'source_version' => $source->version];
                $final = $report->versions()->create(['version' => $report->current_version + 1, 'kind' => 'final', 'created_by' => $user->id,
                    'snapshot' => ['approval' => $approval] + $source->snapshot, 'change_note' => "PDF final dari versi {$source->version} yang disetujui"]
                    + $source->only(['system_classification', 'classification', 'justification', 'examiner_notes']));
                $report->update(['current_version' => $final->version]);

                return $final;
            }
            $report->update(['status' => $to] + match ($to) {
                'submitted' => ['submitted_at' => now()],
                'under_review' => ['reviewer_id' => $user->id],
                'approved' => ['approved_at' => now(), 'reviewer_id' => $user->id],
                default => [],
            });
            $this->log($report, $user, $to, $from, $to, $comment, $version);

            return null;
        });
        $report->refresh();
        if ($final) {
            $this->render($final);
        }
    }

    public function comment(ForensicReport $report, User $user, string $comment): void
    {
        $this->log($report, $user, 'comment', $report->status, $report->status, $comment, $report->latest());
    }

    /** Dipanggil oleh GenerateReportPdf setelah PDF final tersimpan. */
    public function markPublished(ReportVersion $version): void
    {
        $report = $version->report;
        $user = $version->creator;
        $report->update(['status' => 'published', 'published_at' => now()]);
        $this->log($report, $user, 'published', 'approved', 'published', null, $version);
        $this->ledger->custody($report->evidence, 'report_published', "Laporan {$report->report_number} versi {$version->version} diterbitkan.", ['pdf_sha256' => $version->pdf_sha256], $user);
    }

    private function log(ForensicReport $report, User $user, string $action, ?string $from, string $to, ?string $comment, ?ReportVersion $version = null): void
    {
        $report->reviews()->create(['report_version_id' => $version?->id, 'user_id' => $user->id, 'action' => $action, 'from_status' => $from, 'to_status' => $to, 'comment' => $comment]);
        $this->ledger->audit('report.'.$action, "Laporan {$report->report_number}: $action", $report, array_filter(['from' => $from, 'to' => $to, 'comment' => $comment]), $user);
        if (in_array($action, ['under_review', 'approved', 'revision_required'], true)) {
            $this->ledger->custody($report->evidence, 'reviewed', "Laporan {$report->report_number}: ".ForensicReport::STATUSES[$to].'.', [], $user);
        }
    }

    public function render(ReportVersion $version): void
    {
        GenerateReportPdf::dispatch($version->id);
    }

    /** Bekukan seluruh data yang dicetak pada laporan. */
    private function snapshot(ForensicReport $report, array $system): array
    {
        $job = $report->job->load('results.method', 'scenes', 'audio', 'deepfakes.model', 'metadata', 'requester');
        $evidence = $report->evidence;
        $case = $report->case;
        $frames = $job->frames()->orderByRaw("CASE WHEN is_bookmarked = 1 THEN 0 WHEN reason = 'finding' THEN 1 WHEN reason = 'finding_context' THEN 2 WHEN reason = 'scene' THEN 3 ELSE 4 END")
            ->orderBy('frame_number')->limit(24)->get()->sortBy('frame_number')->values();
        $scale = ['high' => 0, 'medium' => 1, 'low' => 2, 'info' => 3];

        return [
            'generated_at' => now()->format('Y-m-d H:i:s'),
            'identity' => collect(['app_name', 'institution_name', 'institution_address', 'institution_contact', 'lab_name', 'logo_path', 'report_header', 'report_footer', 'report_watermark'])
                ->mapWithKeys(fn ($k) => [$k => setting($k)])->all(),
            'case' => ['number' => $case->case_number, 'name' => $case->name, 'date' => $case->case_date->format('Y-m-d'), 'unit' => $case->unit, 'investigator' => $case->investigator->name],
            'examiner' => ['name' => $report->examiner->name, 'title' => $report->examiner->title, 'unit' => $report->examiner->unit],
            'evidence' => $evidence->only(['evidence_number', 'description', 'received_from', 'received_by', 'original_name', 'size', 'extension', 'format', 'mime_type', 'sha256',
                'source_sha256', 'integrity']) + ['received_at' => $evidence->received_at->format('Y-m-d H:i:s'), 'verified_at' => $evidence->verified_at?->format('Y-m-d H:i:s')],
            'analysis' => ['uuid' => $job->uuid, 'dir' => $job->dir(), 'started_at' => $job->started_at?->format('Y-m-d H:i:s'), 'finished_at' => $job->finished_at?->format('Y-m-d H:i:s'),
                'requester' => $job->requester->name, 'parameters' => $job->parameters, 'environment' => $job->environment, 'warnings' => $job->warnings, 'frames' => $job->frames_summary,
                'charts' => $job->charts, 'input_sha256' => $job->input_sha256],
            'metadata' => $job->metadata->summary, 'metadata_raw' => $job->metadata->raw,
            'methods' => $job->results->map(fn ($r) => $r->only(['status', 'parameters', 'measurements', 'result', 'interpretation', 'limitations', 'finding_count'])
                + ['code' => $r->method->code, 'name' => $r->method->name, 'category' => $r->method->category, 'description' => $r->method->description])->all(),
            'findings' => $job->indicators()->with('method')->get()->sortBy(fn (ManipulationIndicator $i) => [$scale[$i->severity], $i->start_time ?? 0])->values()
                ->map(fn ($i) => $i->only(['domain', 'category', 'severity', 'title', 'observation', 'interpretation', 'start_time', 'end_time', 'start_frame', 'end_frame', 'scene_number',
                    'examiner_note']) + ['method' => $i->method->name, 'code' => $i->method->code])->all(),
            'scenes' => $job->scenes->map->only(['scene_number', 'start_time', 'end_time', 'duration', 'start_frame', 'end_frame'])->all(),
            'frames' => $frames->map->only(['frame_number', 'timestamp', 'file', 'width', 'height', 'pict_type', 'reason', 'is_bookmarked', 'note', 'sha256'])->all(),
            'audio' => ['status' => $job->audio?->status, 'note' => $job->audio?->note, 'measurements' => collect($job->audio?->measurements)->except(['waveform', 'rms'])->all(), 'sync' => $job->audio?->sync],
            'deepfake' => $job->deepfakes->map(fn ($d) => $d->only(['status', 'message', 'mean_score', 'max_score', 'share_above_threshold', 'frames_examined', 'parameters'])
                + ['model' => $d->model?->only(['name', 'version', 'license', 'sha256', 'limitations', 'evaluation', 'task'])])->all(),
            'custody' => $evidence->custody()->with('user')->orderBy('id')->get()->map(fn ($c) => ['id' => $c->id, 'time' => $c->occurred_at->format('Y-m-d H:i:s'), 'user' => $c->user?->name ?? 'Sistem',
                'activity' => $c->activity, 'description' => $c->description, 'hash' => $c->current_hash])->all(),
            'custody_check' => $this->ledger->verify('chain_of_custody'),
            'hashes' => $evidence->hashes()->orderBy('id')->get()->map(fn ($h) => ['time' => $h->computed_at->format('Y-m-d H:i:s'), 'context' => $h->context, 'hash' => $h->hash, 'matches' => $h->matches])->all(),
            'system' => $system, 'rules' => ConclusionEngine::RULES,
        ];
    }
}

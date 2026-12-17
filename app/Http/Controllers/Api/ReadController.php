<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AnalysisJob;
use App\Models\Evidence;
use App\Models\ForensicCase;
use App\Models\ForensicReport;
use Illuminate\Http\Request;

class ReadController extends Controller
{
    public function me(Request $request)
    {
        return ['name' => $request->user()->name, 'email' => $request->user()->email, 'roles' => $request->user()->roles->pluck('name')];
    }

    public function cases(Request $request)
    {
        return ForensicCase::visibleTo($request->user())->latest('id')->paginate(50)->through(fn ($c) => $this->caseRow($c));
    }

    public function case(ForensicCase $case)
    {
        $this->ensureVisible($case);

        return $this->caseRow($case) + ['evidence' => $case->evidences->map(fn ($e) => $this->evidenceRow($e))];
    }

    public function evidence(Evidence $evidence)
    {
        $this->ensureVisible($evidence);

        return $this->evidenceRow($evidence) + ['metadata' => $evidence->metadata?->summary, 'analyses' => $evidence->analyses()->latest('id')->get()->map->only(['uuid', 'status', 'classification', 'finding_count', 'finished_at'])];
    }

    public function analysis(AnalysisJob $analysis)
    {
        $this->ensureVisible($analysis);

        return $analysis->only(['uuid', 'status', 'progress', 'stage', 'error', 'classification', 'finding_count', 'parameters', 'environment', 'warnings', 'started_at', 'finished_at'])
            + ['methods' => $analysis->results()->with('method')->get()->map(fn ($r) => ['code' => $r->method->code] + $r->only(['status', 'result', 'measurements', 'limitations']))];
    }

    public function findings(AnalysisJob $analysis)
    {
        $this->ensureVisible($analysis);

        return $analysis->indicators()->with('method')->orderBy('start_time')->get()->map(fn ($i) => ['method' => $i->method->code]
            + $i->only(['domain', 'category', 'severity', 'title', 'observation', 'interpretation', 'start_time', 'end_time', 'start_frame', 'end_frame', 'metrics', 'examiner_note']));
    }

    public function reports(Request $request)
    {
        return ForensicReport::visibleTo($request->user())->latest('id')->paginate(50)->through(fn ($r) => $r->only(['uuid', 'report_number', 'status', 'current_version', 'published_at']) + ['sha256' => $r->finalVersion()?->pdf_sha256]);
    }

    private function caseRow(ForensicCase $c): array
    {
        return $c->only(['uuid', 'case_number', 'name', 'status', 'unit', 'created_at']) + ['case_date' => $c->case_date->format('Y-m-d')];
    }

    private function evidenceRow(Evidence $e): array
    {
        return $e->only(['uuid', 'evidence_number', 'original_name', 'size', 'mime_type', 'sha256', 'status', 'integrity', 'duration', 'width', 'height', 'codec', 'received_at']);
    }
}

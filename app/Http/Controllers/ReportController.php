<?php

namespace App\Http\Controllers;

use App\Models\AnalysisJob;
use App\Models\ForensicReport;
use App\Services\ConclusionEngine;
use App\Services\Ledger;
use App\Services\ReportPdf;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function __construct(private ReportService $service, private Ledger $ledger) {}

    public function index(Request $request)
    {
        return view('reports.index', ['reports' => ForensicReport::visibleTo($request->user())->with('case', 'evidence', 'examiner', 'reviewer')->latest('id')->get()]);
    }

    public function queue(Request $request)
    {
        return view('reports.queue', ['reports' => ForensicReport::visibleTo($request->user())->with('case', 'evidence', 'examiner', 'reviewer')
            ->whereIn('status', ['submitted', 'under_review', 'approved'])->orderBy('submitted_at')->get()]);
    }

    public function create(AnalysisJob $analysis, ConclusionEngine $conclusion)
    {
        $this->ensureVisible($analysis);
        abort_unless($analysis->status === 'completed', 409, 'Analisis belum selesai.');

        return view('reports.form', ['job' => $analysis, 'report' => null, 'system' => $conclusion->classify($analysis), 'last' => null]);
    }

    public function store(Request $request, AnalysisJob $analysis)
    {
        $this->ensureVisible($analysis);
        $this->ensureNotArchived($analysis->evidence->case);
        $report = $this->service->create($analysis, $request->user(), $this->validated($request));

        return redirect()->route('reports.show', $report)->with('ok', 'Laporan dibuat. PDF sedang disusun.');
    }

    public function show(ForensicReport $report, ConclusionEngine $conclusion)
    {
        $this->ensureVisible($report);
        $report->load('case', 'evidence', 'examiner', 'reviewer', 'versions.creator', 'reviews.user', 'reviews.version', 'job');

        return view('reports.show', ['report' => $report, 'latest' => $report->versions->first(), 'system' => $conclusion->classify($report->job), 'url' => ReportPdf::verificationUrl($report)]);
    }

    public function status(ForensicReport $report)
    {
        $this->ensureVisible($report);

        return response()->json(['version' => $report->latest()->status, 'status' => $report->status]);
    }

    public function revise(Request $request, ForensicReport $report)
    {
        $this->ensureVisible($report);
        $this->ensureNotArchived($report->case);
        abort_unless($report->examiner_id === $request->user()->id || $request->user()->can('cases.view_all'), 403, 'Hanya pemeriksa laporan ini yang dapat membuat revisi.');
        $data = $this->validated($request) + $request->validate(['change_note' => 'required|string|max:1000']);
        $version = $this->service->revise($report, $request->user(), $data);

        return redirect()->route('reports.show', $report)->with('ok', "Versi {$version->version} dibuat.");
    }

    public function retry(ForensicReport $report, int $version)
    {
        $this->ensureVisible($report);
        $row = $report->versions()->where('version', $version)->firstOrFail();
        abort_unless($row->status === 'failed', 409, 'Hanya PDF yang gagal yang dapat dibuat ulang.');
        $row->update(['status' => 'pending', 'error' => null]);
        $this->service->render($row);

        return back()->with('ok', 'PDF sedang dibuat ulang.');
    }

    public function pdf(Request $request, ForensicReport $report, int $version)
    {
        $this->ensureVisible($report);
        $row = $report->versions()->where('version', $version)->where('status', 'ready')->firstOrFail();
        if ($request->boolean('download')) {
            $this->ledger->audit('report.downloaded', "PDF {$report->report_number} versi $version diunduh", $report);
        }

        return $this->privateFile($row->pdf_path, "{$report->report_number}-v$version.pdf", 'application/pdf');
    }

    public function transition(Request $request, ForensicReport $report)
    {
        $this->ensureVisible($report);
        $data = $request->validate(['to' => ['required', Rule::in(array_keys(ForensicReport::STATUSES))], 'comment' => 'nullable|string|max:5000']);
        $permission = match ($data['to']) {
            'submitted' => 'reports.create', 'published' => 'reports.publish', default => 'reports.review'
        };
        abort_unless($request->user()->can($permission), 403);
        $this->service->transition($report, $request->user(), $data['to'], $data['comment'] ?? null);

        return redirect()->route('reports.show', $report)->with('ok', $data['to'] === 'published' ? 'PDF final sedang dibuat. Status berubah menjadi Published setelah selesai.' : 'Status laporan diperbarui.');
    }

    public function comment(Request $request, ForensicReport $report)
    {
        $this->ensureVisible($report);
        $this->service->comment($report, $request->user(), $request->validate(['comment' => 'required|string|max:5000'])['comment']);

        return back()->with('ok', 'Komentar ditambahkan.');
    }

    private function validated(Request $request): array
    {
        return $request->validate(['classification' => ['required', Rule::in(array_keys(ForensicReport::CLASSIFICATIONS))], 'justification' => 'nullable|string|max:5000', 'examiner_notes' => 'nullable|string|max:20000']);
    }
}

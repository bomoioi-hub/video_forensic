<?php

namespace App\Http\Controllers;

use App\Models\ForensicReport;
use App\Services\Ledger;
use Illuminate\Http\Request;

/** Halaman publik tujuan QR Code. Hanya menampilkan data minimal, tanpa nama kasus atau isi temuan. */
class VerificationController extends Controller
{
    public function show(string $token)
    {
        return $this->page($token);
    }

    public function check(Request $request, string $token, Ledger $ledger)
    {
        $request->validate(['pdf' => 'required|file|max:102400']);
        $hash = hash_file('sha256', $request->file('pdf')->getRealPath());
        $report = ForensicReport::where('verification_token', $token)->firstOrFail();
        $match = $report->versions()->where('pdf_sha256', $hash)->first();
        $ledger->audit('report.verified', "Dokumen dicocokkan dengan {$report->report_number}: ".($match ? "cocok dengan versi {$match->version}" : 'tidak cocok'), $report, ['sha256' => $hash]);

        return $this->page($token, ['hash' => $hash, 'match' => $match]);
    }

    private function page(string $token, ?array $result = null)
    {
        $report = ForensicReport::where('verification_token', $token)->with('examiner', 'reviewer', 'evidence', 'case')->first();

        return response()->view('verify', ['report' => $report, 'final' => $report?->finalVersion(), 'result' => $result], $report ? 200 : 404);
    }
}

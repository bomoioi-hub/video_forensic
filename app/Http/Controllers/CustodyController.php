<?php

namespace App\Http\Controllers;

use App\Models\CustodyEntry;
use App\Models\Evidence;
use App\Services\Ledger;
use Illuminate\Http\Request;

class CustodyController extends Controller
{
    private function query(Request $request)
    {
        return CustodyEntry::with('evidence.case', 'user')->whereIn('evidence_id', Evidence::visibleTo($request->user())->select('id'))
            ->when($request->query('evidence'), fn ($q, $uuid) => $q->whereRelation('evidence', 'uuid', $uuid))
            ->when($request->query('activity'), fn ($q, $a) => $q->where('activity', $a))->latest('id');
    }

    public function index(Request $request)
    {
        return view('custody.index', ['entries' => $this->query($request)->paginate(50)->withQueryString(), 'evidences' => Evidence::visibleTo($request->user())->orderBy('evidence_number')->get(['uuid', 'evidence_number', 'original_name'])]);
    }

    public function verify(Ledger $ledger)
    {
        $result = $ledger->verify('chain_of_custody');
        $ledger->audit('custody.verified', $result['ok'] ? "Rantai chain of custody utuh ({$result['checked']} catatan)" : 'Rantai chain of custody BERMASALAH: '.$result['problem']);

        return response()->json($result);
    }

    public function export(Request $request, Ledger $ledger)
    {
        $ledger->audit('custody.exported', 'Chain of custody diekspor ke CSV');
        $query = $this->query($request);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            // Sel yang diawali karakter rumus dinetralkan agar tidak dieksekusi Excel.
            $safe = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : $v;
            $write = fn (array $row) => fputcsv($out, array_map($safe, $row), ',', '"', '');
            $write(['ID', 'Waktu', 'Barang bukti', 'Kasus', 'User ID', 'Nama', 'Aktivitas', 'Keterangan', 'SHA-256 barang bukti', 'Hash sebelumnya', 'Hash catatan', 'IP']);
            foreach ($query->lazy(500) as $e) {
                $write([$e->id, $e->occurred_at, $e->evidence->evidence_number, $e->evidence->case->case_number, $e->user_id, $e->user?->name, CustodyEntry::ACTIVITIES[$e->activity] ?? $e->activity,
                    $e->description, $e->evidence_sha256, $e->previous_hash, $e->current_hash, $e->ip_address]);
            }
        }, 'chain-of-custody-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

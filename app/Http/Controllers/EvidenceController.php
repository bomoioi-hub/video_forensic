<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessEvidenceIntake;
use App\Models\Evidence;
use App\Models\ForensicCase;
use App\Models\User;
use App\Services\EvidenceService;
use App\Services\Ledger;
use App\Services\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EvidenceController extends Controller
{
    public function __construct(private Ledger $ledger) {}

    public function index(Request $request)
    {
        return view('evidence.index', ['evidences' => Evidence::visibleTo($request->user())->with('case', 'custodian')->withCount('analyses')->latest('id')->get()]);
    }

    public function create(Request $request)
    {
        return view('evidence.upload', ['cases' => ForensicCase::visibleTo($request->user())->where('status', '!=', 'archived')->latest('id')->get(), 'selected' => $request->query('case')]);
    }

    public function show(Evidence $evidence)
    {
        $this->ensureVisible($evidence);
        $this->ledger->access($evidence, 'Halaman barang bukti dibuka.');
        $evidence->load('case', 'uploader', 'custodian', 'metadata', 'hashes.user');

        return view('evidence.show', ['evidence' => $evidence, 'analyses' => $evidence->analyses()->with('requester')->latest('id')->get(), 'custody' => $evidence->custody()->with('user')->latest('id')->limit(100)->get(),
            'defaults' => app(Settings::class)->analysisDefaults(),
            'custodians' => User::where('is_active', true)->whereHas('roles', fn ($q) => $q->whereIn('name', ['investigator', 'administrator', 'super_admin']))->orderBy('name')->get()]);
    }

    public function poster(Evidence $evidence)
    {
        $this->ensureVisible($evidence);

        return $this->privateFile($evidence->poster_path);
    }

    /** Pemutar memakai pratinjau turunan atau salinan kerja, tidak pernah berkas asli. */
    public function video(Evidence $evidence)
    {
        $this->ensureVisible($evidence);
        $this->ledger->access($evidence, 'Pratinjau video diputar.');

        return $this->privateFile($evidence->preview_path ?: $evidence->working_path, null, $evidence->preview_path || $evidence->extension !== 'webm' ? 'video/mp4' : 'video/webm');
    }

    public function verify(Request $request, Evidence $evidence, EvidenceService $service)
    {
        $this->ensureVisible($evidence);
        $ok = $service->verify($evidence, $request->user());

        return response()->json(['ok' => $ok, 'expected' => $evidence->sha256, 'computed' => $evidence->hashes()->latest('id')->value('hash'),
            'message' => $ok ? 'SHA-256 berkas asli sama dengan hash penerimaan.' : 'PERINGATAN: berkas asli berubah atau hilang. Peristiwa ini telah dicatat pada chain of custody.']);
    }

    public function transfer(Request $request, Evidence $evidence)
    {
        $this->ensureVisible($evidence);
        $this->ensureNotArchived($evidence->case);
        $data = $request->validate(['custodian_id' => 'required|integer|exists:users,id', 'reason' => 'required|string|max:1000']);
        $user = $request->user();
        abort_unless($evidence->custodian_id === $user->id || $user->can('cases.view_all'), 403, 'Hanya pemegang barang bukti atau administrator yang dapat memindahkannya.');
        $to = User::where('is_active', true)->findOrFail($data['custodian_id']);
        if ($to->id === $evidence->custodian_id) {
            return back()->withErrors(['custodian_id' => 'Barang bukti sudah dipegang orang tersebut.']);
        }
        DB::transaction(function () use ($evidence, $to, $data) {
            $from = $evidence->custodian->name;
            $evidence->update(['custodian_id' => $to->id]);
            $this->ledger->custody($evidence, 'transferred', "Tanggung jawab berpindah dari $from kepada {$to->name}. Alasan: {$data['reason']}", ['to' => $to->id]);
        });

        return ($evidence->case->isVisibleTo($user) ? redirect()->route('evidence.show', $evidence) : redirect()->route('evidence.index'))->with('ok', "Barang bukti dipindahkan kepada {$to->name}.");
    }

    public function reprocess(Evidence $evidence)
    {
        $this->ensureVisible($evidence);
        abort_if($evidence->status === 'ready', 409, 'Barang bukti sudah siap.');
        $evidence->update(['status' => 'processing', 'error' => null]);
        ProcessEvidenceIntake::dispatch($evidence->id);

        return back()->with('ok', 'Pemrosesan ulang dijadwalkan.');
    }
}

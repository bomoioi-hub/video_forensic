<?php

namespace App\Http\Controllers;

use App\Models\ForensicCase;
use App\Models\UploadSession;
use App\Services\EvidenceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Unggah bertahap: buka sesi, kirim potongan berurutan, lalu selesaikan. Dapat dilanjutkan setelah koneksi putus. */
class UploadController extends Controller
{
    public function __construct(private EvidenceService $service) {}

    public function store(Request $request)
    {
        $data = $request->validate([
            'case' => 'required|uuid|exists:cases,uuid', 'name' => 'required|string|max:255', 'size' => 'required|integer|min:1',
            'evidence_number' => 'nullable|string|max:100|unique:evidences,evidence_number', 'received_at' => 'required|date|before_or_equal:now', 'received_by' => 'required|string|max:255',
            'received_from' => 'nullable|string|max:255', 'description' => 'nullable|string|max:5000', 'source_sha256' => ['nullable', 'regex:/^[0-9a-fA-F]{64}$/'],
        ]);
        $case = ForensicCase::where('uuid', $data['case'])->firstOrFail();
        $this->ensureVisible($case);
        $this->ensureNotArchived($case);
        $session = $this->service->open($request->user(), $case, $data['name'], $data['size'], collect($data)->except(['case', 'name', 'size'])->all());

        return response()->json(['id' => $session->uuid, 'received' => 0, 'chunk' => config('vfa.upload.chunk_bytes')], 201);
    }

    public function chunk(Request $request, UploadSession $upload)
    {
        $this->own($request, $upload);
        $offset = filter_var($request->header('Upload-Offset'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        abort_if($offset === false, 400, 'Header Upload-Offset tidak sah.');
        abort_if((int) $request->header('Content-Length') > config('vfa.upload.chunk_bytes'), 413);
        $upload = $this->service->append($upload, $offset, $request->getContent());

        return response()->json(['received' => $upload->received]);
    }

    public function complete(Request $request, UploadSession $upload)
    {
        $this->own($request, $upload);
        $evidence = $this->service->complete($upload, $request->user());

        return response()->json(['evidence' => $evidence->evidence_number, 'sha256' => $evidence->sha256, 'url' => route('evidence.show', $evidence)], 201);
    }

    public function destroy(Request $request, UploadSession $upload)
    {
        $this->own($request, $upload);
        if ($upload->status === 'open') {
            Storage::delete($upload->path());
            $upload->update(['status' => 'cancelled', 'hash_state' => null]);
        }

        return response()->noContent();
    }

    private function own(Request $request, UploadSession $upload): void
    {
        abort_unless($upload->user_id === $request->user()->id, 404);
    }
}

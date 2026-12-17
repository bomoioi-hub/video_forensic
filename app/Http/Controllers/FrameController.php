<?php

namespace App\Http\Controllers;

use App\Models\AnalysisJob;
use App\Services\EngineClient;
use App\Services\Ledger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use SplFileObject;

class FrameController extends Controller
{
    /** Galeri berhalaman: browser tidak pernah menerima seluruh frame sekaligus. */
    public function index(Request $request, AnalysisJob $analysis)
    {
        $this->ensureVisible($analysis);
        $filter = $request->query('filter');
        $page = $analysis->frames()->when(in_array($filter, ['scene', 'finding', 'interval'], true), fn ($q) => $q->where('reason', $filter))
            ->when($filter === 'bookmark', fn ($q) => $q->where('is_bookmarked', true))->orderBy('frame_number')->paginate(48);

        return response()->json(['data' => collect($page->items())->map(fn ($f) => ['frame' => $f->frame_number, 'time' => timecode($f->timestamp), 'seconds' => $f->timestamp,
            'type' => $f->pict_type, 'reason' => $f->reason, 'bookmarked' => $f->is_bookmarked, 'note' => $f->note,
            'thumb' => $f->thumb ? route('analyses.file', [$analysis, $f->thumb]) : route('frames.image', [$analysis, $f->frame_number])]),
            'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'total' => $page->total()]);
    }

    public function show(AnalysisJob $analysis, int $number)
    {
        $this->ensureVisible($analysis);
        $row = $this->row($analysis, $number);
        $saved = $analysis->frames()->where('frame_number', $number)->first();
        $scene = $analysis->scenes()->where('start_frame', '<=', $number)->where('end_frame', '>=', $number)->first();

        return response()->json(['frame' => $number, 'time' => timecode($row['time']), 'seconds' => (float) $row['time'], 'type' => $row['type'], 'key' => $row['key'] === '1',
            'bytes' => (int) $row['bytes'], 'width' => $analysis->evidence->width, 'height' => $analysis->evidence->height, 'scene' => $scene?->scene_number,
            'metrics' => collect(['luma', 'contrast', 'saturation', 'sharpness', 'mad', 'ssim', 'hist_distance', 'flow'])->mapWithKeys(fn ($k) => [$k => $row[$k] === '' ? null : (float) $row[$k]]),
            'phash' => $row['phash'], 'bookmarked' => (bool) $saved?->is_bookmarked, 'note' => $saved?->note, 'image' => route('frames.image', [$analysis, $number]),
            'findings' => $analysis->indicators()->where('start_frame', '<=', $number)->where('end_frame', '>=', $number)->where('severity', '!=', 'info')->get(['id', 'title', 'severity']),
            'last' => $analysis->frames_summary['count'] - 1]);
    }

    public function image(Request $request, AnalysisJob $analysis, int $number, EngineClient $engine, Ledger $ledger)
    {
        $this->ensureVisible($analysis);
        if ($request->boolean('download')) {
            $ledger->custody($analysis->evidence, 'exported', "Frame $number diunduh sebagai PNG lossless.");
        }

        return $this->privateFile($this->png($analysis, $number, $engine), "{$analysis->evidence->evidence_number}-frame-$number.png", 'image/png');
    }

    public function compare(Request $request, AnalysisJob $analysis, EngineClient $engine)
    {
        $this->ensureVisible($analysis);
        $last = $analysis->frames_summary['count'] - 1;
        $data = $request->validate(['a' => "required|integer|between:0,$last", 'b' => "required|integer|between:0,$last"]);
        $map = $this->cache($analysis)."/diff-{$data['a']}-{$data['b']}.jpg";
        $result = $engine->compare($this->png($analysis, $data['a'], $engine), $this->png($analysis, $data['b'], $engine), $map);
        unset($result['map']);

        return response()->json($result + ['difference' => route('frames.difference', [$analysis, $data['a'], $data['b']]),
            'a' => route('frames.image', [$analysis, $data['a']]), 'b' => route('frames.image', [$analysis, $data['b']])]);
    }

    public function difference(AnalysisJob $analysis, int $a, int $b)
    {
        $this->ensureVisible($analysis);

        return $this->privateFile($this->cache($analysis)."/diff-$a-$b.jpg");
    }

    public function bookmark(Request $request, AnalysisJob $analysis, int $number, EngineClient $engine, Ledger $ledger)
    {
        $this->ensureVisible($analysis);
        $data = $request->validate(['marked' => 'required|boolean', 'note' => 'nullable|string|max:2000']);
        $row = $this->row($analysis, $number);
        $frame = $analysis->frames()->where('frame_number', $number)->first();
        if (! $frame) {
            // Frame di luar galeri: simpan PNG-nya secara permanen agar dapat dicetak pada laporan.
            $png = $this->png($analysis, $number, $engine);
            $file = sprintf('frames/%08d.png', $number);
            Storage::copy($png, $analysis->dir().'/'.$file);
            $frame = $analysis->frames()->make(['frame_number' => $number, 'timestamp' => (float) $row['time'], 'file' => $file, 'width' => $analysis->evidence->width,
                'height' => $analysis->evidence->height, 'pict_type' => $row['type'], 'reason' => 'bookmark', 'sha256' => hash_file('sha256', Storage::path($png))]);
        }
        $frame->fill(['is_bookmarked' => $data['marked'], 'note' => $data['note'] ?? null, 'bookmarked_by' => $request->user()->id])->save();
        $ledger->audit('frame.bookmarked', "Frame $number ".($data['marked'] ? 'ditandai' : 'batal ditandai'), $analysis, array_filter(['note' => $data['note'] ?? null]));

        return response()->json(['ok' => true]);
    }

    private function cache(AnalysisJob $analysis): string
    {
        return $analysis->evidence->derivedDir().'/frames';
    }

    private function png(AnalysisJob $analysis, int $number, EngineClient $engine): string
    {
        abort_if($number >= $analysis->frames_summary['count'], 404);
        $path = $this->cache($analysis)."/$number.png";
        if (! Storage::exists($path)) {
            abort_unless($analysis->evidence->working_path, 404);
            $engine->frame($analysis->evidence->working_path, $number, (float) $this->row($analysis, $number)['time'], $path);
        }

        return $path;
    }

    /** Baca satu baris frames.csv tanpa memuat seluruh berkas. */
    private function row(AnalysisJob $analysis, int $number): array
    {
        $path = Storage::path($analysis->dir().'/frames.csv');
        abort_unless(is_file($path) && $number < $analysis->frames_summary['count'], 404);
        $file = new SplFileObject($path);
        $header = str_getcsv(trim((string) $file->fgets()), ',', '"', '');
        $file->seek($number + 1);

        return array_combine($header, str_getcsv(trim((string) $file->current()), ',', '"', ''));
    }
}

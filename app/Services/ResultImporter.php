<?php

namespace App\Services;

use App\Models\AiModel;
use App\Models\AnalysisJob;
use App\Models\AnalysisMethod;
use App\Models\VideoMetadata;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Memindahkan result.json dari mesin ke tabel relasional. Angka disalin apa adanya. */
class ResultImporter
{
    public function __construct(private ConclusionEngine $conclusion) {}

    public function import(AnalysisJob $job): void
    {
        $r = json_decode(Storage::get($job->dir().'/result.json') ?? '', true);
        if (! is_array($r) || ($r['schema'] ?? null) !== 1) {
            throw new EngineException('Berkas hasil dari mesin tidak dapat dibaca.');
        }
        if (! hash_equals($job->evidence->sha256, $r['input']['sha256'])) {
            throw new EngineException('Hasil analisis bukan milik barang bukti ini.');
        }
        DB::transaction(function () use ($job, $r) {
            // Percobaan ulang memulai dari keadaan bersih.
            foreach (['timeline', 'indicators', 'results', 'frames', 'scenes', 'audio', 'deepfakes', 'metadata'] as $relation) {
                $job->{$relation}()->delete();
            }
            $methods = AnalysisMethod::pluck('id', 'code');
            VideoMetadata::create(['evidence_id' => $job->evidence_id, 'analysis_job_id' => $job->id, 'summary' => $r['metadata']['summary'], 'raw' => $r['metadata']['raw']]);
            foreach ($r['methods'] as $m) {
                $measurements = $m['code'] === 'error_level_analysis' ? $r['ela'] : $m['measurements'];
                $job->results()->create(['analysis_method_id' => $methods[$m['code']], 'measurements' => $measurements]
                    + Arr::only($m, ['status', 'parameters', 'result', 'interpretation', 'limitations', 'charts', 'finding_count']));
            }
            foreach (array_chunk($r['frames']['extracted'], 500) as $chunk) {
                $job->frames()->createMany($chunk);
            }
            $job->scenes()->createMany(array_map(fn ($s) => ['scene_number' => $s['number']] + Arr::except($s, 'number'), $r['scenes']));
            $job->audio()->create(['status' => $r['audio'] ? 'completed' : 'skipped', 'note' => $r['audio_note'] ?: null, 'measurements' => $r['audio'], 'sync' => $r['sync']]);
            foreach ($r['deepfake'] as $d) {
                $model = isset($d['model_id']) ? AiModel::where('model_id', $d['model_id'])->where('version', $d['version'])->value('id') : null;
                $job->deepfakes()->create(['ai_model_id' => $model, 'scores' => $d['scores'] ?? null]
                    + Arr::only($d, ['status', 'message', 'mean_score', 'max_score', 'share_above_threshold', 'frames_examined', 'parameters']));
            }
            foreach ($r['scenes'] as $s) {
                $job->timeline()->create(['lane' => 'scene', 'title' => "Adegan {$s['number']}", 'severity' => 'info', 'start_time' => $s['start_time'],
                    'end_time' => $s['end_time'], 'frame_number' => $s['start_frame'], 'scene_number' => $s['number']]);
            }
            $count = 0;
            foreach ($r['findings'] as $f) {
                $row = $job->indicators()->create(['analysis_method_id' => $methods[$f['method']], 'scene_number' => $f['scene']]
                    + Arr::except($f, ['method', 'scene']));
                $count += $f['severity'] !== 'info';
                if ($f['start_time'] !== null) {
                    $job->timeline()->create(['manipulation_indicator_id' => $row->id, 'lane' => $f['domain'], 'title' => $f['title'], 'severity' => $f['severity'],
                        'start_time' => $f['start_time'], 'end_time' => $f['end_time'] ?? $f['start_time'], 'frame_number' => $f['start_frame'], 'scene_number' => $f['scene']]);
                }
            }
            $job->fill(['status' => 'completed', 'progress' => 100, 'stage' => null, 'error' => null, 'finished_at' => now(), 'finding_count' => $count,
                'parameters' => $r['parameters'], 'environment' => $r['environment'], 'warnings' => $r['warnings'], 'charts' => $r['charts'],
                'input_sha256' => $r['input']['sha256'], 'frames_summary' => Arr::except($r['frames'], 'extracted')]);
            $job->classification = $this->conclusion->classify($job)['code'];
            $job->save();
        });
    }
}

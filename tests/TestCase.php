<?php

namespace Tests;

use App\Models\AnalysisJob;
use App\Models\AnalysisMethod;
use App\Models\Evidence;
use App\Models\ForensicCase;
use App\Models\User;
use App\Services\ConclusionEngine;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.disks.local.root' => base_path('storage/framework/testing/private')]);
        Storage::forgetDisk('local');
        File::deleteDirectory(base_path('storage/framework/testing/private'));
        $this->seed(DatabaseSeeder::class);
    }

    protected function user(string $role): User
    {
        return User::factory()->role($role)->create();
    }

    protected function case(User $user, array $attributes = []): ForensicCase
    {
        return ForensicCase::create($attributes + ['uuid' => (string) Str::uuid(), 'case_number' => 'K-'.Str::random(6), 'name' => 'Kasus uji', 'case_date' => '2026-01-02', 'investigator_id' => $user->id, 'created_by' => $user->id]);
    }

    /** Barang bukti siap pakai dengan berkas asli sungguhan di storage uji. */
    protected function evidence(User $user, ?ForensicCase $case = null, string $content = 'isi-video'): Evidence
    {
        $case ??= $this->case($user);
        $uuid = (string) Str::uuid();
        foreach (['originals', 'working'] as $dir) {
            Storage::put("evidence/$dir/$uuid.mp4", $content);
        }

        return Evidence::create(['uuid' => $uuid, 'case_id' => $case->id, 'evidence_number' => 'BB-'.Str::random(6), 'received_at' => now(), 'received_by' => $user->name, 'original_name' => 'rekaman.mp4', 'stored_path' => "evidence/originals/$uuid.mp4",
            'working_path' => "evidence/working/$uuid.mp4", 'size' => strlen($content), 'extension' => 'mp4', 'mime_type' => 'video/mp4', 'sha256' => hash('sha256', $content), 'uploaded_by' => $user->id, 'custodian_id' => $user->id, 'status' => 'ready', 'width' => 640, 'height' => 360, 'duration' => 8]);
    }

    /** Analisis selesai yang ditulis langsung ke tabel; dipakai menguji alur laporan tanpa mesin Python. */
    protected function analysis(Evidence $evidence, array $findings = []): AnalysisJob
    {
        $job = AnalysisJob::create(['uuid' => (string) Str::uuid(), 'evidence_id' => $evidence->id, 'requested_by' => $evidence->uploaded_by, 'status' => 'completed', 'progress' => 100, 'parameters' => ['frame_step' => 1],
            'environment' => ['engine_version' => '1.0.0', 'python' => '3', 'platform' => 'uji', 'tools' => ['ffmpeg' => '6']], 'warnings' => [], 'input_sha256' => $evidence->sha256, 'started_at' => now(), 'finished_at' => now(),
            'frames_summary' => ['count' => 200, 'analyzed' => 200, 'step' => 1, 'measured_fps' => 25, 'first_pts' => 0, 'last_pts' => 7.96],
            'charts' => array_fill_keys(['difference', 'ssim', 'flow', 'luma', 'noise', 'frame_size'], 'charts/x.png')]);
        $video = array_fill_keys(['codec', 'codec_long', 'profile', 'rotation', 'r_frame_rate', 'avg_frame_rate', 'creation_time', 'bit_rate', 'nb_frames', 'display_aspect_ratio', 'sample_aspect_ratio', 'pix_fmt', 'color_space', 'color_range', 'color_primaries',
            'color_transfer', 'field_order', 'level', 'codec_tag', 'time_base', 'start_time', 'encoder', 'handler'], null);
        $job->metadata()->create(['evidence_id' => $evidence->id, 'summary' => ['format_name' => 'mp4', 'format_long_name' => 'MP4', 'duration' => 8, 'bit_rate' => 1000, 'creation_time' => null, 'encoder' => null, 'stream_count' => 1, 'start_time' => 0,
            'video' => ['width' => 640, 'height' => 360] + $video, 'audio' => null], 'raw' => ['format' => ['format_name' => 'mp4'], 'streams' => []]]);
        foreach (AnalysisMethod::all() as $m) {
            $job->results()->create(['analysis_method_id' => $m->id, 'status' => $m->is_required ? 'completed' : 'skipped', 'parameters' => [], 'measurements' => [], 'result' => 'Hasil', 'interpretation' => 'Interpretasi', 'limitations' => $m->limitations, 'charts' => []]);
        }
        foreach ($findings as [$code, $severity, $time, $frame]) {
            $i = $job->indicators()->create(['analysis_method_id' => AnalysisMethod::where('code', $code)->value('id'), 'domain' => 'visual', 'category' => $code, 'severity' => $severity, 'title' => "Temuan $code", 'observation' => 'Fakta', 'interpretation' => 'Arti',
                'start_time' => $time, 'end_time' => $time, 'start_frame' => $frame, 'end_frame' => $frame]);
            $job->timeline()->create(['manipulation_indicator_id' => $i->id, 'lane' => 'visual', 'title' => $i->title, 'severity' => $severity, 'start_time' => $time, 'end_time' => $time, 'frame_number' => $frame]);
        }
        $job->scenes()->create(['scene_number' => 1, 'start_frame' => 0, 'end_frame' => 199, 'start_time' => 0, 'end_time' => 8, 'duration' => 8, 'thumb_frame' => 99]);
        $job->audio()->create(['status' => 'skipped', 'note' => 'Video tidak memuat stream audio.']);
        $job->deepfakes()->create(['status' => 'MODEL NOT CONFIGURED', 'message' => 'Tidak ada model.']);
        $job->update(['classification' => app(ConclusionEngine::class)->classify($job)['code'], 'finding_count' => count($findings)]);

        return $job;
    }
}

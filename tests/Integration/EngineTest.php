<?php

namespace Tests\Integration;

use App\Models\AnalysisJob;
use App\Models\Evidence;
use App\Models\ForensicReport;
use App\Services\EngineClient;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Laravel dan mesin Python yang sesungguhnya: unggah, analisis, frame, dan laporan PDF.
 * Aktif bila VFA_TEST_PYTHON menunjuk Python yang memiliki dependency mesin.
 */
class EngineTest extends TestCase
{
    private static ?Process $engine = null;

    protected function setUp(): void
    {
        parent::setUp();
        $python = getenv('VFA_TEST_PYTHON');
        if (! $python) {
            $this->markTestSkipped('Atur VFA_TEST_PYTHON untuk menjalankan uji integrasi.');
        }
        config(['vfa.analysis.poll_seconds' => 1]);
        if (! self::$engine) {
            self::$engine = new Process([$python, '-m', 'api.server'], base_path('python-engine'), ['VFA_STORAGE_ROOT' => base_path('storage/framework/testing/private'),
                'VFA_ENGINE_PORT' => '8099', 'VFA_ENGINE_TOKEN' => config('vfa.engine.token'), 'VFA_MODELS_DIR' => sys_get_temp_dir().'/vfa-tanpa-model'], null, null);
            self::$engine->start();
            for ($i = 0; $i < 60 && ! app(EngineClient::class)->health(); $i++) {
                usleep(500000);
            }
        }
        $this->assertSame('ok', app(EngineClient::class)->health()['status'] ?? null, self::$engine->getErrorOutput());
    }

    public static function tearDownAfterClass(): void
    {
        self::$engine?->stop();
        self::$engine = null;
        parent::tearDownAfterClass();
    }

    private function sample(string $file): Evidence
    {
        $case = $this->case(auth()->user());
        $body = file_get_contents(base_path("samples/$file"));
        $id = $this->postJson('/uploads', ['case' => $case->uuid, 'name' => $file, 'size' => strlen($body), 'received_at' => now()->format('Y-m-d H:i'), 'received_by' => 'Uji'])->assertCreated()->json('id');
        foreach (str_split($body, config('vfa.upload.chunk_bytes')) as $i => $part) {
            $this->call('PUT', "/uploads/$id", [], [], [], ['HTTP_UPLOAD_OFFSET' => $i * config('vfa.upload.chunk_bytes'), 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => strlen($part)], $part)->assertOk();
        }
        $this->postJson("/uploads/$id/complete")->assertCreated();

        return Evidence::latest('id')->first();
    }

    private function analyze(Evidence $e): AnalysisJob
    {
        $this->post("/evidence/{$e->uuid}/analyses", ['analysis_width' => 480, 'frame_step' => 1, 'extract_interval' => 1, 'scene_threshold' => 27, 'silence_db' => -50, 'run_audio' => 1, 'run_deepfake' => 1])->assertSessionHasNoErrors();
        $job = AnalysisJob::latest('id')->first();
        $this->assertSame('completed', $job->status, (string) $job->error);

        return $job;
    }

    public function test_upload_to_report_with_duplicated_frames(): void
    {
        $this->actingAs($this->user('investigator'));
        $e = $this->sample('02_frame_duplikat.mp4');
        $this->assertSame(['ready', 'verified', 640, 360, 'h264'], [$e->status, $e->integrity, $e->width, $e->height, $e->codec]);
        $this->assertTrue(Storage::exists($e->poster_path));

        $job = $this->analyze($e);
        $this->assertSame('indicators', $job->classification);
        $this->assertSame([120], $job->indicators()->where('category', 'repeated_segment')->pluck('start_frame')->all());
        $this->assertSame('MODEL NOT CONFIGURED', $job->deepfakes()->value('status'));
        $this->assertSame($e->sha256, $job->input_sha256);
        $this->assertSame(15, $job->results()->count());
        foreach (['overview', 'frames', 'audio', 'timeline'] as $tab) {
            $this->get("/analyses/{$job->uuid}?tab=$tab")->assertOk()->assertSee('Segmen video berulang');
        }
        $this->getJson("/analyses/{$job->uuid}/series")->assertOk()->assertJsonStructure(['series' => ['time', 'mad'], 'waveform' => ['t']]);

        $this->getJson("/analyses/{$job->uuid}/frames/63")->assertOk()->assertJson(['frame' => 63, 'time' => '00:00:02.520', 'scene' => 1]);
        $this->getJson("/analyses/{$job->uuid}/frames/9999")->assertNotFound();
        $this->get("/analyses/{$job->uuid}/frames/63.png")->assertOk()->assertHeader('Content-Type', 'image/png');
        $c = $this->postJson("/analyses/{$job->uuid}/frames/compare", ['a' => 30, 'b' => 130])->assertOk();
        $this->assertGreaterThan(0.95, $c->json('ssim'));
        $this->assertLessThan(0.9, $this->postJson("/analyses/{$job->uuid}/frames/compare", ['a' => 30, 'b' => 100])->json('ssim'));
        $this->postJson("/analyses/{$job->uuid}/frames/63/bookmark", ['marked' => true, 'note' => 'Frame beku'])->assertOk();

        $this->post("/analyses/{$job->uuid}/report", ['classification' => 'indicators', 'examiner_notes' => "Baris satu\nBaris <b>dua</b>"])->assertSessionHasNoErrors();
        $v = ForensicReport::sole()->latest();
        $this->assertSame('ready', $v->status, (string) $v->error);
        $this->assertGreaterThan(200000, $v->pdf_size);
    }

    public function test_unreadable_video_is_rejected_with_reason(): void
    {
        $this->actingAs($user = $this->user('investigator'));
        $body = "\x00\x00\x00\x20ftypisom\x00\x00\x02\x00isomiso2avc1mp41".random_bytes(5000);
        $id = $this->postJson('/uploads', ['case' => $this->case($user)->uuid, 'name' => 'rusak.mp4', 'size' => strlen($body), 'received_at' => now()->format('Y-m-d H:i'), 'received_by' => 'Uji'])->json('id');
        $this->call('PUT', "/uploads/$id", [], [], [], ['HTTP_UPLOAD_OFFSET' => 0, 'CONTENT_LENGTH' => strlen($body)], $body);
        $this->postJson("/uploads/$id/complete")->assertCreated();
        $e = Evidence::sole();
        $this->assertSame('rejected', $e->status);
        $this->assertNotEmpty($e->error);
        $this->assertTrue(Storage::exists($e->stored_path), 'berkas asli tetap disimpan');
    }

    public function test_analysis_refuses_tampered_evidence(): void
    {
        $this->actingAs($this->user('investigator'));
        $e = $this->sample('01_normal.mp4');
        chmod(Storage::path($e->stored_path), 0644);
        file_put_contents(Storage::path($e->stored_path), 'x', FILE_APPEND);
        $this->post("/evidence/{$e->uuid}/analyses", ['analysis_width' => 480, 'frame_step' => 1, 'extract_interval' => 1, 'scene_threshold' => 27, 'silence_db' => -50]);
        $job = AnalysisJob::sole();
        $this->assertSame('failed', $job->status);
        $this->assertStringContainsString('Integritas', $job->error);
    }
}

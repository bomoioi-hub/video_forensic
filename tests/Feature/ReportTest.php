<?php

namespace Tests\Feature;

use App\Models\ForensicReport;
use App\Services\Assistant;
use App\Services\ConclusionEngine;
use App\Services\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

class ReportTest extends TestCase
{
    private function report(array $findings = [['frame_deletion', 'medium', 4.0, 100]], array $input = []): array
    {
        $examiner = $this->user('investigator');
        $job = $this->analysis($this->evidence($examiner), $findings);
        $this->actingAs($examiner)->post("/analyses/{$job->uuid}/report", $input + ['classification' => $job->classification])->assertSessionHasNoErrors();

        return [ForensicReport::sole(), $examiner, $job];
    }

    private function move(ForensicReport $r, string $to, ?string $comment = null)
    {
        return $this->post("/reports/{$r->uuid}/transition", ['to' => $to, 'comment' => $comment]);
    }

    public function test_classification_rules(): void
    {
        $e = $this->evidence($this->user('investigator'));
        $code = fn (array $f) => $this->analysis($e, $f)->classification;
        $this->assertSame('no_anomaly', $code([]));
        $this->assertSame('no_anomaly', $code([['optical_flow', 'low', 1, 1]]));
        $this->assertSame('further', $code([['frame_deletion', 'medium', 1, 1]]));
        $this->assertSame('indicators', $code([['frame_deletion', 'medium', 1, 1], ['noise_analysis', 'medium', 1, 1]]));
        $this->assertSame('indicators', $code([['frame_duplication', 'high', 1, 1]]));
        $job = $this->analysis($e);
        $job->update(['frames_summary' => ['step' => 3] + $job->frames_summary]);
        $this->assertSame('further', app(ConclusionEngine::class)->classify($job)['code']);
        $job->results()->whereRelation('method', 'code', 'noise_analysis')->update(['status' => 'skipped']);
        $this->assertSame('inconclusive', app(ConclusionEngine::class)->classify($job)['code']);
    }

    public function test_full_review_and_publication_cycle(): void
    {
        [$r, $examiner] = $this->report();
        $v1 = $r->latest();
        $this->assertSame('ready', $v1->status, (string) $v1->error);
        $this->assertStringStartsWith('%PDF-', Storage::get($v1->pdf_path));
        $this->assertSame(hash_file('sha256', Storage::path($v1->pdf_path)), $v1->pdf_sha256);
        $this->get("/reports/{$r->uuid}/v1.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->move($r, 'approved')->assertForbidden(); // investigator tidak punya izin review
        $this->move($r, 'submitted')->assertSessionHasNoErrors();
        $this->post("/reports/{$r->uuid}/versions", ['classification' => 'further', 'change_note' => 'x'])->assertSessionHasErrors('status');

        $this->actingAs($reviewer = $this->user('reviewer'));
        $this->move($r, 'under_review')->assertSessionHasNoErrors();
        $this->move($r, 'revision_required')->assertSessionHasErrors('comment');
        $this->move($r, 'revision_required', 'Perjelas temuan')->assertSessionHasNoErrors();

        $this->actingAs($examiner)->post("/reports/{$r->uuid}/versions", ['classification' => 'further', 'examiner_notes' => 'Diperjelas', 'change_note' => 'Sesuai permintaan'])->assertSessionHasNoErrors();
        $this->move($r, 'submitted');
        $this->actingAs($reviewer);
        $this->move($r, 'under_review');
        $this->move($r, 'approved')->assertSessionHasNoErrors();
        $this->move($r, 'published')->assertSessionHasNoErrors();
        $r->refresh();
        $final = $r->finalVersion();
        $this->assertSame(['published', 3, 'final'], [$r->status, $final->version, $final->kind]);
        $this->assertSame($reviewer->name, $final->snapshot['approval']['reviewer']);
        $this->assertSame(3, $r->versions()->count());
        $this->assertTrue($r->evidence->custody()->where('activity', 'report_published')->exists());
        $this->assertTrue($r->reviews()->where('comment', 'Perjelas temuan')->exists());

        // Halaman verifikasi publik
        auth()->logout();
        $url = "/verify/{$r->verification_token}";
        $this->get($url)->assertOk()->assertSee($final->pdf_sha256)->assertDontSee($r->case->name);
        $pdf = Storage::get($final->pdf_path);
        $this->post($url, ['pdf' => UploadedFile::fake()->createWithContent('l.pdf', $pdf)])->assertSee('Dokumen cocok');
        $this->post($url, ['pdf' => UploadedFile::fake()->createWithContent('l.pdf', $pdf.' ')])->assertSee('TIDAK cocok');
        $this->post($url, ['pdf' => UploadedFile::fake()->createWithContent('l.pdf', Storage::get($v1->pdf_path))])->assertSee('bukan versi yang berlaku');
        $this->get('/verify/'.str_repeat('a', 40))->assertNotFound();
    }

    public function test_examiner_cannot_review_own_report_even_as_super_admin(): void
    {
        $super = $this->user('super_admin');
        $job = $this->analysis($this->evidence($super));
        $this->actingAs($super)->post("/analyses/{$job->uuid}/report", ['classification' => $job->classification]);
        $r = ForensicReport::sole();
        $this->move($r, 'submitted')->assertSessionHasNoErrors();
        $this->move($r, 'under_review')->assertSessionHasErrors('status');
    }

    public function test_status_cannot_be_skipped(): void
    {
        [$r] = $this->report();
        $this->actingAs($this->user('super_admin'));
        $this->move($r, 'approved')->assertSessionHasErrors('status');
        $this->move($r, 'published')->assertSessionHasErrors('status');
        $this->assertSame('draft', $r->refresh()->status);
    }

    public function test_finished_version_is_immutable_and_approved_report_needs_new_version(): void
    {
        [$r, $examiner] = $this->report();
        $this->move($r, 'submitted');
        $this->actingAs($this->user('reviewer'));
        $this->move($r, 'under_review');
        $this->move($r, 'approved');
        $hash = $r->latest()->pdf_sha256;
        $this->actingAs($examiner)->post("/reports/{$r->uuid}/versions", ['classification' => 'further', 'change_note' => 'Tambahan'])->assertSessionHasNoErrors();
        $this->assertSame(['draft', 2], [$r->refresh()->status, $r->current_version]);
        $this->assertSame($hash, $r->versions()->where('version', 1)->value('pdf_sha256'));
        $this->expectException(LogicException::class);
        $r->versions()->where('version', 1)->first()->update(['classification' => 'no_anomaly']);
    }

    public function test_overriding_system_classification_requires_reason(): void
    {
        $examiner = $this->user('investigator');
        $job = $this->analysis($this->evidence($examiner), [['frame_duplication', 'high', 1, 25]]);
        $this->actingAs($examiner)->post("/analyses/{$job->uuid}/report", ['classification' => 'no_anomaly'])->assertSessionHasErrors('justification');
        $this->assertSame(0, ForensicReport::count());
        $this->post("/analyses/{$job->uuid}/report", ['classification' => 'further', 'justification' => 'Perlu pembanding'])->assertSessionHasNoErrors();
        $this->assertSame('indicators', ForensicReport::sole()->latest()->system_classification);
    }

    public function test_assistant_rules_use_stored_data_only(): void
    {
        $user = $this->user('investigator');
        $job = $this->analysis($this->evidence($user), [['frame_deletion', 'medium', 4.0, 100]]);
        $this->actingAs($user);
        foreach (array_keys(Assistant::TOPICS) as $topic) {
            $a = $this->postJson("/analyses/{$job->uuid}/assistant", ['topic' => $topic])->assertOk();
            $this->assertSame([], app(Assistant::class)->audit($a->json('answer'), $job), $topic);
        }
        $this->postJson("/analyses/{$job->uuid}/assistant", ['topic' => 'manipulation'])->assertJsonPath('mode', 'rules')->assertSee('00:00:04.000');
    }

    public function test_assistant_flags_fabricated_llm_output_and_falls_back(): void
    {
        $user = $this->user('investigator');
        $job = $this->analysis($this->evidence($user), [['frame_deletion', 'medium', 4.0, 100]]);
        app(Settings::class)->put(['assistant_mode' => 'local', 'local_ai_model' => 'uji']);
        Http::fakeSequence()->push(['message' => ['content' => 'Pada 00:00:04.000 frame 100 ada lompatan. Pada 00:01:23 frame 777 video terbukti palsu.']])->pushStatus(500);
        $w = implode(' ', $this->actingAs($user)->postJson("/analyses/{$job->uuid}/assistant", ['topic' => 'summary'])->assertOk()->json('warnings'));
        $this->assertStringContainsString('00:01:23', $w);
        $this->assertStringContainsString('777', $w);
        $this->assertStringContainsString('kepastian', $w);
        $this->assertStringNotContainsString('00:00:04', $w);
        $this->postJson("/analyses/{$job->uuid}/assistant", ['topic' => 'summary'])->assertOk()->assertJsonPath('mode', 'rules');
    }
}

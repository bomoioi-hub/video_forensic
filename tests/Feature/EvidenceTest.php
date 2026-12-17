<?php

namespace Tests\Feature;

use App\Jobs\ProcessEvidenceIntake;
use App\Models\CustodyEntry;
use App\Models\Evidence;
use App\Services\Ledger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EvidenceTest extends TestCase
{
    /** Kotak ftyp MP4 yang dikenali libmagic, diikuti isi acak. */
    private function mp4(int $size = 12000): string
    {
        return "\x00\x00\x00\x20ftypisom\x00\x00\x02\x00isomiso2avc1mp41".random_bytes($size);
    }

    private function upload(string $body, array $extra = [], string $name = 'bukti.mp4')
    {
        $case = $this->case(auth()->user());
        $open = $this->postJson('/uploads', $extra + ['case' => $case->uuid, 'name' => $name, 'size' => strlen($body), 'received_at' => now()->subHour()->format('Y-m-d H:i'), 'received_by' => 'Petugas']);
        if ($open->status() !== 201) {
            return $open;
        }
        $id = $open->json('id');
        foreach (str_split($body, 5000) as $i => $part) {
            $this->chunk($id, $i * 5000, $part)->assertOk();
        }

        return $this->postJson("/uploads/$id/complete");
    }

    private function chunk(string $id, int $offset, string $part)
    {
        return $this->call('PUT', "/uploads/$id", [], [], [], ['HTTP_UPLOAD_OFFSET' => $offset, 'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/octet-stream', 'CONTENT_LENGTH' => strlen($part)], $part);
    }

    public function test_chunked_upload_stores_private_read_only_original_with_correct_hash(): void
    {
        Queue::fake();
        $this->actingAs($this->user('investigator'));
        $body = $this->mp4();
        $this->upload($body, ['source_sha256' => strtoupper(hash('sha256', $body))])->assertCreated()->assertJsonPath('sha256', hash('sha256', $body));
        $e = Evidence::sole();
        $this->assertSame($body, Storage::get($e->stored_path));
        $this->assertSame(0, fileperms(Storage::path($e->stored_path)) & 0222, 'berkas asli harus read-only');
        $this->assertStringNotContainsString('bukti', $e->stored_path);
        $this->assertStringNotContainsString(realpath(public_path()), realpath(Storage::path($e->stored_path)));
        $this->assertSame(['received', 'uploaded', 'hash_verified'], $e->custody()->orderBy('id')->pluck('activity')->all());
        Queue::assertPushed(ProcessEvidenceIntake::class);
    }

    public function test_wrong_source_hash_is_flagged(): void
    {
        Queue::fake();
        $this->actingAs($this->user('investigator'));
        $this->upload($this->mp4(), ['source_sha256' => str_repeat('a', 64)])->assertCreated();
        $this->assertTrue(CustodyEntry::where('activity', 'hash_mismatch')->exists());
        $this->get('/evidence/'.Evidence::sole()->uuid)->assertSee('Hash dari pihak penyerah berbeda');
    }

    public function test_out_of_order_chunk_is_ignored_and_upload_can_resume(): void
    {
        Queue::fake();
        $this->actingAs($user = $this->user('investigator'));
        $body = $this->mp4(9000);
        $id = $this->postJson('/uploads', ['case' => $this->case($user)->uuid, 'name' => 'a.mp4', 'size' => strlen($body), 'received_at' => now()->format('Y-m-d H:i'), 'received_by' => 'P'])->json('id');
        $this->chunk($id, 0, substr($body, 0, 4000))->assertJson(['received' => 4000]);
        $this->chunk($id, 0, substr($body, 0, 4000))->assertJson(['received' => 4000]);
        $this->postJson("/uploads/$id/complete")->assertUnprocessable();
        $this->chunk($id, 4000, substr($body, 4000))->assertJson(['received' => strlen($body)]);
        $this->postJson("/uploads/$id/complete")->assertCreated()->assertJsonPath('sha256', hash('sha256', $body));
    }

    public function test_bad_files_are_rejected(): void
    {
        $this->actingAs($this->user('investigator'));
        $this->upload('<?php system($_GET[1]);', [], 'shell.php')->assertUnprocessable();
        $this->upload('<?php system($_GET[1]); '.str_repeat('x', 100), [], 'shell.mp4')->assertUnprocessable();
        $this->upload("#EXTM3U\n#EXTINF:10,\nfile:///etc/passwd\n", [], 'playlist.mp4')->assertUnprocessable();
        $this->assertSame(0, Evidence::count());
        $this->assertSame([], Storage::files('tmp/uploads'));
    }

    public function test_upload_session_belongs_to_its_owner(): void
    {
        $this->actingAs($user = $this->user('investigator'));
        $id = $this->postJson('/uploads', ['case' => $this->case($user)->uuid, 'name' => '../../x.mp4', 'size' => 10, 'received_at' => now()->format('Y-m-d H:i'), 'received_by' => 'P'])->json('id');
        $this->assertSame('x.mp4', DB::table('upload_sessions')->value('original_name'));
        $this->actingAs($this->user('investigator'));
        $this->chunk($id, 0, 'abc')->assertNotFound();
    }

    public function test_intake_job_creates_verified_working_copy(): void
    {
        $meta = ['format_name' => 'mp4', 'format_long_name' => 'MP4', 'duration' => 2.0, 'video' => ['width' => 64, 'height' => 36, 'codec' => 'h264', 'avg_frame_rate' => 25, 'r_frame_rate' => 25]];
        Http::fake(['*/intake' => Http::response(['summary' => $meta, 'poster' => 'poster.jpg', 'preview' => null])]);
        $this->actingAs($this->user('investigator'));
        $this->upload($this->mp4())->assertCreated(); // antrean sync: pekerjaan langsung dijalankan
        $e = Evidence::sole();
        $this->assertSame(['ready', 'verified'], [$e->status, $e->integrity]);
        $this->assertSame($e->sha256, hash_file('sha256', Storage::path($e->working_path)));
        $this->assertNotSame($e->stored_path, $e->working_path);
        Http::assertSent(fn ($r) => $r->hasHeader('X-VFA-Token', config('vfa.engine.token')) && $r['input'] === $e->working_path);
    }

    public function test_tampered_original_triggers_red_warning_and_is_recorded(): void
    {
        $this->actingAs($user = $this->user('investigator'));
        $e = $this->evidence($user);
        $this->postJson("/evidence/{$e->uuid}/verify")->assertOk()->assertJson(['ok' => true]);
        Storage::put($e->stored_path, 'isi-video-diubah');
        $this->postJson("/evidence/{$e->uuid}/verify")->assertOk()->assertJson(['ok' => false]);
        $this->assertSame('compromised', $e->refresh()->integrity);
        $this->assertTrue($e->custody()->where('activity', 'hash_mismatch')->exists());
        $this->get("/evidence/{$e->uuid}")->assertSee('INTEGRITAS GAGAL');
    }

    public function test_video_is_streamed_from_working_copy_with_range_support(): void
    {
        $this->actingAs($user = $this->user('investigator'));
        $e = $this->evidence($user, null, '0123456789');
        $r = $this->get("/evidence/{$e->uuid}/video", ['Range' => 'bytes=2-5']);
        $r->assertStatus(206)->assertHeader('Content-Range', 'bytes 2-5/10');
        $this->assertSame(1, $e->custody()->where('activity', 'accessed')->count());
    }

    public function test_transfer_of_custody(): void
    {
        $a = $this->user('investigator');
        $b = $this->user('investigator');
        $e = $this->evidence($a);
        $this->actingAs($b)->get("/evidence/{$e->uuid}")->assertNotFound();
        $this->actingAs($a)->post("/evidence/{$e->uuid}/transfer", ['custodian_id' => $b->id, 'reason' => 'Pergantian tugas'])->assertSessionHasNoErrors();
        $this->assertTrue($e->custody()->where('activity', 'transferred')->where('description', 'like', '%Pergantian tugas%')->exists());
        $this->actingAs($b)->get("/evidence/{$e->uuid}")->assertOk();
    }

    public function test_ledger_rejects_update_and_delete_at_database_level(): void
    {
        $this->actingAs($user = $this->user('investigator'));
        $e = $this->evidence($user);
        app(Ledger::class)->custody($e, 'received', 'satu');
        foreach ([fn () => DB::table('chain_of_custody')->update(['description' => 'ubah']), fn () => DB::table('chain_of_custody')->delete()] as $attack) {
            try {
                $attack();
                $this->fail('Trigger tidak bekerja');
            } catch (QueryException $x) {
                $this->assertStringContainsString('append-only', $x->getMessage());
            }
        }
    }

    public function test_ledger_detects_tampering_that_bypasses_triggers(): void
    {
        $this->actingAs($user = $this->user('investigator'));
        $e = $this->evidence($user);
        $ledger = app(Ledger::class);
        foreach (['satu', 'dua', 'tiga'] as $d) {
            $ledger->custody($e, 'accessed', $d);
        }
        $this->assertTrue($ledger->verify('chain_of_custody')['ok']);
        DB::unprepared('DROP TRIGGER chain_of_custody_no_update');
        DB::unprepared('DROP TRIGGER chain_of_custody_no_delete');
        $middle = CustodyEntry::where('description', 'dua')->first();
        DB::table('chain_of_custody')->where('id', $middle->id)->update(['description' => 'DUA']);
        $this->assertSame([false, $middle->id], [$ledger->verify('chain_of_custody')['ok'], $ledger->verify('chain_of_custody')['broken_id']]);
        DB::table('chain_of_custody')->where('id', $middle->id)->update(['description' => 'dua']);
        $this->assertTrue($ledger->verify('chain_of_custody')['ok']);
        DB::table('chain_of_custody')->where('description', 'tiga')->delete();
        $this->assertStringContainsString('Catatan terakhir hilang', $ledger->verify('chain_of_custody')['problem']);
    }

    public function test_archived_case_refuses_new_evidence(): void
    {
        $admin = $this->user('administrator');
        $case = $this->case($admin);
        $this->actingAs($admin)->post("/cases/{$case->uuid}/archive")->assertSessionHasNoErrors();
        $this->postJson('/uploads', ['case' => $case->uuid, 'name' => 'a.mp4', 'size' => 10, 'received_at' => now()->format('Y-m-d H:i'), 'received_by' => 'P'])->assertStatus(409);
        $this->get("/cases/{$case->uuid}/edit")->assertStatus(409);
    }
}

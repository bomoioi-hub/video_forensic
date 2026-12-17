<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response(['status' => 'ok', 'version' => '1', 'python' => '3', 'ffmpeg' => '6', 'ffprobe' => '6', 'jobs_running' => 0, 'max_jobs' => 1, 'cpu_percent' => 1, 'memory_percent' => 1, 'memory_total' => 1, 'disk_free' => 1, 'disk_total' => 1])]);
    }

    public function test_guest_is_redirected_and_login_works(): void
    {
        $this->get('/')->assertRedirect('/login');
        $user = $this->user('investigator');
        $this->post('/login', ['email' => $user->email, 'password' => 'salah'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $user->email, 'password' => 'Rahasia-Uji-123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['auth.failed', 'auth.login'], AuditLog::orderBy('id')->pluck('activity')->all());
    }

    public function test_login_is_rate_limited(): void
    {
        $user = $this->user('investigator');
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'x']);
        }
        $this->post('/login', ['email' => $user->email, 'password' => 'Rahasia-Uji-123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_inactive_account_is_locked_out(): void
    {
        $user = $this->user('investigator');
        $this->actingAs($user)->get('/')->assertOk();
        $user->update(['is_active' => false]);
        $this->get('/')->assertRedirect('/login');
    }

    public function test_temporary_password_must_be_changed(): void
    {
        $user = $this->user('investigator');
        $user->update(['must_change_password' => true]);
        $this->actingAs($user)->get('/cases')->assertRedirect('/password');
        $this->put('/password', ['current_password' => 'Rahasia-Uji-123', 'password' => 'pendek', 'password_confirmation' => 'pendek'])->assertSessionHasErrors('password');
        $this->put('/password', ['current_password' => 'Rahasia-Uji-123', 'password' => 'SandiBaru-2026', 'password_confirmation' => 'SandiBaru-2026'])->assertRedirect('/');
        $this->get('/cases')->assertOk();
    }

    public static function matrix(): array
    {
        return [
            'super admin' => ['super_admin', ['/', '/cases', '/cases/create', '/evidence', '/analyses', '/module/frames', '/module/audio', '/module/deepfake', '/module/timeline', '/reports', '/review', '/custody', '/users', '/settings', '/settings/database', '/settings/audit', '/settings/logs'], []],
            'administrator' => ['administrator', ['/cases', '/cases/create', '/evidence/upload', '/analyses', '/reports', '/custody', '/users'], ['/settings', '/settings/database', '/settings/audit', '/review']],
            'investigator' => ['investigator', ['/cases/create', '/evidence/upload', '/analyses', '/reports', '/custody'], ['/users', '/settings', '/review', '/settings/audit']],
            'reviewer' => ['reviewer', ['/cases', '/evidence', '/analyses', '/reports', '/review', '/custody'], ['/cases/create', '/evidence/upload', '/users', '/settings']],
        ];
    }

    #[DataProvider('matrix')]
    public function test_role_matrix(string $role, array $allowed, array $denied): void
    {
        $this->actingAs($this->user($role));
        foreach ($allowed as $url) {
            $this->get($url)->assertOk();
        }
        foreach ($denied as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_investigator_cannot_reach_other_peoples_data(): void
    {
        $owner = $this->user('investigator');
        $evidence = $this->evidence($owner);
        $job = $this->analysis($evidence);
        $this->actingAs($this->user('investigator'));
        foreach (["/cases/{$evidence->case->uuid}", "/evidence/{$evidence->uuid}", "/evidence/{$evidence->uuid}/video", "/analyses/{$job->uuid}", "/analyses/{$job->uuid}/frames", "/analyses/{$job->uuid}/report"] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post("/evidence/{$evidence->uuid}/verify")->assertNotFound();
        $this->actingAs($owner)->get("/analyses/{$job->uuid}")->assertOk();
    }

    public function test_administrator_cannot_touch_super_admin(): void
    {
        $super = $this->user('super_admin');
        $this->actingAs($this->user('administrator'));
        $this->post("/users/{$super->id}/reset")->assertForbidden();
        $this->post('/users', ['name' => 'X', 'email' => 'x@uji.test', 'role' => 'super_admin'])->assertSessionHasErrors('role');
        $this->post('/users', ['name' => 'X', 'email' => 'x@uji.test', 'role' => 'investigator'])->assertSessionHas('password');
        $this->assertTrue(User::where('email', 'x@uji.test')->first()->must_change_password);
    }

    public function test_permission_matrix_takes_effect_but_super_admin_is_fixed(): void
    {
        $user = $this->user('investigator');
        $role = Role::where('name', 'investigator')->first();
        $keep = $role->permissions->where('name', '!=', 'cases.create')->pluck('id')->all();
        $this->actingAs($this->user('super_admin'))->put('/users/roles/permissions', ['matrix' => [$role->id => $keep]])->assertSessionHasNoErrors();
        $this->actingAs(User::find($user->id))->get('/cases/create')->assertForbidden();
        $this->assertGreaterThan(20, Role::where('name', 'super_admin')->first()->permissions()->count());
    }

    public function test_security_headers(): void
    {
        $r = $this->get('/login');
        $r->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString("script-src 'self';", $r->headers->get('Content-Security-Policy'));
    }

    public function test_api_requires_token_and_respects_scope(): void
    {
        $owner = $this->user('investigator');
        $case = $this->case($owner);
        $this->getJson('/api/v1/cases')->assertUnauthorized();
        $token = $this->user('investigator')->createToken('uji')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/cases')->assertOk()->assertJsonCount(0, 'data');
        $this->withToken($token)->getJson("/api/v1/cases/{$case->uuid}")->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->withToken($owner->createToken('uji')->plainTextToken)->getJson("/api/v1/cases/{$case->uuid}")->assertOk()->assertJsonPath('case_number', $case->case_number);
    }
}

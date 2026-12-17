<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminTest extends TestCase
{
    public function test_password_can_be_retried_and_rerun_is_skipped(): void
    {
        $prompt = 'Kata sandi (minimal 12 karakter, huruf besar, huruf kecil, dan angka)';
        $this->artisan('vfa:create-admin', ['--name' => 'A', '--email' => 'a@uji.test'])
            ->expectsQuestion($prompt, 'lemah')->expectsQuestion($prompt, 'SandiKuat-2026')->expectsQuestion('Ulangi kata sandi', 'salah')
            ->expectsQuestion($prompt, 'SandiKuat-2026')->expectsQuestion('Ulangi kata sandi', 'SandiKuat-2026')->assertSuccessful();
        $user = User::sole();
        $this->assertTrue($user->hasRole('super_admin') && Hash::check('SandiKuat-2026', $user->password) && ! $user->must_change_password);
        $this->artisan('vfa:create-admin', ['--if-missing' => true])->expectsOutputToContain('sudah ada')->assertSuccessful();
        $this->assertSame(1, User::count());
    }
}

<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Services\Ledger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class CreateAdmin extends Command
{
    protected $signature = 'vfa:create-admin {--name=} {--email=} {--generate : Buat kata sandi sekali pakai yang wajib diganti saat masuk pertama}';

    protected $description = 'Membuat akun Super Admin. Tidak ada kata sandi bawaan.';

    public function handle(Ledger $ledger): int
    {
        $name = $this->option('name') ?: $this->ask('Nama lengkap');
        $email = $this->option('email') ?: $this->ask('Alamat surel');
        $check = Validator::make(compact('name', 'email'), ['name' => 'required|string|max:255', 'email' => 'required|email|unique:users,email']);
        if ($check->fails()) {
            $this->error($check->errors()->first());

            return self::FAILURE;
        }
        $generated = $this->option('generate');
        if ($generated) {
            $password = Str::password(16, symbols: false);
        } else {
            $password = (string) $this->secret('Kata sandi (minimal 12 karakter, huruf besar, huruf kecil, dan angka)');
            $rule = Validator::make(compact('password'), ['password' => ['required', Password::defaults()]]);
            if ($rule->fails()) {
                $this->error($rule->errors()->first());

                return self::FAILURE;
            }
            if ($password !== (string) $this->secret('Ulangi kata sandi')) {
                $this->error('Kata sandi tidak sama.');

                return self::FAILURE;
            }
        }
        $user = User::create(['name' => $name, 'email' => $email, 'password' => $password, 'must_change_password' => $generated]);
        $user->roles()->sync([Role::where('name', 'super_admin')->value('id')]);
        $ledger->audit('user.created', "Super Admin $email dibuat melalui installer", $user, [], $user);
        $this->info("Super Admin $email berhasil dibuat.");
        if ($generated) {
            $this->warn("Kata sandi sekali pakai: $password");
            $this->line('Catat sekarang. Kata sandi ini tidak disimpan di berkas mana pun dan wajib diganti saat masuk pertama.');
        }

        return self::SUCCESS;
    }
}

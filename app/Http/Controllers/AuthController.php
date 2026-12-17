<?php

namespace App\Http\Controllers;

use App\Services\Ledger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private Ledger $ledger) {}

    public function show()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email|max:255', 'password' => 'required|string|max:255']);
        $key = 'login:'.Str::lower($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.']);
        }
        if (! Auth::attempt($data + ['is_active' => true])) {
            RateLimiter::hit($key, 300);
            $this->ledger->audit('auth.failed', 'Percobaan masuk gagal untuk '.$data['email']);
            throw ValidationException::withMessages(['email' => 'Surel atau kata sandi tidak sesuai.']);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->user()->update(['last_login_at' => now()]);
        $this->ledger->audit('auth.login', 'Masuk ke aplikasi');

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request)
    {
        $this->ledger->audit('auth.logout', 'Keluar dari aplikasi');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function editPassword(Request $request)
    {
        return view('auth.password', ['tokens' => $request->user()->tokens()->latest()->get()]);
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate(['current_password' => 'required|current_password', 'password' => ['required', 'confirmed', 'different:current_password', Password::defaults()]]);
        $request->user()->update(['password' => $data['password'], 'must_change_password' => false]);
        $request->session()->regenerate();
        DB::table('sessions')->where('user_id', $request->user()->id)->where('id', '!=', $request->session()->getId())->delete();
        $this->ledger->audit('auth.password_changed', 'Kata sandi diganti');

        return redirect()->route('dashboard')->with('ok', 'Kata sandi berhasil diganti.');
    }

    public function createToken(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:80']);
        $token = $request->user()->createToken($data['name'], ['read'], now()->addDays(90));
        $this->ledger->audit('auth.token_created', "Token API \"{$data['name']}\" dibuat");

        return back()->with('token', $token->plainTextToken);
    }

    public function deleteToken(Request $request, int $id)
    {
        $request->user()->tokens()->whereKey($id)->delete();
        $this->ledger->audit('auth.token_revoked', "Token API #$id dicabut");

        return back()->with('ok', 'Token dicabut.');
    }
}

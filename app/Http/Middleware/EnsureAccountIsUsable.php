<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Akun nonaktif langsung keluar; kata sandi sementara harus diganti sebelum memakai fungsi lain. */
class EnsureAccountIsUsable
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user && ! $user->is_active) {
            if ($request->is('api/*')) {
                abort(403, 'Akun dinonaktifkan.');
            }
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['email' => 'Akun Anda dinonaktifkan.']);
        }
        if ($user?->must_change_password && ! $request->routeIs('password.*', 'logout')) {
            if ($request->expectsJson() || $request->is('api/*')) {
                abort(403, 'Kata sandi harus diganti terlebih dahulu.');
            }

            return redirect()->route('password.edit');
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Ledger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function __construct(private Ledger $ledger) {}

    /** Administrator hanya boleh mengelola investigator dan reviewer; Super Admin semuanya. */
    private function assignable(User $actor): array
    {
        return $actor->can('users.manage') ? ['super_admin', 'administrator', 'investigator', 'reviewer'] : ['investigator', 'reviewer'];
    }

    public function index(Request $request)
    {
        $actor = $request->user();

        return view('users.index', [
            'users' => User::with('roles')->when(! $actor->can('users.manage'), fn ($q) => $q->whereDoesntHave('roles', fn ($r) => $r->whereNotIn('name', $this->assignable($actor))))->orderBy('name')->get(),
            'roles' => Role::whereIn('name', $this->assignable($actor))->get(), 'matrix' => $actor->can('roles.manage') ? Role::with('permissions')->get() : null, 'permissions' => Permission::orderBy('id')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $password = $this->temporaryPassword();
        $user = DB::transaction(function () use ($data, $password) {
            $user = User::create(collect($data)->except('role')->all() + ['password' => $password, 'must_change_password' => true]);
            $user->roles()->sync([Role::where('name', $data['role'])->value('id')]);
            $this->ledger->audit('user.created', "Pengguna {$user->email} dibuat sebagai {$data['role']}", $user);

            return $user;
        });

        return back()->with('password', ['email' => $user->email, 'value' => $password]);
    }

    public function update(Request $request, User $user)
    {
        $this->guard($request, $user);
        $data = $this->validated($request, $user);
        $active = $request->boolean('is_active');
        if ($user->id === $request->user()->id && (! $active || ! $user->hasRole($data['role']))) {
            return back()->withErrors(['user' => 'Anda tidak dapat menonaktifkan atau mengubah peran akun sendiri.']);
        }
        DB::transaction(function () use ($user, $data, $active) {
            $user->update(collect($data)->except('role')->all() + ['is_active' => $active]);
            $user->roles()->sync([Role::where('name', $data['role'])->value('id')]);
            if (! $active) {
                $user->tokens()->delete();
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
            $this->ledger->audit('user.updated', "Pengguna {$user->email} diubah", $user, ['role' => $data['role'], 'is_active' => $active]);
        });

        return back()->with('ok', 'Data pengguna disimpan.');
    }

    public function resetPassword(Request $request, User $user)
    {
        $this->guard($request, $user);
        $password = $this->temporaryPassword();
        $user->update(['password' => $password, 'must_change_password' => true]);
        $user->tokens()->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $this->ledger->audit('user.password_reset', "Kata sandi {$user->email} diatur ulang", $user);

        return back()->with('password', ['email' => $user->email, 'value' => $password]);
    }

    public function permissions(Request $request)
    {
        $data = $request->validate(['matrix' => 'array', 'matrix.*' => 'array', 'matrix.*.*' => 'integer|exists:permissions,id']);
        DB::transaction(function () use ($data) {
            foreach (Role::where('name', '!=', 'super_admin')->get() as $role) {
                $changes = $role->permissions()->sync($data['matrix'][$role->id] ?? []);
                if ($changes['attached'] || $changes['detached']) {
                    $this->ledger->audit('role.updated', "Izin peran {$role->label} diubah", $role, ['ditambah' => $changes['attached'], 'dicabut' => $changes['detached']]);
                }
            }
        });

        return back()->with('ok', 'Matriks izin disimpan.');
    }

    private function guard(Request $request, User $user): void
    {
        $allowed = $this->assignable($request->user());
        abort_if($user->roles->contains(fn ($r) => ! in_array($r->name, $allowed, true)), 403, 'Anda tidak berwenang mengelola pengguna ini.');
    }

    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate(['name' => 'required|string|max:255', 'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)], 'title' => 'nullable|string|max:255',
            'unit' => 'nullable|string|max:255', 'role' => ['required', Rule::in($this->assignable($request->user()))]]);
    }

    private function temporaryPassword(): string
    {
        return Str::password(16, symbols: false);
    }
}

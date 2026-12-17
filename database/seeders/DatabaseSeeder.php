<?php

namespace Database\Seeders;

use App\Models\AnalysisMethod;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/** Data acuan saja: peran, izin, dan daftar metode. Aman dijalankan berulang; tidak membuat akun atau data contoh. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('vfa.permissions') as $name => $label) {
            Permission::updateOrCreate(['name' => $name], ['label' => $label]);
        }
        foreach (config('vfa.roles') as $name => [$label, $permissions]) {
            $role = Role::firstOrCreate(['name' => $name], ['label' => $label]);
            if ($role->wasRecentlyCreated || $name === 'super_admin') { // perubahan izin oleh Super Admin tidak ditimpa
                $role->permissions()->sync(Permission::when($permissions !== ['*'], fn ($q) => $q->whereIn('name', $permissions))->pluck('id'));
            }
        }
        foreach (json_decode(file_get_contents(base_path('python-engine/core/methods.json')), true) as $m) {
            AnalysisMethod::updateOrCreate(['code' => $m['code']], ['name' => $m['name'], 'category' => $m['category'], 'is_required' => $m['required'], 'description' => $m['description'], 'limitations' => $m['limitations']]);
        }
    }
}

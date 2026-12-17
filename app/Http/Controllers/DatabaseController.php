<?php

namespace App\Http\Controllers;

use App\Jobs\CreateBackup;
use App\Services\Backup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DatabaseController extends Controller
{
    public function index(Backup $backup)
    {
        $tables = collect(['users', 'cases', 'evidences', 'analysis_jobs', 'manipulation_indicators', 'extracted_frames', 'forensic_reports', 'chain_of_custody', 'audit_logs', 'application_logs'])
            ->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()]);

        return view('settings.database', ['driver' => DB::getDriverName(), 'version' => DB::connection()->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION), 'name' => DB::getDatabaseName(),
            'tables' => $tables, 'tableCount' => count(Schema::getTables()), 'backups' => $backup->list(), 'path' => config('vfa.backup.path'),
            'pending' => DB::table('jobs')->count(), 'failed' => DB::table('failed_jobs')->count()]);
    }

    public function backup(Request $request)
    {
        CreateBackup::dispatch($request->boolean('with_files'), $request->user()->id);

        return back()->with('ok', 'Pencadangan dijadwalkan. Hasilnya muncul di daftar setelah selesai; kegagalan dicatat pada log aplikasi.');
    }
}

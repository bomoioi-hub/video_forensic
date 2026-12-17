<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\Ledger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuditController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->query('q');

        return view('settings.audit', ['logs' => AuditLog::with('user')->when($search, fn ($q) => $q->where(fn ($w) => $w->where('activity', 'like', "%$search%")->orWhere('description', 'like', "%$search%")))
            ->latest('id')->paginate(50)->withQueryString()]);
    }

    public function verify(Ledger $ledger)
    {
        return response()->json($ledger->verify('audit_logs'));
    }

    public function logs()
    {
        return view('settings.logs', ['logs' => DB::table('application_logs')->latest('id')->paginate(50)]);
    }
}

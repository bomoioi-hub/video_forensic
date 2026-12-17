<?php

namespace App\Http\Controllers;

use App\Models\ForensicCase;
use App\Models\User;
use App\Services\Ledger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CaseController extends Controller
{
    public function __construct(private Ledger $ledger) {}

    public function index(Request $request)
    {
        $archived = $request->query('view') === 'archived';

        return view('cases.index', ['archived' => $archived, 'cases' => ForensicCase::visibleTo($request->user())->with('investigator')->withCount('evidences', 'reports')
            ->where('status', $archived ? '=' : '!=', 'archived')->latest('id')->get()]);
    }

    public function create()
    {
        return view('cases.form', ['case' => new ForensicCase(['case_date' => now()]), 'investigators' => $this->investigators()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $case = DB::transaction(function () use ($data, $request) {
            $data['case_number'] = $data['case_number'] ?: sprintf('KASUS-%d-%04d', now()->year, $this->ledger->next('case-'.now()->year));
            $case = ForensicCase::create($data + ['uuid' => (string) Str::uuid(), 'created_by' => $request->user()->id]);
            $this->ledger->audit('case.created', "Kasus {$case->case_number} dibuat", $case);

            return $case;
        });

        return redirect()->route('cases.show', $case)->with('ok', 'Kasus dibuat.');
    }

    public function show(ForensicCase $case)
    {
        $this->ensureVisible($case);
        $case->load(['investigator', 'creator', 'evidences.custodian', 'evidences.analyses' => fn ($q) => $q->latest('id')->with('requester'), 'reports.examiner']);

        return view('cases.show', ['case' => $case, 'analyses' => $case->evidences->flatMap->analyses->sortByDesc('id')]);
    }

    public function edit(ForensicCase $case)
    {
        $this->ensureVisible($case);
        $this->ensureNotArchived($case);

        return view('cases.form', ['case' => $case, 'investigators' => $this->investigators()]);
    }

    public function update(Request $request, ForensicCase $case)
    {
        $this->ensureVisible($case);
        $this->ensureNotArchived($case);
        $data = $this->validated($request, $case);
        $data['case_number'] = $data['case_number'] ?: $case->case_number;
        $case->fill($data);
        $changes = collect($case->getDirty())->map(fn ($new, $key) => ['dari' => $case->getRawOriginal($key), 'menjadi' => $new])->all();
        DB::transaction(function () use ($case, $changes) {
            $case->save();
            if ($changes) {
                $this->ledger->audit('case.updated', "Kasus {$case->case_number} diubah", $case, $changes);
            }
        });

        return redirect()->route('cases.show', $case)->with('ok', 'Perubahan disimpan.');
    }

    public function archive(ForensicCase $case)
    {
        $this->ensureVisible($case);
        $open = $case->isArchived();
        if (! $open && $case->evidences()->whereHas('analyses', fn ($q) => $q->whereIn('status', ['queued', 'running']))->exists()) {
            return back()->withErrors(['case' => 'Masih ada analisis yang berjalan pada kasus ini.']);
        }
        DB::transaction(function () use ($case, $open) {
            $case->update($open ? ['status' => 'in_progress', 'archived_at' => null] : ['status' => 'archived', 'archived_at' => now()]);
            $this->ledger->audit($open ? 'case.reopened' : 'case.archived', "Kasus {$case->case_number} ".($open ? 'dibuka kembali' : 'diarsipkan'), $case);
            foreach ($case->evidences as $evidence) {
                $this->ledger->custody($evidence, $open ? 'reopened' : 'archived', "Kasus {$case->case_number} ".($open ? 'dibuka kembali.' : 'diarsipkan.'));
            }
        });

        return redirect()->route('cases.show', $case)->with('ok', $open ? 'Kasus dibuka kembali.' : 'Kasus diarsipkan.');
    }

    private function validated(Request $request, ?ForensicCase $case = null): array
    {
        $data = $request->validate([
            'case_number' => ['nullable', 'string', 'max:100', Rule::unique('cases')->ignore($case)], 'name' => 'required|string|max:255', 'case_date' => 'required|date',
            'description' => 'nullable|string|max:10000', 'investigator_id' => ['required', Rule::exists('users', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'unit' => 'nullable|string|max:255', 'status' => ['sometimes', Rule::in(['open', 'in_progress', 'completed'])], 'notes' => 'nullable|string|max:10000',
        ]);
        // Tanpa izin melihat semua kasus, pembuat hanya dapat menunjuk dirinya sendiri.
        if (! $request->user()->can('cases.view_all')) {
            $data['investigator_id'] = $case?->investigator_id ?? $request->user()->id;
        }

        return $data;
    }

    private function investigators()
    {
        return User::where('is_active', true)->whereHas('roles', fn ($q) => $q->whereIn('name', ['investigator', 'administrator', 'super_admin']))->orderBy('name')->get();
    }
}

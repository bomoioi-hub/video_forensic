<?php

namespace App\Http\Controllers;

use App\Models\AnalysisJob;
use App\Services\Assistant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AssistantController extends Controller
{
    public function __invoke(Request $request, AnalysisJob $analysis, Assistant $assistant)
    {
        $this->ensureVisible($analysis);
        abort_unless($analysis->status === 'completed', 409, 'Analisis belum selesai.');
        $data = $request->validate(['topic' => ['required', Rule::in(array_keys(Assistant::TOPICS))], 'question' => 'nullable|string|max:1000']);
        @set_time_limit(300);
        $m = $assistant->ask($analysis, $request->user(), $data['topic'], $data['question'] ?? null);

        return response()->json(['question' => $m->question, 'answer' => $m->answer, 'mode' => $m->mode, 'model' => $m->model, 'warnings' => $m->warnings ?? []]);
    }
}

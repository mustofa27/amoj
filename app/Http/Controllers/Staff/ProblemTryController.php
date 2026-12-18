<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Language;
use App\Models\Problem;
use App\Services\Judge0\CodeRunnerInterface;
use App\Services\Problems\ProblemValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Throwable;

class ProblemTryController extends Controller
{
    public function show(Problem $problem): Response
    {
        Gate::authorize('view', $problem);

        $problem->load([
            'subtasks' => fn ($q) => $q->with('testCases'),
        ]);

        $sampleCases = $problem->subtasks
            ->where('is_sample', true)
            ->flatMap(fn ($s) => $s->testCases)
            ->values()
            ->map(fn ($tc, $i) => [
                'index' => $i + 1,
                'name' => $tc->name,
                'input' => $tc->sample_input_preview ?? '',
                'output' => $tc->sample_output_preview ?? '',
            ]);

        $subtaskOverview = $problem->subtasks
            ->where('is_sample', false)
            ->values()
            ->map(fn ($s) => [
                'name' => $s->name,
                'points' => $s->points,
                'cases_count' => $s->testCases->count(),
            ]);

        $languages = Language::query()
            ->active()
            ->get(['id', 'slug', 'name', 'monaco_language', 'file_extension', 'starter_template']);

        $defaultLanguageId = $languages->firstWhere('slug', 'cpp-gpp')?->id
            ?? $languages->firstWhere('slug', 'c-gcc')?->id
            ?? $languages->first()?->id;

        if ($problem->reference_language_id && $languages->contains('id', $problem->reference_language_id)) {
            $defaultLanguageId = $problem->reference_language_id;
        }

        $defaultStarter = $problem->starter_code
            ?: ($languages->firstWhere('id', $defaultLanguageId)?->starter_template ?? '');

        return Inertia::render('Staff/Problems/Try', [
            'problem' => [
                'id' => $problem->id,
                'slug' => $problem->slug,
                'title' => $problem->title,
                'difficulty_label' => $problem->difficulty->label(),
                'statement_md' => $problem->statement_md,
                'input_format_md' => $problem->input_format_md,
                'output_format_md' => $problem->output_format_md,
                'constraints_md' => $problem->constraints_md,
                'time_limit_ms' => $problem->time_limit_ms,
                'memory_limit_kb' => $problem->memory_limit_kb,
                'starter_code' => $problem->starter_code,
                'has_reference_code' => trim((string) $problem->reference_code) !== '',
                'reference_language_id' => $problem->reference_language_id,
                'reference_code' => $problem->reference_code,
                'total_cases' => $problem->subtasks->sum(fn ($s) => $s->testCases->count()),
                'total_points' => (int) $problem->subtasks->where('is_sample', false)->sum('points'),
                'samples' => $sampleCases,
                'subtasks' => $subtaskOverview,
            ],
            'languages' => $languages,
            'initialCode' => $defaultStarter,
            'initialLanguageId' => $defaultLanguageId,
        ]);
    }

    public function run(
        Request $request,
        Problem $problem,
        CodeRunnerInterface $runner,
    ): JsonResponse {
        Gate::authorize('view', $problem);

        $validated = $request->validate([
            'language_id' => ['required', 'integer', 'exists:languages,id'],
            'source_code' => ['required', 'string', 'max:65536'],
            'stdin' => ['nullable', 'string', 'max:65536'],
        ]);

        $language = Language::query()->active()->findOrFail($validated['language_id']);

        try {
            $result = $runner->runSingle(
                languageId: $language->judge0_id,
                sourceCode: $validated['source_code'],
                stdin: (string) ($validated['stdin'] ?? ''),
                cpuTimeLimit: max(0.5, round($problem->time_limit_ms / 1000, 3)),
                memoryLimitKb: $problem->memory_limit_kb,
                compilerOptions: $language->compiler_flags,
            );

            return response()->json([
                'verdict' => $result->verdict,
                'status_description' => $result->statusDescription,
                'stdout' => $result->stdout ?? '',
                'stderr' => $result->stderr ?? '',
                'compile_output' => $result->compileOutput ?? '',
                'time_ms' => $result->timeMs,
                'memory_kb' => $result->memoryKb,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'message' => 'Sandbox runner unavailable: '.$e->getMessage(),
            ], 503);
        }
    }

    public function submit(
        Request $request,
        Problem $problem,
        ProblemValidator $validator,
    ): JsonResponse {
        Gate::authorize('view', $problem);

        $validated = $request->validate([
            'language_id' => ['required', 'integer', 'exists:languages,id'],
            'source_code' => ['required', 'string', 'min:5', 'max:65536'],
        ]);

        $language = Language::query()->active()->findOrFail($validated['language_id']);

        try {
            $report = $validator->dryRun($problem, $language, $validated['source_code']);

            return response()->json([
                'result' => $report,
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        } catch (Throwable $e) {
            return response()->json([
                'message' => 'Sandbox runner unavailable: '.$e->getMessage(),
            ], 503);
        }
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Language;
use App\Services\Judge0\CodeRunnerInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class PlaygroundController extends Controller
{
    private const DEFAULT_CPU_TIME_LIMIT = 2.0;

    private const DEFAULT_MEMORY_LIMIT_KB = 262144;

    public function index(): Response
    {
        $languages = Language::query()
            ->active()
            ->get([
                'id',
                'slug',
                'name',
                'monaco_language',
                'file_extension',
                'compiler_flags',
                'starter_template',
            ]);

        $defaultLanguage = $languages->firstWhere('slug', 'cpp-gpp')
            ?? $languages->firstWhere('slug', 'c-gcc')
            ?? $languages->first();

        return Inertia::render('Playground/Index', [
            'languages' => $languages,
            'defaultLanguageId' => $defaultLanguage?->id,
            'defaultCode' => $defaultLanguage?->starter_template ?? '',
            'timeLimitSec' => self::DEFAULT_CPU_TIME_LIMIT,
            'memoryLimitMb' => (int) round(self::DEFAULT_MEMORY_LIMIT_KB / 1024),
        ]);
    }

    public function run(Request $request, CodeRunnerInterface $runner): JsonResponse
    {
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
                cpuTimeLimit: self::DEFAULT_CPU_TIME_LIMIT,
                memoryLimitKb: self::DEFAULT_MEMORY_LIMIT_KB,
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
}

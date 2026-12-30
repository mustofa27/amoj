<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Jobs\EvaluateSubmissionJob;
use App\Models\LabSession;
use App\Models\Language;
use App\Models\Problem;
use App\Models\Submission;
use App\Services\AiDetection\SubmissionAiReporter;
use App\Services\Judge0\CodeRunnerInterface;
use App\Services\Sessions\SessionAccessGuard;
use App\Services\Sessions\SubmissionVisibilitySerializer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class StudentIdeController extends Controller
{
    public function solve(
        Request $request,
        LabSession $session,
        Problem $problem,
        SessionAccessGuard $guard,
        SubmissionVisibilitySerializer $serializer,
    ): Response|RedirectResponse {
        $user = $request->user();
        abort_unless($guard->canStudentViewSession($user, $session), 403);

        if (! $guard->ipMatchesCidrs($request->ip(), $session->allowed_ip_cidrs)) {
            abort(403, 'Access denied: your network IP is outside the allowed campus lab range.');
        }

        if ($guard->requiresPinCheckIn($user, $session)) {
            return redirect()->route('student.sessions.checkin', $session);
        }

        if ($session->isUpcoming()) {
            return redirect()
                ->route('student.sessions.show', $session)
                ->with('error', 'Problems unlock when the session starts.');
        }

        $sessionProblem = $session->sessionProblems()
            ->where('problem_id', $problem->id)
            ->firstOrFail();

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
            ]);

        $languages = Language::query()
            ->active()
            ->get(['id', 'slug', 'name', 'monaco_language', 'file_extension', 'starter_template']);

        $submissions = Submission::query()
            ->where('lab_session_id', $session->id)
            ->where('problem_id', $problem->id)
            ->where('user_id', $user->id)
            ->latest('submitted_at')
            ->limit(25)
            ->get();

        $latestSubmission = $submissions->first();

        return Inertia::render('Student/Ide/Solve', [
            'session' => [
                'id' => $session->id,
                'title' => $session->title,
                'mode' => $session->mode->value,
                'mode_label' => $session->mode->label(),
                'ends_at' => $session->ends_at->toIso8601String(),
                'is_accepting_submissions' => $session->isAcceptingSubmissions(),
                'allow_custom_run' => $session->allow_custom_run,
                'submission_cooldown_sec' => $session->submission_cooldown_sec,
                'max_submissions_per_problem' => $session->max_submissions_per_problem,
                'problems' => $session->sessionProblems()
                    ->with('problem:id,title')
                    ->get()
                    ->map(fn ($sp) => [
                        'id' => $sp->problem_id,
                        'label' => $sp->label,
                        'title' => $sp->problem->title,
                    ]),
            ],
            'problem' => [
                'id' => $problem->id,
                'label' => $sessionProblem->label,
                'title' => $problem->title,
                'statement_md' => $problem->statement_md,
                'input_format_md' => $problem->input_format_md,
                'output_format_md' => $problem->output_format_md,
                'constraints_md' => $problem->constraints_md,
                'time_limit_ms' => $problem->time_limit_ms,
                'memory_limit_kb' => $problem->memory_limit_kb,
                'starter_code' => $problem->starter_code,
                'samples' => $sampleCases,
                'subtasks' => $subtaskOverview,
            ],
            'aiDetectionEnabled' => (bool) config('ai_detection.enabled'),
            'languages' => $languages,
            'initialCode' => $latestSubmission?->source_code ?? $problem->starter_code ?? ($languages->first()?->starter_template ?? ''),
            'initialLanguageId' => $latestSubmission?->language_id ?? ($languages->firstWhere('slug', 'cpp-gpp')?->id ?? $languages->first()?->id),
            'submissions' => $submissions
                ->map(fn (Submission $s) => $serializer->serializeForStudent($s, $session))
                ->values(),
        ]);
    }

    public function runCustomInput(
        Request $request,
        LabSession $session,
        Problem $problem,
        SessionAccessGuard $guard,
        CodeRunnerInterface $judge0,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($guard->canStudentViewSession($user, $session), 403);

        if (! $session->allow_custom_run) {
            return response()->json(['message' => 'Custom input execution is disabled for this session.'], 403);
        }

        if (! $guard->ipMatchesCidrs($request->ip(), $session->allowed_ip_cidrs)) {
            return response()->json(['message' => 'Your IP is outside the allowed campus lab range.'], 403);
        }

        if ($guard->requiresPinCheckIn($user, $session)) {
            return response()->json(['message' => 'Please check in with the session PIN first.'], 403);
        }

        if ($session->isUpcoming()) {
            return response()->json(['message' => 'Code execution unlocks when the session starts.'], 403);
        }

        if (! $session->sessionProblems()->where('problem_id', $problem->id)->exists()) {
            return response()->json(['message' => 'This problem is not part of the selected session.'], 404);
        }

        $validated = $request->validate([
            'language_id' => ['required', 'integer', 'exists:languages,id'],
            'source_code' => ['required', 'string', 'max:65536'],
            'stdin' => ['nullable', 'string', 'max:65536'],
        ]);

        $language = Language::query()->active()->findOrFail($validated['language_id']);

        try {
            $result = $judge0->runSingle(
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
        LabSession $session,
        Problem $problem,
        SessionAccessGuard $guard,
        SubmissionVisibilitySerializer $serializer,
        SubmissionAiReporter $aiReporter,
    ): JsonResponse {
        $user = $request->user();

        if ($error = $guard->validateCanSubmit($user, $session, $problem, $request->ip())) {
            return response()->json(['message' => $error], 422);
        }

        $validated = $request->validate([
            'language_id' => ['required', 'integer', 'exists:languages,id'],
            'source_code' => ['required', 'string', 'min:5', 'max:65536'],
        ]);

        $language = Language::query()->active()->findOrFail($validated['language_id']);

        $submission = Submission::create([
            'lab_session_id' => $session->id,
            'problem_id' => $problem->id,
            'user_id' => $user->id,
            'language_id' => $language->id,
            'source_code' => $validated['source_code'],
            'source_sha256' => hash('sha256', $validated['source_code']),
            'status' => 'queued',
            'verdict' => 'PENDING',
            'total_score' => 0,
            'submitted_at' => now(),
        ]);

        $aiReporter->record($submission, $request->input('telemetry'));

        EvaluateSubmissionJob::dispatch($submission->id, $session->mode);

        $submission->refresh();

        return response()->json([
            'submission' => $serializer->serializeForStudent($submission, $session),
        ], 201);
    }

    public function pollSubmissions(
        Request $request,
        LabSession $session,
        Problem $problem,
        SessionAccessGuard $guard,
        SubmissionVisibilitySerializer $serializer,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($guard->canStudentViewSession($user, $session), 403);

        $submissions = Submission::query()
            ->where('lab_session_id', $session->id)
            ->where('problem_id', $problem->id)
            ->where('user_id', $user->id)
            ->latest('submitted_at')
            ->limit(25)
            ->get()
            ->map(fn (Submission $s) => $serializer->serializeForStudent($s, $session))
            ->values();

        return response()->json(['submissions' => $submissions]);
    }
}

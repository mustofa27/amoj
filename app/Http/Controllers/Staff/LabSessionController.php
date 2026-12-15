<?php

namespace App\Http\Controllers\Staff;

use App\Enums\FeedbackPolicy;
use App\Enums\SessionMode;
use App\Http\Controllers\Controller;
use App\Jobs\EvaluateSubmissionJob;
use App\Models\Classroom;
use App\Models\LabSession;
use App\Models\Problem;
use App\Models\Submission;
use App\Services\Sessions\SessionGradebookExporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LabSessionController extends Controller
{
    public function create(Request $request, Classroom $classroom): Response
    {
        abort_unless($classroom->hasStaffAccess($request->user()), 403);

        $problems = Problem::query()
            ->withSum('subtasks', 'points')
            ->orderByDesc('is_published')
            ->orderBy('title')
            ->get(['id', 'slug', 'title', 'difficulty', 'validation_status', 'is_published'])
            ->map(fn (Problem $p) => [
                'id' => $p->id,
                'slug' => $p->slug,
                'title' => $p->title,
                'difficulty' => $p->difficulty->label(),
                'validation_status' => $p->validation_status->value,
                'is_published' => $p->is_published,
                'total_points' => (int) ($p->subtasks_sum_points ?? 100),
            ]);

        return Inertia::render('Staff/Sessions/Form', [
            'classroom' => [
                'id' => $classroom->id,
                'course_code' => $classroom->course->code,
                'name' => $classroom->name,
                'semester' => $classroom->semester,
            ],
            'session' => null,
            'problems' => $problems,
        ]);
    }

    public function edit(Request $request, LabSession $session): Response
    {
        abort_unless($request->user()->isLecturer(), 403);

        $session->load(['classroom.course:id,code,name', 'sessionProblems']);

        $problems = Problem::query()
            ->withSum('subtasks', 'points')
            ->orderByDesc('is_published')
            ->orderBy('title')
            ->get(['id', 'slug', 'title', 'difficulty', 'validation_status', 'is_published'])
            ->map(fn (Problem $p) => [
                'id' => $p->id,
                'slug' => $p->slug,
                'title' => $p->title,
                'difficulty' => $p->difficulty->label(),
                'validation_status' => $p->validation_status->value,
                'is_published' => $p->is_published,
                'total_points' => (int) ($p->subtasks_sum_points ?? 100),
            ]);

        return Inertia::render('Staff/Sessions/Form', [
            'classroom' => [
                'id' => $session->classroom->id,
                'course_code' => $session->classroom->course->code,
                'name' => $session->classroom->name,
                'semester' => $session->classroom->semester,
            ],
            'session' => [
                'id' => $session->id,
                'title' => $session->title,
                'description' => $session->description ?? '',
                'mode' => $session->mode->value,
                'starts_at' => $session->starts_at->format('Y-m-d\TH:i'),
                'ends_at' => $session->ends_at->format('Y-m-d\TH:i'),
                'grace_seconds' => $session->grace_seconds,
                'join_pin' => $session->join_pin ?? '',
                'allowed_ip_cidrs' => implode(', ', $session->allowed_ip_cidrs ?? []),
                'feedback_policy' => $session->feedback_policy->value,
                'allow_custom_run' => $session->allow_custom_run,
                'submission_cooldown_sec' => $session->submission_cooldown_sec,
                'max_submissions_per_problem' => $session->max_submissions_per_problem,
                'is_published' => $session->is_published,
                'problem_ids' => $session->sessionProblems->pluck('problem_id')->values()->all(),
            ],
            'problems' => $problems,
        ]);
    }

    public function update(Request $request, LabSession $session): RedirectResponse
    {
        abort_unless($request->user()->isLecturer(), 403);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string'],
            'mode' => ['required', Rule::enum(SessionMode::class)],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'grace_seconds' => ['required', 'integer', 'min:0', 'max:600'],
            'join_pin' => ['nullable', 'string', 'max:24'],
            'allowed_ip_cidrs' => ['nullable', 'string'],
            'feedback_policy' => ['required', Rule::enum(FeedbackPolicy::class)],
            'allow_custom_run' => ['boolean'],
            'submission_cooldown_sec' => ['required', 'integer', 'min:0', 'max:300'],
            'max_submissions_per_problem' => ['nullable', 'integer', 'min:1', 'max:200'],
            'is_published' => ['boolean'],
            'problem_ids' => ['array'],
            'problem_ids.*' => ['integer', 'exists:problems,id'],
        ]);

        $cidrs = array_values(array_filter(array_map(
            'trim',
            preg_split('/[\s,]+/', (string) ($validated['allowed_ip_cidrs'] ?? '')) ?: []
        )));

        $session->update([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'mode' => $validated['mode'],
            'starts_at' => $validated['starts_at'],
            'ends_at' => $validated['ends_at'],
            'grace_seconds' => $validated['grace_seconds'],
            'join_pin' => trim((string) ($validated['join_pin'] ?? '')) ?: null,
            'allowed_ip_cidrs' => $cidrs !== [] ? $cidrs : null,
            'feedback_policy' => $validated['feedback_policy'],
            'allow_custom_run' => (bool) ($validated['allow_custom_run'] ?? false),
            'submission_cooldown_sec' => $validated['submission_cooldown_sec'],
            'max_submissions_per_problem' => $validated['max_submissions_per_problem'] ?? null,
            'is_published' => (bool) ($validated['is_published'] ?? true),
        ]);

        // Sync attached problems while preserving labels for already-attached problems
        $desiredIds = array_values(array_unique(array_map('intval', $validated['problem_ids'] ?? [])));
        $session->sessionProblems()->whereNotIn('problem_id', $desiredIds)->delete();

        $existingIds = $session->sessionProblems()->pluck('problem_id')->all();
        $usedLabels = $session->sessionProblems()->pluck('label')->all();
        $nextOrder = ((int) $session->sessionProblems()->max('order_index')) + 1;

        foreach ($desiredIds as $problemId) {
            if (in_array($problemId, $existingIds, true)) {
                continue;
            }
            $problem = Problem::find($problemId);
            if (! $problem) {
                continue;
            }
            $label = 'A';
            for ($i = 0; $i < 26; $i++) {
                $candidate = chr(65 + $i);
                if (! in_array($candidate, $usedLabels, true)) {
                    $label = $candidate;
                    $usedLabels[] = $label;
                    break;
                }
            }
            $session->sessionProblems()->create([
                'problem_id' => $problem->id,
                'label' => $label,
                'order_index' => $nextOrder++,
                'max_points' => max(1, $problem->totalPoints() ?: 100),
            ]);
        }

        return redirect()
            ->route('staff.sessions.show', $session)
            ->with('success', "Session \"{$session->title}\" updated.");
    }

    public function toggleCustomRun(Request $request, LabSession $session): RedirectResponse
    {
        abort_unless($request->user()->isLecturer(), 403);

        $next = ! $session->allow_custom_run;
        $session->update(['allow_custom_run' => $next]);

        $status = $next ? 'enabled' : 'disabled';

        return back()->with('success', "Run Code (custom input) is now {$status} for \"{$session->title}\".");
    }

    public function destroy(Request $request, LabSession $session): RedirectResponse
    {
        abort_unless($request->user()->isLecturer(), 403);

        $classroomId = $session->classroom_id;
        $title = $session->title;

        $session->delete();

        return redirect()
            ->route('staff.classes.show', $classroomId)
            ->with('success', "Session \"{$title}\" has been deleted.");
    }

    public function store(Request $request, Classroom $classroom): RedirectResponse
    {
        abort_unless($classroom->hasStaffAccess($request->user()), 403);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string'],
            'mode' => ['required', Rule::enum(SessionMode::class)],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'grace_seconds' => ['required', 'integer', 'min:0', 'max:600'],
            'join_pin' => ['nullable', 'string', 'max:24'],
            'allowed_ip_cidrs' => ['nullable', 'string'],
            'feedback_policy' => ['required', Rule::enum(FeedbackPolicy::class)],
            'allow_custom_run' => ['boolean'],
            'submission_cooldown_sec' => ['required', 'integer', 'min:0', 'max:300'],
            'max_submissions_per_problem' => ['nullable', 'integer', 'min:1', 'max:200'],
            'problem_ids' => ['array'],
            'problem_ids.*' => ['integer', 'exists:problems,id'],
        ]);

        $cidrs = array_values(array_filter(array_map(
            'trim',
            preg_split('/[\s,]+/', (string) ($validated['allowed_ip_cidrs'] ?? '')) ?: []
        )));

        $session = $classroom->labSessions()->create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'mode' => $validated['mode'],
            'starts_at' => $validated['starts_at'],
            'ends_at' => $validated['ends_at'],
            'grace_seconds' => $validated['grace_seconds'],
            'join_pin' => trim((string) ($validated['join_pin'] ?? '')) ?: null,
            'allowed_ip_cidrs' => $cidrs !== [] ? $cidrs : null,
            'feedback_policy' => $validated['feedback_policy'],
            'allow_custom_run' => (bool) ($validated['allow_custom_run'] ?? false),
            'submission_cooldown_sec' => $validated['submission_cooldown_sec'],
            'max_submissions_per_problem' => $validated['max_submissions_per_problem'] ?? null,
            'scoring_rule' => 'best_single_submission',
            'is_published' => true,
        ]);

        $problemIds = array_values(array_unique($validated['problem_ids'] ?? []));
        foreach ($problemIds as $idx => $problemId) {
            $problem = Problem::find($problemId);
            if (! $problem) {
                continue;
            }
            $session->sessionProblems()->create([
                'problem_id' => $problem->id,
                'label' => chr(65 + $idx), // A, B, C...
                'order_index' => $idx + 1,
                'max_points' => max(1, $problem->totalPoints() ?: 100),
            ]);
        }

        return redirect()
            ->route('staff.sessions.show', $session)
            ->with('success', "Session \"{$session->title}\" created.");
    }

    public function show(Request $request, LabSession $session): Response
    {
        abort_unless($session->classroom->hasStaffAccess($request->user()), 403);

        $session->load([
            'classroom.course:id,code,name',
            'classroom.students:id,nim,name,email',
            'sessionProblems.problem:id,slug,title,difficulty',
            'attendances',
        ]);

        $bestScores = $session->computeBestScoresByUser();
        $attendanceMap = $session->attendances->keyBy('user_id');

        $scoreRows = $session->classroom->students
            ->sortBy('nim')
            ->values()
            ->map(function ($student) use ($session, $bestScores, $attendanceMap) {
                $perProblem = [];
                $totalScore = 0;

                foreach ($session->sessionProblems as $sp) {
                    $cell = $bestScores[$student->id][$sp->problem_id] ?? null;
                    $score = $cell['score'] ?? 0;
                    $totalScore += $score;

                    $perProblem[$sp->label] = [
                        'score' => $cell ? $score : null,
                        'verdict' => $cell['verdict'] ?? null,
                        'attempts' => $cell['attempts'] ?? 0,
                    ];
                }

                $attendance = $attendanceMap->get($student->id);

                return [
                    'user_id' => $student->id,
                    'nim' => $student->nim,
                    'name' => $student->name,
                    'checked_in_at' => $attendance?->checked_in_at?->format('H:i:s'),
                    'ip_address' => $attendance?->ip_address,
                    'scores' => $perProblem,
                    'total_score' => $totalScore,
                ];
            });

        $recentSubmissions = $session->submissions()
            ->with(['user:id,nim,name', 'problem:id,title', 'language:id,name'])
            ->latest('submitted_at')
            ->limit(40)
            ->get()
            ->map(fn (Submission $sub) => [
                'id' => $sub->id,
                'student_name' => $sub->user->name,
                'student_nim' => $sub->user->nim,
                'problem_title' => $sub->problem->title,
                'language_name' => $sub->language->name,
                'status' => $sub->status,
                'verdict' => $sub->verdict,
                'total_score' => $sub->total_score,
                'max_time_ms' => $sub->max_time_ms,
                'max_memory_kb' => $sub->max_memory_kb,
                'submitted_human' => $sub->submitted_at->diffForHumans(),
                'source_code' => $sub->source_code,
                'compile_output' => $sub->compile_output,
            ]);

        $attachedIds = $session->sessionProblems->pluck('problem_id')->all();
        $availableProblems = Problem::query()
            ->whereNotIn('id', $attachedIds)
            ->orderBy('title')
            ->get(['id', 'title', 'difficulty']);

        return Inertia::render('Staff/Sessions/Show', [
            'session' => [
                'id' => $session->id,
                'classroom_id' => $session->classroom_id,
                'classroom_label' => "{$session->classroom->course->code} · {$session->classroom->name}",
                'title' => $session->title,
                'description' => $session->description,
                'mode' => $session->mode->value,
                'mode_label' => $session->mode->label(),
                'starts_at' => $session->starts_at->toDateTimeString(),
                'ends_at' => $session->ends_at->toDateTimeString(),
                'is_active_now' => $session->isActiveNow(),
                'is_ended' => $session->isEnded(),
                'join_pin' => $session->join_pin,
                'allowed_ip_cidrs' => $session->allowed_ip_cidrs ?? [],
                'feedback_policy_label' => $session->feedback_policy->label(),
                'allow_custom_run' => $session->allow_custom_run,
                'submission_cooldown_sec' => $session->submission_cooldown_sec,
                'max_submissions_per_problem' => $session->max_submissions_per_problem,
                'is_published' => $session->is_published,
                'problems' => $session->sessionProblems->map(fn ($sp) => [
                    'id' => $sp->problem_id,
                    'label' => $sp->label,
                    'title' => $sp->problem->title,
                    'max_points' => $sp->max_points,
                ]),
            ],
            'scoreRows' => $scoreRows,
            'recentSubmissions' => $recentSubmissions,
            'availableProblems' => $availableProblems,
            'canManageSession' => $request->user()->isLecturer(),
        ]);
    }

    public function attachProblem(Request $request, LabSession $session): RedirectResponse
    {
        abort_unless($session->classroom->hasStaffAccess($request->user()), 403);

        $validated = $request->validate([
            'problem_id' => ['required', 'integer', 'exists:problems,id'],
        ]);

        if ($session->sessionProblems()->where('problem_id', $validated['problem_id'])->exists()) {
            return back()->with('error', 'That problem is already attached to this session.');
        }

        $problem = Problem::findOrFail($validated['problem_id']);
        $nextOrder = ((int) $session->sessionProblems()->max('order_index')) + 1;
        $usedLabels = $session->sessionProblems()->pluck('label')->all();
        $label = 'A';
        for ($i = 0; $i < 26; $i++) {
            $candidate = chr(65 + $i);
            if (! in_array($candidate, $usedLabels, true)) {
                $label = $candidate;
                break;
            }
        }

        $session->sessionProblems()->create([
            'problem_id' => $problem->id,
            'label' => $label,
            'order_index' => $nextOrder,
            'max_points' => max(1, $problem->totalPoints() ?: 100),
        ]);

        return back()->with('success', "Attached problem {$label}: {$problem->title}.");
    }

    public function detachProblem(Request $request, LabSession $session, Problem $problem): RedirectResponse
    {
        abort_unless($request->user()->isLecturer(), 403);

        $deleted = $session->sessionProblems()
            ->where('problem_id', $problem->id)
            ->delete();

        abort_unless($deleted > 0, 404);

        return back()->with('success', "Removed \"{$problem->title}\" from this session.");
    }

    public function rejudgeSubmission(Request $request, LabSession $session, Submission $submission): RedirectResponse
    {
        abort_unless($session->classroom->hasStaffAccess($request->user()), 403);
        abort_unless($submission->lab_session_id === $session->id, 404);

        $submission->update([
            'status' => 'queued',
            'verdict' => 'PENDING',
        ]);

        EvaluateSubmissionJob::dispatch($submission->id, $session->mode);

        return back()->with('success', "Rejudge queued for submission #{$submission->id}.");
    }

    public function exportGradebook(
        Request $request,
        LabSession $session,
        SessionGradebookExporter $exporter,
    ): HttpResponse {
        abort_unless($session->classroom->hasStaffAccess($request->user()), 403);

        $csv = $exporter->toCsv($session);
        $filename = 'gradebook-'.Str::slug($session->classroom->course->code.'-'.$session->classroom->name.'-'.$session->title).'.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}

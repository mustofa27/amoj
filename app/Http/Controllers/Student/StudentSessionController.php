<?php

namespace App\Http\Controllers\Student;

use App\Enums\FeedbackPolicy;
use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\LabSession;
use App\Services\Sessions\SessionAccessGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StudentSessionController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $enrolledClassrooms = $user->classrooms()
            ->wherePivot('role', 'student')
            ->with(['course:id,code,name', 'lecturer:id,name'])
            ->orderByDesc('class_enrollments.created_at')
            ->get();

        $classroomIds = $enrolledClassrooms->pluck('id');

        $sessions = LabSession::query()
            ->whereIn('classroom_id', $classroomIds)
            ->where('is_published', true)
            ->with(['classroom.course:id,code,name'])
            ->withCount('sessionProblems')
            ->orderByDesc('starts_at')
            ->get()
            ->map(function (LabSession $s) use ($user) {
                $checkedIn = $s->attendances()->where('user_id', $user->id)->exists();

                return [
                    'id' => $s->id,
                    'title' => $s->title,
                    'course_code' => $s->classroom->course->code,
                    'course_name' => $s->classroom->course->name,
                    'class_name' => $s->classroom->name,
                    'mode' => $s->mode->value,
                    'mode_label' => $s->mode->label(),
                    'starts_at' => $s->starts_at->toIso8601String(),
                    'ends_at' => $s->ends_at->toIso8601String(),
                    'starts_display' => $s->starts_at->format('M d, H:i'),
                    'ends_display' => $s->ends_at->format('M d, H:i'),
                    'status' => $s->isUpcoming() ? 'upcoming' : ($s->isEnded() ? 'ended' : 'active'),
                    'requires_pin' => $s->requiresPin(),
                    'checked_in' => $checkedIn,
                    'problems_count' => $s->session_problems_count,
                ];
            });

        return Inertia::render('Student/Sessions/Index', [
            'enrolledClasses' => $enrolledClassrooms->map(fn (Classroom $c) => [
                'id' => $c->id,
                'course_code' => $c->course->code,
                'course_name' => $c->course->name,
                'name' => $c->name,
                'semester' => $c->semester,
                'lecturer_name' => $c->lecturer->name,
            ])->values(),
            'sessions' => $sessions,
        ]);
    }

    public function joinClass(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'join_code' => ['required', 'string', 'max:16'],
        ]);

        $code = strtoupper(trim($validated['join_code']));

        $classroom = Classroom::query()
            ->with('course:id,code,name')
            ->where('join_code', $code)
            ->where('is_active', true)
            ->first();

        if (! $classroom) {
            throw ValidationException::withMessages([
                'join_code' => 'Invalid or inactive class join code. Double-check with your lecturer.',
            ]);
        }

        $user = $request->user();

        if ($classroom->hasStudent($user)) {
            return redirect()
                ->route('student.sessions.index')
                ->with('success', "You are already enrolled in {$classroom->course->code} — {$classroom->name}.");
        }

        $classroom->members()->syncWithoutDetaching([
            $user->id => ['role' => 'student'],
        ]);

        return redirect()
            ->route('student.sessions.index')
            ->with('success', "Successfully joined {$classroom->course->code} — {$classroom->course->name} ({$classroom->name}).");
    }

    public function showCheckIn(Request $request, LabSession $session, SessionAccessGuard $guard): Response|RedirectResponse
    {
        abort_unless($guard->canStudentViewSession($request->user(), $session), 403);

        if (! $guard->requiresPinCheckIn($request->user(), $session)) {
            return redirect()->route('student.sessions.show', $session);
        }

        return Inertia::render('Student/Sessions/CheckIn', [
            'session' => [
                'id' => $session->id,
                'title' => $session->title,
                'mode_label' => $session->mode->label(),
                'course_label' => "{$session->classroom->course->code} · {$session->classroom->name}",
                'ends_at' => $session->ends_at->format('M d, Y H:i'),
            ],
        ]);
    }

    public function storeCheckIn(Request $request, LabSession $session, SessionAccessGuard $guard): RedirectResponse
    {
        abort_unless($guard->canStudentViewSession($request->user(), $session), 403);

        if (! $guard->ipMatchesCidrs($request->ip(), $session->allowed_ip_cidrs)) {
            return back()->withErrors(['pin' => 'Your network IP is not within the allowed campus lab range.']);
        }

        if ($session->isUpcoming()) {
            return back()->withErrors(['pin' => 'This session has not started yet.']);
        }

        $validated = $request->validate([
            'pin' => ['required', 'string', 'max:24'],
        ]);

        if (! hash_equals((string) $session->join_pin, trim($validated['pin']))) {
            return back()->withErrors(['pin' => 'Incorrect session PIN. Check the whiteboard or ask your TA.']);
        }

        $session->attendances()->updateOrCreate(
            ['user_id' => $request->user()->id],
            [
                'checked_in_at' => now(),
                'ip_address' => $request->ip(),
                'status' => now()->greaterThan($session->starts_at->copy()->addMinutes(15)) ? 'late' : 'present',
            ]
        );

        return redirect()
            ->route('student.sessions.show', $session)
            ->with('success', 'Attendance recorded. Good luck!');
    }

    public function show(Request $request, LabSession $session, SessionAccessGuard $guard): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($guard->canStudentViewSession($user, $session), 403);

        if (! $guard->ipMatchesCidrs($request->ip(), $session->allowed_ip_cidrs)) {
            abort(403, 'Access denied: your network IP is outside the allowed campus lab range.');
        }

        if ($guard->requiresPinCheckIn($user, $session)) {
            return redirect()->route('student.sessions.checkin', $session);
        }

        // Auto-record lab attendance on entry when no PIN is required and session is active
        if (! $session->requiresPin() && $session->isActiveNow()) {
            $session->attendances()->firstOrCreate(
                ['user_id' => $user->id],
                [
                    'checked_in_at' => now(),
                    'ip_address' => $request->ip(),
                    'status' => 'present',
                ]
            );
        }

        $session->load(['classroom.course:id,code,name', 'sessionProblems.problem:id,slug,title,difficulty,time_limit_ms,memory_limit_kb']);

        $hideScores = ! $session->isEnded() && in_array($session->feedback_policy, [
            FeedbackPolicy::SampleOnly,
            FeedbackPolicy::Deferred,
        ], true);

        $bestScores = $session->computeBestScoresByUser()[$user->id] ?? [];

        return Inertia::render('Student/Sessions/Show', [
            'session' => [
                'id' => $session->id,
                'title' => $session->title,
                'description' => $session->description,
                'course_label' => "{$session->classroom->course->code} · {$session->classroom->name}",
                'mode' => $session->mode->value,
                'mode_label' => $session->mode->label(),
                'starts_at' => $session->starts_at->toIso8601String(),
                'ends_at' => $session->ends_at->toIso8601String(),
                'is_upcoming' => $session->isUpcoming(),
                'is_ended' => $session->isEnded(),
                'feedback_policy_label' => $session->feedback_policy->label(),
                'allow_custom_run' => $session->allow_custom_run,
                'problems' => $session->sessionProblems->map(function ($sp) use ($bestScores, $hideScores) {
                    $cell = $bestScores[$sp->problem_id] ?? null;

                    return [
                        'id' => $sp->problem_id,
                        'label' => $sp->label,
                        'title' => $sp->problem->title,
                        'difficulty' => $sp->problem->difficulty->label(),
                        'max_points' => $sp->max_points,
                        'time_limit_ms' => $sp->problem->time_limit_ms,
                        'memory_limit_kb' => $sp->problem->memory_limit_kb,
                        'best_score' => $hideScores ? null : ($cell['score'] ?? null),
                        'best_verdict' => $hideScores ? ($cell ? 'SUBMITTED' : null) : ($cell['verdict'] ?? null),
                        'attempts' => $cell['attempts'] ?? 0,
                    ];
                }),
            ],
        ]);
    }
}

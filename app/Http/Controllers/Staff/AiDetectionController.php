<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\AiDetectionReport;
use App\Models\LabSession;
use App\Services\AiDetection\AiUsageAnalyzer;
use App\Services\AiDetection\SessionAiScanner;
use App\Services\AiDetection\SubmissionAiReporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AiDetectionController extends Controller
{
    public function index(Request $request, LabSession $session): Response
    {
        abort_unless($session->classroom->hasStaffAccess($request->user()), 403);

        $session->load(['classroom.course:id,code,name', 'sessionProblems.problem:id,title']);
        $labels = $session->sessionProblems->pluck('label', 'problem_id');

        // One row per student and problem: a confirmed attempt first, otherwise the highest score.
        $rows = AiDetectionReport::query()
            ->whereHas('submission', fn ($q) => $q->where('lab_session_id', $session->id))
            ->with([
                'submission:id,user_id,problem_id,verdict,total_score,submitted_at',
                'submission.user:id,nim,name',
                'submission.problem:id,title',
            ])
            ->get(['id', 'submission_id', 'score', 'level', 'signals', 'review_status'])
            ->groupBy(fn (AiDetectionReport $r) => $r->submission->user_id.':'.$r->submission->problem_id)
            ->map(function ($attempts) use ($labels) {
                /** @var AiDetectionReport $top */
                $top = $attempts->sortBy([
                    fn ($a, $b) => ($b->review_status === 'confirmed') <=> ($a->review_status === 'confirmed'),
                    fn ($a, $b) => $b->score <=> $a->score,
                    fn ($a, $b) => $a->id <=> $b->id,
                ])->first();

                return [
                    'id' => $top->id,
                    'submission_id' => $top->submission_id,
                    'student_name' => $top->submission->user->name,
                    'student_nim' => $top->submission->user->nim,
                    'problem_label' => $labels[$top->submission->problem_id] ?? null,
                    'problem_title' => $top->submission->problem->title,
                    'verdict' => $top->submission->verdict,
                    'total_score' => $top->submission->total_score,
                    'attempts' => $attempts->count(),
                    'score' => $top->score,
                    'level' => $top->level,
                    'signals' => array_column(
                        array_filter($top->signals, fn ($s) => $s['points'] > 0),
                        'label',
                    ),
                    'review_status' => $top->review_status,
                ];
            })
            ->sortByDesc('score')
            ->values();

        return Inertia::render('Staff/AiDetection/Index', [
            'session' => [
                'id' => $session->id,
                'title' => $session->title,
                'classroom_label' => "{$session->classroom->course->code} · {$session->classroom->name}",
            ],
            'enabled' => (bool) config('ai_detection.enabled'),
            'rows' => $rows,
        ]);
    }

    public function scan(Request $request, LabSession $session, SessionAiScanner $scanner): RedirectResponse
    {
        abort_unless($session->classroom->hasStaffAccess($request->user()), 403);

        $count = $scanner->scan($session);

        return back()->with('success', "Checked {$count} submission(s).");
    }

    public function show(
        Request $request,
        LabSession $session,
        AiDetectionReport $report,
        AiUsageAnalyzer $analyzer,
    ): Response {
        $this->authorizeReport($request, $session, $report);

        $report->load(['submission.user:id,nim,name', 'submission.problem', 'submission.language', 'reviewer:id,name']);
        $submission = $report->submission;

        $attempts = AiDetectionReport::query()
            ->whereHas('submission', fn ($q) => $q
                ->where('lab_session_id', $session->id)
                ->where('user_id', $submission->user_id)
                ->where('problem_id', $submission->problem_id))
            ->orderBy('submission_id')
            ->get(['id', 'submission_id', 'score', 'level', 'review_status']);

        return Inertia::render('Staff/AiDetection/Show', [
            'session' => ['id' => $session->id, 'title' => $session->title],
            'report' => [
                'id' => $report->id,
                'score' => $report->score,
                'level' => $report->level,
                'signals' => $report->signals,
                'telemetry' => $report->telemetry,
                'external_lines' => $analyzer->externalLineNumbers(
                    $submission->source_code,
                    $report->telemetry,
                    SubmissionAiReporter::knownTexts($submission),
                ),
                'review_status' => $report->review_status,
                'reviewer_notes' => $report->reviewer_notes ?? '',
                'reviewer_name' => $report->reviewer?->name,
                'reviewed_at' => $report->reviewed_at?->toDateTimeString(),
            ],
            'submission' => [
                'id' => $submission->id,
                'student_name' => $submission->user->name,
                'student_nim' => $submission->user->nim,
                'problem_title' => $submission->problem->title,
                'language' => $submission->language->name,
                'verdict' => $submission->verdict,
                'total_score' => $submission->total_score,
                'submitted_at' => $submission->submitted_at->toDateTimeString(),
                'source_code' => $submission->source_code,
            ],
            'attempts' => $attempts,
        ]);
    }

    public function review(Request $request, LabSession $session, AiDetectionReport $report): RedirectResponse
    {
        $this->authorizeReport($request, $session, $report);

        $validated = $request->validate([
            'review_status' => ['required', 'in:unreviewed,cleared,flagged,confirmed'],
            'reviewer_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $report->update([
            'review_status' => $validated['review_status'],
            'reviewer_notes' => $validated['reviewer_notes'] ?? null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return back()->with('success', "Submission #{$report->submission_id} marked as \"{$validated['review_status']}\".");
    }

    private function authorizeReport(Request $request, LabSession $session, AiDetectionReport $report): void
    {
        abort_unless($session->classroom->hasStaffAccess($request->user()), 403);
        abort_unless($report->submission->lab_session_id === $session->id, 404);
    }
}

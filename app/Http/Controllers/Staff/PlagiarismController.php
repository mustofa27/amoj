<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Jobs\RunPlagiarismScanJob;
use App\Models\LabSession;
use App\Models\PlagiarismPair;
use App\Models\PlagiarismRun;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PlagiarismController extends Controller
{
    public function index(Request $request, LabSession $session): Response
    {
        abort_unless($session->classroom->hasStaffAccess($request->user()), 403);

        $session->load(['classroom.course:id,code,name', 'sessionProblems.problem:id,title']);

        $runs = PlagiarismRun::query()
            ->where('lab_session_id', $session->id)
            ->with(['problem:id,title', 'triggeredBy:id,name'])
            ->latest('created_at')
            ->limit(25)
            ->get();

        $selectedRunId = $request->integer('run');
        $activeRun = $selectedRunId
            ? $runs->firstWhere('id', $selectedRunId)
            : $runs->first();

        $pairs = [];
        if ($activeRun) {
            $activeRun->load([
                'pairs.submissionA.user:id,nim,name',
                'pairs.submissionB.user:id,nim,name',
                'pairs.reviewer:id,name',
            ]);

            $pairs = $activeRun->pairs->map(fn (PlagiarismPair $pair) => [
                'id' => $pair->id,
                'similarity_percent' => round($pair->similarity_score * 100, 1),
                'similarity_score' => $pair->similarity_score,
                'longest_fragment' => $pair->longest_fragment,
                'total_overlap' => $pair->total_overlap,
                'fragments_count' => count($pair->matched_fragments ?? []),
                'review_status' => $pair->review_status,
                'reviewer_name' => $pair->reviewer?->name,
                'reviewer_notes' => $pair->reviewer_notes,
                'student_a' => [
                    'submission_id' => $pair->submission_a_id,
                    'nim' => $pair->submissionA->user->nim,
                    'name' => $pair->submissionA->user->name,
                    'score' => $pair->submissionA->total_score,
                ],
                'student_b' => [
                    'submission_id' => $pair->submission_b_id,
                    'nim' => $pair->submissionB->user->nim,
                    'name' => $pair->submissionB->user->name,
                    'score' => $pair->submissionB->total_score,
                ],
            ])->values();
        }

        return Inertia::render('Staff/Plagiarism/Index', [
            'session' => [
                'id' => $session->id,
                'title' => $session->title,
                'classroom_label' => "{$session->classroom->course->code} · {$session->classroom->name}",
                'problems' => $session->sessionProblems->map(fn ($sp) => [
                    'id' => $sp->problem_id,
                    'label' => $sp->label,
                    'title' => $sp->problem->title,
                ]),
            ],
            'driver' => config('plagiarism.driver', 'token'),
            'runs' => $runs->map(fn (PlagiarismRun $r) => [
                'id' => $r->id,
                'problem_id' => $r->problem_id,
                'problem_title' => $r->problem->title,
                'engine' => $r->engine,
                'status' => $r->status,
                'threshold_percent' => round($r->min_similarity_threshold * 100),
                'submissions_analyzed' => $r->submissions_analyzed,
                'flagged_pairs_count' => $r->flagged_pairs_count,
                'triggered_by' => $r->triggeredBy?->name,
                'created_human' => $r->created_at?->diffForHumans(),
            ]),
            'activeRun' => $activeRun ? [
                'id' => $activeRun->id,
                'problem_title' => $activeRun->problem->title,
                'engine' => $activeRun->engine,
                'status' => $activeRun->status,
                'threshold_percent' => round($activeRun->min_similarity_threshold * 100),
                'submissions_analyzed' => $activeRun->submissions_analyzed,
                'flagged_pairs_count' => $activeRun->flagged_pairs_count,
                'summary' => $activeRun->summary_json ?? [],
                'completed_at' => $activeRun->completed_at?->toDateTimeString(),
            ] : null,
            'pairs' => $pairs,
        ]);
    }

    public function run(Request $request, LabSession $session): RedirectResponse
    {
        abort_unless($session->classroom->hasStaffAccess($request->user()), 403);

        $validated = $request->validate([
            'problem_id' => ['required', 'integer', 'exists:problems,id'],
            'threshold_percent' => ['required', 'integer', 'min:30', 'max:99'],
        ]);

        abort_unless(
            $session->sessionProblems()->where('problem_id', $validated['problem_id'])->exists(),
            422,
            'Selected problem is not part of this session.'
        );

        $run = PlagiarismRun::create([
            'lab_session_id' => $session->id,
            'problem_id' => $validated['problem_id'],
            'triggered_by' => $request->user()->id,
            'engine' => (string) config('plagiarism.driver', 'token'),
            'status' => 'queued',
            'min_similarity_threshold' => round($validated['threshold_percent'] / 100, 3),
        ]);

        RunPlagiarismScanJob::dispatch($run->id);

        return redirect()
            ->route('staff.sessions.plagiarism.index', ['session' => $session->id, 'run' => $run->id])
            ->with('success', 'Plagiarism analysis completed.');
    }

    public function compare(Request $request, LabSession $session, PlagiarismPair $pair): Response
    {
        abort_unless($session->classroom->hasStaffAccess($request->user()), 403);
        abort_unless($pair->run->lab_session_id === $session->id, 404);

        $pair->load([
            'run.problem:id,title,starter_code',
            'submissionA.user:id,nim,name,email',
            'submissionA.language:id,name',
            'submissionB.user:id,nim,name,email',
            'submissionB.language:id,name',
            'reviewer:id,name',
        ]);

        return Inertia::render('Staff/Plagiarism/Compare', [
            'session' => [
                'id' => $session->id,
                'title' => $session->title,
            ],
            'pair' => [
                'id' => $pair->id,
                'run_id' => $pair->plagiarism_run_id,
                'problem_title' => $pair->run->problem->title,
                'engine' => $pair->run->engine,
                'similarity_percent' => round($pair->similarity_score * 100, 1),
                'longest_fragment' => $pair->longest_fragment,
                'total_overlap' => $pair->total_overlap,
                'matched_fragments' => $pair->matched_fragments ?? [],
                'review_status' => $pair->review_status,
                'reviewer_notes' => $pair->reviewer_notes ?? '',
                'reviewer_name' => $pair->reviewer?->name,
                'reviewed_at' => $pair->reviewed_at?->toDateTimeString(),
                'submission_a' => [
                    'id' => $pair->submissionA->id,
                    'nim' => $pair->submissionA->user->nim,
                    'name' => $pair->submissionA->user->name,
                    'language' => $pair->submissionA->language->name,
                    'verdict' => $pair->submissionA->verdict,
                    'score' => $pair->submissionA->total_score,
                    'submitted_at' => $pair->submissionA->submitted_at->toDateTimeString(),
                    'source_code' => $pair->submissionA->source_code,
                ],
                'submission_b' => [
                    'id' => $pair->submissionB->id,
                    'nim' => $pair->submissionB->user->nim,
                    'name' => $pair->submissionB->user->name,
                    'language' => $pair->submissionB->language->name,
                    'verdict' => $pair->submissionB->verdict,
                    'score' => $pair->submissionB->total_score,
                    'submitted_at' => $pair->submissionB->submitted_at->toDateTimeString(),
                    'source_code' => $pair->submissionB->source_code,
                ],
            ],
        ]);
    }

    public function review(Request $request, LabSession $session, PlagiarismPair $pair): RedirectResponse
    {
        abort_unless($session->classroom->hasStaffAccess($request->user()), 403);
        abort_unless($pair->run->lab_session_id === $session->id, 404);

        $validated = $request->validate([
            'review_status' => ['required', 'in:unreviewed,cleared,flagged,confirmed'],
            'reviewer_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $pair->update([
            'review_status' => $validated['review_status'],
            'reviewer_notes' => $validated['reviewer_notes'] ?? null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return back()->with('success', "Pair marked as \"{$validated['review_status']}\".");
    }
}

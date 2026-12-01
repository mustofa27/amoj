<?php

namespace App\Services\Sessions;

use App\Enums\FeedbackPolicy;
use App\Models\LabSession;
use App\Models\Submission;

class SubmissionVisibilitySerializer
{
    /**
     * Serialize a submission for a student, enforcing session feedback_policy until the session ends.
     *
     * @return array<string, mixed>
     */
    public function serializeForStudent(Submission $submission, LabSession $session): array
    {
        $submission->loadMissing(['language:id,name,slug', 'subtaskResults.subtask:id,name,points,is_sample']);

        $policy = $session->feedback_policy;
        $revealFull = $session->isEnded() || $policy === FeedbackPolicy::Full;

        $base = [
            'id' => $submission->id,
            'problem_id' => $submission->problem_id,
            'language_name' => $submission->language?->name,
            'status' => $submission->status,
            'submitted_at' => $submission->submitted_at?->toIso8601String(),
            'submitted_human' => $submission->submitted_at?->diffForHumans(),
        ];

        // While exam is active with Deferred policy: hide everything except submission receipt
        if (! $revealFull && $policy === FeedbackPolicy::Deferred) {
            return [
                ...$base,
                'verdict' => $submission->status === 'completed' ? 'SUBMITTED' : 'PENDING',
                'total_score' => null,
                'max_time_ms' => null,
                'max_memory_kb' => null,
                'compile_output' => null,
                'subtasks' => [],
                'feedback_restricted' => true,
            ];
        }

        // SampleOnly policy while exam is active: show CE and Sample subtask results only
        if (! $revealFull && $policy === FeedbackPolicy::SampleOnly) {
            $sampleResults = $submission->subtaskResults
                ->filter(fn ($r) => (bool) $r->subtask?->is_sample)
                ->values()
                ->map(fn ($r) => [
                    'subtask_id' => $r->subtask_id,
                    'name' => $r->subtask?->name ?? 'Sample',
                    'points' => 0,
                    'earned_points' => 0,
                    'is_sample' => true,
                    'verdict' => $r->verdict,
                    'max_time_ms' => $r->max_time_ms,
                    'max_memory_kb' => $r->max_memory_kb,
                    'cases' => $r->case_results ?? [],
                ]);

            $displayVerdict = $submission->verdict === 'CE'
                ? 'CE'
                : ($submission->status === 'completed' ? 'SUBMITTED' : 'PENDING');

            return [
                ...$base,
                'verdict' => $displayVerdict,
                'total_score' => null,
                'max_time_ms' => null,
                'max_memory_kb' => null,
                'compile_output' => $submission->verdict === 'CE' ? $submission->compile_output : null,
                'subtasks' => $sampleResults,
                'feedback_restricted' => true,
            ];
        }

        // SubtaskOnly or Full (or post-exam reveal)
        $includeCases = $revealFull;

        return [
            ...$base,
            'verdict' => $submission->verdict,
            'total_score' => $submission->total_score,
            'max_time_ms' => $submission->max_time_ms,
            'max_memory_kb' => $submission->max_memory_kb,
            'compile_output' => $submission->compile_output,
            'feedback_restricted' => ! $includeCases,
            'subtasks' => $submission->subtaskResults->map(fn ($r) => [
                'subtask_id' => $r->subtask_id,
                'name' => $r->subtask?->name ?? 'Subtask',
                'points' => (int) ($r->subtask?->points ?? 0),
                'earned_points' => $r->earned_points,
                'is_sample' => (bool) ($r->subtask?->is_sample ?? false),
                'verdict' => $r->verdict,
                'max_time_ms' => $r->max_time_ms,
                'max_memory_kb' => $r->max_memory_kb,
                'cases' => $includeCases ? ($r->case_results ?? []) : [],
            ])->values(),
        ];
    }
}

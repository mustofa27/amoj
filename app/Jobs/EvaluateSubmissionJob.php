<?php

namespace App\Jobs;

use App\Enums\SessionMode;
use App\Models\Submission;
use App\Services\Judging\SubmissionEvaluator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class EvaluateSubmissionJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 180;

    public function __construct(
        public readonly int $submissionId,
        SessionMode $mode = SessionMode::Lab,
    ) {
        $this->onQueue($mode === SessionMode::Exam ? 'judge-high' : 'judge-normal');
    }

    public function handle(SubmissionEvaluator $evaluator): void
    {
        $submission = Submission::find($this->submissionId);
        if (! $submission) {
            return;
        }

        try {
            $evaluator->evaluate($submission);
        } catch (Throwable $e) {
            $submission->forceFill([
                'status' => 'system_error',
                'verdict' => 'IE',
                'compile_output' => 'Judge sandbox error: '.$e->getMessage(),
                'judged_at' => now(),
            ])->save();
        }
    }
}

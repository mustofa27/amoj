<?php

namespace App\Jobs;

use App\Enums\ValidationStatus;
use App\Models\Problem;
use App\Services\Problems\ProblemValidator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ValidateProblemReferenceJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(
        public readonly int $problemId,
    ) {
        $this->onQueue('judge-validate');
    }

    public function handle(ProblemValidator $validator): void
    {
        $problem = Problem::find($this->problemId);
        if (! $problem) {
            return;
        }

        try {
            $validator->validate($problem);
        } catch (Throwable $e) {
            $problem->forceFill([
                'validation_status' => ValidationStatus::Failed,
                'validation_report' => [
                    'all_passed' => false,
                    'error_message' => $e->getMessage(),
                    'total_cases' => $problem->testCases()->count(),
                    'passed_cases' => 0,
                    'failed_cases' => 0,
                    'subtasks' => [],
                ],
                'last_validated_at' => now(),
            ])->save();
        }
    }
}

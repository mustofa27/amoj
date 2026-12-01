<?php

namespace App\Services\Judging;

use App\Models\Submission;
use App\Models\TestCase;
use App\Services\Judge0\CodeRunnerInterface;
use App\Services\Judge0\Judge0Client;
use App\Services\Judge0\Judge0Result;
use RuntimeException;

class SubmissionEvaluator
{
    private const SUBTASK_BATCH_CHUNK = 10;

    public function __construct(
        private readonly CodeRunnerInterface $judge0,
    ) {}

    public function evaluate(Submission $submission): Submission
    {
        $submission->load(['language', 'problem.subtasks.testCases']);

        $submission->forceFill([
            'status' => 'judging',
            'verdict' => 'PENDING',
        ])->save();

        // Clear any prior results on rejudge
        $submission->subtaskResults()->delete();

        $language = $submission->language;
        $problem = $submission->problem;
        $subtasks = $problem->subtasks;

        $totalScore = 0;
        $maxPossiblePoints = (int) $subtasks->where('is_sample', false)->sum('points');
        $overallMaxTimeMs = 0;
        $overallMaxMemoryKb = 0;
        $compileErrorOutput = null;
        $firstNonAcVerdict = null;
        $compiledSuccessfully = true;

        foreach ($subtasks as $subtask) {
            $cases = $subtask->testCases;
            $effectiveTimeMs = $subtask->effectiveTimeLimitMs();
            $effectiveMemoryKb = $subtask->effectiveMemoryLimitKb();

            if ($cases->isEmpty()) {
                $submission->subtaskResults()->create([
                    'subtask_id' => $subtask->id,
                    'verdict' => 'AC',
                    'earned_points' => $subtask->is_sample ? 0 : $subtask->points,
                    'max_time_ms' => 0,
                    'max_memory_kb' => 0,
                    'case_results' => [],
                ]);
                if (! $subtask->is_sample) {
                    $totalScore += $subtask->points;
                }

                continue;
            }

            $subtaskPassed = true;
            $subtaskVerdict = 'AC';
            $subtaskMaxTimeMs = 0;
            $subtaskMaxMemoryKb = 0;
            $caseResults = [];

            foreach ($cases->chunk(self::SUBTASK_BATCH_CHUNK) as $chunk) {
                $chunkList = $chunk->values();

                $payload = $chunkList->map(static function (TestCase $tc) use ($language, $submission, $effectiveTimeMs, $effectiveMemoryKb): array {
                    return [
                        'language_id' => $language->judge0_id,
                        'source_code' => $submission->source_code,
                        'stdin' => $tc->readInput(),
                        'cpu_time_limit' => max(0.5, round($effectiveTimeMs / 1000, 3)),
                        'memory_limit' => $effectiveMemoryKb,
                        'compiler_options' => $language->compiler_flags,
                    ];
                })->all();

                $tokens = $this->judge0->submitBatch($payload);
                $results = $this->pollBatchUntilComplete($tokens);

                foreach ($chunkList as $index => $testCase) {
                    $result = $results[$index] ?? null;
                    if (! $result) {
                        throw new RuntimeException("Missing Judge0 response for test case {$testCase->name}.");
                    }

                    $caseVerdict = $this->evaluateCaseVerdict(
                        result: $result,
                        expectedOutput: $testCase->readExpectedOutput(),
                        timeLimitMs: $effectiveTimeMs,
                        memoryLimitKb: $effectiveMemoryKb,
                    );

                    $timeMs = $result->timeMs ?? 0;
                    $memoryKb = $result->memoryKb ?? 0;

                    $subtaskMaxTimeMs = max($subtaskMaxTimeMs, $timeMs);
                    $subtaskMaxMemoryKb = max($subtaskMaxMemoryKb, $memoryKb);
                    $overallMaxTimeMs = max($overallMaxTimeMs, $timeMs);
                    $overallMaxMemoryKb = max($overallMaxMemoryKb, $memoryKb);

                    $caseResults[] = [
                        'name' => $testCase->name,
                        'verdict' => $caseVerdict,
                        'time_ms' => $timeMs,
                        'memory_kb' => $memoryKb,
                    ];

                    if ($caseVerdict === 'CE') {
                        $compiledSuccessfully = false;
                        $compileErrorOutput = $result->compileOutput ?: $result->stderr ?: 'Compilation failed.';
                        $subtaskPassed = false;
                        $subtaskVerdict = 'CE';
                        break;
                    }

                    if ($caseVerdict !== 'AC' && $subtaskPassed) {
                        $subtaskPassed = false;
                        $subtaskVerdict = $caseVerdict;
                    }
                }

                // Short-circuit remaining chunks in this subtask once failed (or on CE)
                if (! $subtaskPassed || ! $compiledSuccessfully) {
                    break;
                }
            }

            if (! $compiledSuccessfully) {
                // Halt judging immediately on Compilation Error — skip remaining subtasks
                $submission->subtaskResults()->create([
                    'subtask_id' => $subtask->id,
                    'verdict' => 'CE',
                    'earned_points' => 0,
                    'max_time_ms' => $subtaskMaxTimeMs,
                    'max_memory_kb' => $subtaskMaxMemoryKb,
                    'case_results' => $caseResults,
                ]);
                break;
            }

            $earnedPoints = ($subtaskPassed && ! $subtask->is_sample) ? $subtask->points : 0;
            $totalScore += $earnedPoints;

            if (! $subtaskPassed && $firstNonAcVerdict === null) {
                $firstNonAcVerdict = $subtaskVerdict;
            }

            $submission->subtaskResults()->create([
                'subtask_id' => $subtask->id,
                'verdict' => $subtaskVerdict,
                'earned_points' => $earnedPoints,
                'max_time_ms' => $subtaskMaxTimeMs,
                'max_memory_kb' => $subtaskMaxMemoryKb,
                'case_results' => $caseResults,
            ]);
        }

        if (! $compiledSuccessfully) {
            $overallVerdict = 'CE';
            $totalScore = 0;
        } elseif ($firstNonAcVerdict === null) {
            $overallVerdict = 'AC';
        } elseif ($totalScore > 0 && $totalScore < $maxPossiblePoints) {
            $overallVerdict = 'PA';
        } else {
            $overallVerdict = $firstNonAcVerdict;
        }

        $submission->forceFill([
            'status' => 'completed',
            'verdict' => $overallVerdict,
            'total_score' => $totalScore,
            'max_time_ms' => $overallMaxTimeMs,
            'max_memory_kb' => $overallMaxMemoryKb,
            'compile_output' => $compileErrorOutput,
            'judged_at' => now(),
        ])->save();

        return $submission->fresh(['subtaskResults.subtask']);
    }

    /**
     * @param  array<int, string>  $tokens
     * @return array<int, Judge0Result>
     */
    private function pollBatchUntilComplete(array $tokens): array
    {
        $maxAttempts = max(1, (int) config('judge0.max_poll_attempts', 45));
        $intervalUs = max(50, (int) config('judge0.poll_interval_ms', 400)) * 1000;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $results = $this->judge0->fetchBatch($tokens);
            $hasPending = false;

            foreach ($results as $result) {
                if ($result->isPending()) {
                    $hasPending = true;
                    break;
                }
            }

            if (! $hasPending) {
                return $results;
            }

            if ($attempt < $maxAttempts) {
                usleep($intervalUs);
            }
        }

        throw new RuntimeException('Timed out while waiting for Judge0 submission batch.');
    }

    private function evaluateCaseVerdict(
        Judge0Result $result,
        string $expectedOutput,
        int $timeLimitMs,
        int $memoryLimitKb,
    ): string {
        if ($result->verdict !== 'AC') {
            return $result->verdict;
        }

        if ($result->timeMs !== null && $result->timeMs > $timeLimitMs) {
            return 'TLE';
        }

        if ($result->memoryKb !== null && $result->memoryKb > $memoryLimitKb) {
            return 'MLE';
        }

        return Judge0Client::outputsMatch($result->stdout, $expectedOutput) ? 'AC' : 'WA';
    }
}

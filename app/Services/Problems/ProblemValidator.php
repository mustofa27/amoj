<?php

namespace App\Services\Problems;

use App\Enums\ValidationStatus;
use App\Models\Problem;
use App\Models\Subtask;
use App\Models\TestCase;
use App\Services\Judge0\CodeRunnerInterface;
use App\Services\Judge0\Judge0Client;
use App\Services\Judge0\Judge0Result;
use InvalidArgumentException;
use RuntimeException;

class ProblemValidator
{
    private const BATCH_CHUNK_SIZE = 20;

    public function __construct(
        private readonly CodeRunnerInterface $judge0,
    ) {}

    /**
     * Run the problem's reference solution against EVERY test case across all subtasks (no short-circuiting).
     *
     * @return array<string, mixed>
     */
    public function validate(Problem $problem): array
    {
        $problem->load(['referenceLanguage', 'subtasks.testCases']);

        if (! $problem->referenceLanguage || trim((string) $problem->reference_code) === '') {
            throw new InvalidArgumentException('A reference language and reference source code are required before validating.');
        }

        $totalCases = $problem->subtasks->sum(static fn (Subtask $s): int => $s->testCases->count());
        if ($totalCases === 0) {
            throw new InvalidArgumentException('Add at least one test case before running reference validation.');
        }

        $problem->forceFill([
            'validation_status' => ValidationStatus::Running,
        ])->save();

        $language = $problem->referenceLanguage;
        $subtaskReports = [];
        $passedCases = 0;
        $failedCases = 0;
        $overallMaxTimeMs = 0;
        $overallMaxMemoryKb = 0;
        $firstCompileOutput = null;

        foreach ($problem->subtasks as $subtask) {
            $cases = $subtask->testCases;
            $effectiveTimeMs = $subtask->effectiveTimeLimitMs();
            $effectiveMemoryKb = $subtask->effectiveMemoryLimitKb();

            $subtaskCaseReports = [];
            $subtaskPassed = true;
            $subtaskMaxTimeMs = 0;
            $subtaskMaxMemoryKb = 0;
            $subtaskVerdict = 'AC';

            foreach ($cases->chunk(self::BATCH_CHUNK_SIZE) as $chunk) {
                $chunkList = $chunk->values();
                $batchPayload = $chunkList->map(static function (TestCase $tc) use ($language, $problem, $effectiveTimeMs, $effectiveMemoryKb): array {
                    return [
                        'language_id' => $language->judge0_id,
                        'source_code' => (string) $problem->reference_code,
                        'stdin' => $tc->readInput(),
                        'cpu_time_limit' => max(0.5, round($effectiveTimeMs / 1000, 3)),
                        'memory_limit' => $effectiveMemoryKb,
                        'compiler_options' => $language->compiler_flags,
                    ];
                })->all();

                $tokens = $this->judge0->submitBatch($batchPayload);
                $results = $this->pollBatchUntilComplete($tokens);

                foreach ($chunkList as $index => $testCase) {
                    $result = $results[$index] ?? null;
                    if (! $result) {
                        throw new RuntimeException("Missing Judge0 result for test case '{$testCase->name}'.");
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

                    if ($result->compileOutput && $firstCompileOutput === null) {
                        $firstCompileOutput = $result->compileOutput;
                    }

                    if ($caseVerdict === 'AC') {
                        $passedCases++;
                    } else {
                        $failedCases++;
                        if ($subtaskPassed) {
                            $subtaskVerdict = $caseVerdict;
                            $subtaskPassed = false;
                        }
                    }

                    $subtaskCaseReports[] = [
                        'test_case_id' => $testCase->id,
                        'name' => $testCase->name,
                        'verdict' => $caseVerdict,
                        'time_ms' => $timeMs,
                        'memory_kb' => $memoryKb,
                        'status_description' => $result->statusDescription,
                    ];
                }
            }

            $subtaskReports[] = [
                'subtask_id' => $subtask->id,
                'name' => $subtask->name,
                'points' => $subtask->points,
                'is_sample' => $subtask->is_sample,
                'verdict' => $cases->isEmpty() ? 'EMPTY' : $subtaskVerdict,
                'max_time_ms' => $subtaskMaxTimeMs,
                'max_memory_kb' => $subtaskMaxMemoryKb,
                'cases' => $subtaskCaseReports,
            ];
        }

        $allPassed = $failedCases === 0 && $passedCases === $totalCases;
        $safetyMargin = $overallMaxTimeMs > 0
            ? round($problem->time_limit_ms / $overallMaxTimeMs, 2)
            : null;

        $report = [
            'all_passed' => $allPassed,
            'language_name' => $language->name,
            'total_cases' => $totalCases,
            'passed_cases' => $passedCases,
            'failed_cases' => $failedCases,
            'max_time_ms' => $overallMaxTimeMs,
            'max_memory_kb' => $overallMaxMemoryKb,
            'time_limit_ms' => $problem->time_limit_ms,
            'safety_margin' => $safetyMargin,
            'compile_output' => $firstCompileOutput,
            'error_message' => null,
            'subtasks' => $subtaskReports,
        ];

        $problem->forceFill([
            'validation_status' => $allPassed ? ValidationStatus::Valid : ValidationStatus::Failed,
            'validation_report' => $report,
            'last_validated_at' => now(),
        ])->save();

        return $report;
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

        throw new RuntimeException('Timed out while waiting for Judge0 batch validation to finish.');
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

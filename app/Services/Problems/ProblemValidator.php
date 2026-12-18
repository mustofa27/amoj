<?php

namespace App\Services\Problems;

use App\Enums\ValidationStatus;
use App\Models\Language;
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
     * Run the problem's reference solution against EVERY test case across all subtasks (no short-circuiting)
     * and persist the validation status/report on the Problem record.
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
        $eval = $this->runEvaluation(
            problem: $problem,
            language: $language,
            sourceCode: (string) $problem->reference_code,
            fastFailOnCompileError: false,
        );

        $allPassed = $eval['failed_cases'] === 0 && $eval['passed_cases'] === $eval['total_cases'];
        $safetyMargin = $eval['max_time_ms'] > 0
            ? round($problem->time_limit_ms / $eval['max_time_ms'], 2)
            : null;

        $report = [
            'all_passed' => $allPassed,
            'language_name' => $language->name,
            'total_cases' => $eval['total_cases'],
            'passed_cases' => $eval['passed_cases'],
            'failed_cases' => $eval['failed_cases'],
            'max_time_ms' => $eval['max_time_ms'],
            'max_memory_kb' => $eval['max_memory_kb'],
            'time_limit_ms' => $problem->time_limit_ms,
            'safety_margin' => $safetyMargin,
            'compile_output' => $eval['compile_output'],
            'error_message' => null,
            'subtasks' => $eval['subtasks'],
        ];

        $problem->forceFill([
            'validation_status' => $allPassed ? ValidationStatus::Valid : ValidationStatus::Failed,
            'validation_report' => $report,
            'last_validated_at' => now(),
        ])->save();

        return $report;
    }

    /**
     * Evaluate an arbitrary solution by staff against all subtasks & test cases without modifying
     * the problem's stored reference solution, validation status, or student submissions table.
     *
     * @return array<string, mixed>
     */
    public function dryRun(Problem $problem, Language $language, string $sourceCode): array
    {
        $problem->load(['subtasks.testCases']);

        $totalCases = $problem->subtasks->sum(static fn (Subtask $s): int => $s->testCases->count());
        if ($totalCases === 0) {
            throw new InvalidArgumentException('Add at least one test case before testing against all cases.');
        }

        $eval = $this->runEvaluation(
            problem: $problem,
            language: $language,
            sourceCode: $sourceCode,
            fastFailOnCompileError: true,
        );

        return [
            'verdict' => $eval['verdict'],
            'language_name' => $language->name,
            'total_score' => $eval['total_score'],
            'max_points' => $eval['max_points'],
            'total_cases' => $eval['total_cases'],
            'passed_cases' => $eval['passed_cases'],
            'failed_cases' => $eval['failed_cases'],
            'max_time_ms' => $eval['max_time_ms'],
            'max_memory_kb' => $eval['max_memory_kb'],
            'compile_output' => $eval['compile_output'],
            'subtasks' => $eval['subtasks'],
        ];
    }

    /**
     * Shared subtask & test-case evaluation engine used by both reference validation and staff dry-runs.
     *
     * @return array{
     *     verdict: string,
     *     total_score: int,
     *     max_points: int,
     *     total_cases: int,
     *     passed_cases: int,
     *     failed_cases: int,
     *     max_time_ms: int,
     *     max_memory_kb: int,
     *     compile_output: string|null,
     *     subtasks: array<int, array<string, mixed>>
     * }
     */
    private function runEvaluation(
        Problem $problem,
        Language $language,
        string $sourceCode,
        bool $fastFailOnCompileError,
    ): array {
        $totalCases = $problem->subtasks->sum(static fn (Subtask $s): int => $s->testCases->count());
        $maxPossiblePoints = (int) $problem->subtasks->where('is_sample', false)->sum('points');

        $subtaskReports = [];
        $totalScore = 0;
        $passedCases = 0;
        $failedCases = 0;
        $overallMaxTimeMs = 0;
        $overallMaxMemoryKb = 0;
        $firstCompileOutput = null;
        $firstNonAcVerdict = null;
        $compiledSuccessfully = true;

        foreach ($problem->subtasks as $subtask) {
            $cases = $subtask->testCases;
            $effectiveTimeMs = $subtask->effectiveTimeLimitMs();
            $effectiveMemoryKb = $subtask->effectiveMemoryLimitKb();

            if ($cases->isEmpty()) {
                $earned = $subtask->is_sample ? 0 : $subtask->points;
                $totalScore += $earned;
                $subtaskReports[] = [
                    'subtask_id' => $subtask->id,
                    'name' => $subtask->name,
                    'points' => $subtask->points,
                    'earned_points' => $earned,
                    'is_sample' => $subtask->is_sample,
                    'verdict' => 'EMPTY',
                    'max_time_ms' => 0,
                    'max_memory_kb' => 0,
                    'cases' => [],
                ];

                continue;
            }

            $subtaskCaseReports = [];
            $subtaskPassed = true;
            $subtaskMaxTimeMs = 0;
            $subtaskMaxMemoryKb = 0;
            $subtaskVerdict = 'AC';

            foreach ($cases->chunk(self::BATCH_CHUNK_SIZE) as $chunk) {
                $chunkList = $chunk->values();
                $batchPayload = $chunkList->map(static function (TestCase $tc) use ($language, $sourceCode, $effectiveTimeMs, $effectiveMemoryKb): array {
                    return [
                        'language_id' => $language->judge0_id,
                        'source_code' => $sourceCode,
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

                    if ($caseVerdict === 'CE') {
                        $compiledSuccessfully = false;
                        if ($firstCompileOutput === null) {
                            $firstCompileOutput = $result->stderr ?: 'Compilation failed.';
                        }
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

                    if ($fastFailOnCompileError && ! $compiledSuccessfully) {
                        break;
                    }
                }

                if ($fastFailOnCompileError && ! $compiledSuccessfully) {
                    break;
                }
            }

            $earnedPoints = ($subtaskPassed && ! $subtask->is_sample && $compiledSuccessfully) ? $subtask->points : 0;
            $totalScore += $earnedPoints;

            if (! $subtaskPassed && $firstNonAcVerdict === null) {
                $firstNonAcVerdict = $subtaskVerdict;
            }

            $subtaskReports[] = [
                'subtask_id' => $subtask->id,
                'name' => $subtask->name,
                'points' => $subtask->points,
                'earned_points' => $earnedPoints,
                'is_sample' => $subtask->is_sample,
                'verdict' => $subtaskVerdict,
                'max_time_ms' => $subtaskMaxTimeMs,
                'max_memory_kb' => $subtaskMaxMemoryKb,
                'cases' => $subtaskCaseReports,
            ];

            if ($fastFailOnCompileError && ! $compiledSuccessfully) {
                break;
            }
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

        return [
            'verdict' => $overallVerdict,
            'total_score' => $totalScore,
            'max_points' => $maxPossiblePoints,
            'total_cases' => $totalCases,
            'passed_cases' => $passedCases,
            'failed_cases' => $failedCases,
            'max_time_ms' => $overallMaxTimeMs,
            'max_memory_kb' => $overallMaxMemoryKb,
            'compile_output' => $firstCompileOutput,
            'subtasks' => $subtaskReports,
        ];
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

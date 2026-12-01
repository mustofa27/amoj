<?php

namespace App\Services\Judge0;

interface CodeRunnerInterface
{
    /**
     * @return array<string, mixed>
     */
    public function about(): array;

    public function runSingle(
        int $languageId,
        string $sourceCode,
        string $stdin = '',
        ?float $cpuTimeLimit = 2.0,
        ?int $memoryLimitKb = 262144,
        ?string $compilerOptions = null,
    ): Judge0Result;

    /**
     * @param  array<int, array<string, mixed>>  $submissions
     * @return array<int, string>
     */
    public function submitBatch(array $submissions): array;

    /**
     * @param  array<int, string>  $tokens
     * @return array<int, Judge0Result>
     */
    public function fetchBatch(array $tokens): array;
}

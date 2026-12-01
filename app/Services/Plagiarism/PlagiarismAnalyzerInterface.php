<?php

namespace App\Services\Plagiarism;

interface PlagiarismAnalyzerInterface
{
    public function engineName(): string;

    /**
     * @param  array<int, array{submission_id: int, label: string, source_code: string}>  $submissions
     * @return array<int, array{
     *     submission_a_id: int,
     *     submission_b_id: int,
     *     similarity_score: float,
     *     longest_fragment: int,
     *     total_overlap: int,
     *     matched_fragments: array<int, array{a_start_line: int, a_end_line: int, b_start_line: int, b_end_line: int, token_count: int}>
     * }>
     */
    public function analyze(
        array $submissions,
        string $language = 'cpp',
        ?string $boilerplate = null,
        float $threshold = 0.60,
    ): array;
}

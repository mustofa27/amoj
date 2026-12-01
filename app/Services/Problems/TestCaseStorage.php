<?php

namespace App\Services\Problems;

use App\Models\Subtask;
use App\Models\TestCase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TestCaseStorage
{
    public function storeCase(
        Subtask $subtask,
        string $name,
        string $input,
        string $expectedOutput,
        ?int $orderIndex = null,
    ): TestCase {
        $safeName = trim((string) preg_replace('/[^A-Za-z0-9_\-]+/', '_', $name), '_');
        if ($safeName === '') {
            $safeName = 'case';
        }

        $uuid = Str::uuid()->toString();
        $baseDir = "testcases/problem_{$subtask->problem_id}/subtask_{$subtask->id}";
        $inputPath = "{$baseDir}/{$uuid}_{$safeName}.in";
        $outputPath = "{$baseDir}/{$uuid}_{$safeName}.out";

        $disk = Storage::disk('local');
        $disk->put($inputPath, $input);
        $disk->put($outputPath, $expectedOutput);

        $nextOrder = $orderIndex ?? (((int) $subtask->testCases()->max('order_index')) + 1);

        $testCase = $subtask->testCases()->create([
            'order_index' => $nextOrder,
            'name' => Str::limit($name, 100, ''),
            'input_path' => $inputPath,
            'expected_output_path' => $outputPath,
            'input_size_bytes' => strlen($input),
            'expected_output_size_bytes' => strlen($expectedOutput),
            'sha256_hash' => hash('sha256', $input."\0".$expectedOutput),
            'sample_input_preview' => $subtask->is_sample ? mb_substr($input, 0, 2000) : null,
            'sample_output_preview' => $subtask->is_sample ? mb_substr($expectedOutput, 0, 2000) : null,
        ]);

        $subtask->problem->markUnverified();

        return $testCase;
    }

    public function deleteCase(TestCase $testCase): void
    {
        $problem = $testCase->subtask->problem;
        $testCase->deleteStoredFiles();
        $testCase->delete();
        $problem->markUnverified();
    }

    public function deleteAllInSubtask(Subtask $subtask): void
    {
        foreach ($subtask->testCases as $testCase) {
            $testCase->deleteStoredFiles();
        }

        $subtask->testCases()->delete();
        $subtask->problem->markUnverified();
    }
}

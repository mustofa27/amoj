<?php

namespace App\Services\Problems;

use App\Models\Subtask;
use InvalidArgumentException;
use ZipArchive;

class TestCaseZipImporter
{
    private const MAX_CASES_PER_ZIP = 200;

    private const MAX_FILE_BYTES = 10 * 1024 * 1024; // 10 MB per test file

    public function __construct(
        private readonly TestCaseStorage $storage,
    ) {}

    /**
     * Import matching *.in and (*.out | *.ans) pairs from a ZIP archive into a subtask.
     *
     * @return array{imported_count: int, skipped_unmatched: array<int, string>}
     */
    public function importIntoSubtask(Subtask $subtask, string $zipFilePath, bool $replaceExisting = false): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipFilePath) !== true) {
            throw new InvalidArgumentException('Unable to open the uploaded ZIP archive.');
        }

        $inputs = [];
        $outputs = [];

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (! is_array($stat)) {
                    continue;
                }

                $entryName = str_replace('\\', '/', (string) $stat['name']);

                // Skip directories, macOS metadata, hidden files, and unsafe paths
                if (
                    str_ends_with($entryName, '/')
                    || str_starts_with($entryName, '__MACOSX/')
                    || str_contains($entryName, '/__MACOSX/')
                    || str_contains($entryName, '..')
                ) {
                    continue;
                }

                $baseName = basename($entryName);
                if ($baseName === '' || str_starts_with($baseName, '.')) {
                    continue;
                }

                if (($stat['size'] ?? 0) > self::MAX_FILE_BYTES) {
                    throw new InvalidArgumentException("File '{$baseName}' exceeds the 10 MB per-file test case limit.");
                }

                $extension = strtolower(pathinfo($baseName, PATHINFO_EXTENSION));
                $stem = pathinfo($baseName, PATHINFO_FILENAME);

                if ($stem === '') {
                    continue;
                }

                if ($extension === 'in') {
                    $inputs[$stem] = $i;
                } elseif ($extension === 'out' || $extension === 'ans') {
                    // Prefer .out if both .out and .ans exist for the same stem
                    if (! isset($outputs[$stem]) || $extension === 'out') {
                        $outputs[$stem] = $i;
                    }
                }
            }

            $matchedStems = array_values(array_intersect(array_keys($inputs), array_keys($outputs)));
            usort($matchedStems, static fn (string $a, string $b): int => strnatcasecmp($a, $b));

            if ($matchedStems === []) {
                throw new InvalidArgumentException('No matching .in and .out/.ans test case pairs were found in the ZIP archive.');
            }

            if (count($matchedStems) > self::MAX_CASES_PER_ZIP) {
                throw new InvalidArgumentException('ZIP archive contains too many test cases (max '.self::MAX_CASES_PER_ZIP.' per upload).');
            }

            if ($replaceExisting) {
                $this->storage->deleteAllInSubtask($subtask);
                $subtask->unsetRelation('testCases');
            }

            $startingOrder = ((int) $subtask->testCases()->max('order_index')) + 1;

            foreach ($matchedStems as $offset => $stem) {
                $inputContent = $zip->getFromIndex($inputs[$stem]);
                $outputContent = $zip->getFromIndex($outputs[$stem]);

                if ($inputContent === false || $outputContent === false) {
                    throw new InvalidArgumentException("Failed to extract test case '{$stem}' from the ZIP archive.");
                }

                $this->storage->storeCase(
                    subtask: $subtask,
                    name: $stem,
                    input: $inputContent,
                    expectedOutput: $outputContent,
                    orderIndex: $startingOrder + $offset,
                );
            }

            $allStems = array_unique(array_merge(array_keys($inputs), array_keys($outputs)));
            $skipped = array_values(array_diff($allStems, $matchedStems));
            usort($skipped, static fn (string $a, string $b): int => strnatcasecmp($a, $b));

            return [
                'imported_count' => count($matchedStems),
                'skipped_unmatched' => $skipped,
            ];
        } finally {
            $zip->close();
        }
    }
}

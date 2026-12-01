<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Problem;
use App\Models\Subtask;
use App\Models\TestCase;
use App\Services\Problems\TestCaseStorage;
use App\Services\Problems\TestCaseZipImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class TestCaseController extends Controller
{
    public function store(Request $request, Problem $problem, Subtask $subtask, TestCaseStorage $storage): RedirectResponse
    {
        Gate::authorize('update', $problem);
        abort_unless($subtask->problem_id === $problem->id, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'input' => ['nullable', 'string', 'max:1048576'],
            'expected_output' => ['required', 'string', 'max:1048576'],
        ]);

        $storage->storeCase(
            subtask: $subtask,
            name: $validated['name'],
            input: (string) ($validated['input'] ?? ''),
            expectedOutput: $validated['expected_output'],
        );

        return back()->with('success', "Test case \"{$validated['name']}\" added to {$subtask->name}.");
    }

    public function importZip(
        Request $request,
        Problem $problem,
        Subtask $subtask,
        TestCaseZipImporter $importer,
    ): RedirectResponse {
        Gate::authorize('update', $problem);
        abort_unless($subtask->problem_id === $problem->id, 404);

        $validated = $request->validate([
            'zip_file' => ['required', 'file', 'mimes:zip', 'max:32768'],
            'replace_existing' => ['boolean'],
        ]);

        try {
            $summary = $importer->importIntoSubtask(
                subtask: $subtask,
                zipFilePath: $request->file('zip_file')->getRealPath(),
                replaceExisting: (bool) ($validated['replace_existing'] ?? false),
            );
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        $message = "Imported {$summary['imported_count']} test case(s) into {$subtask->name}.";
        if ($summary['skipped_unmatched'] !== []) {
            $message .= ' Skipped unmatched files: '.implode(', ', array_slice($summary['skipped_unmatched'], 0, 5)).'.';
        }

        return back()->with('success', $message);
    }

    public function destroy(
        Problem $problem,
        Subtask $subtask,
        TestCase $testCase,
        TestCaseStorage $storage,
    ): RedirectResponse {
        Gate::authorize('update', $problem);
        abort_unless($subtask->problem_id === $problem->id && $testCase->subtask_id === $subtask->id, 404);

        $name = $testCase->name;
        $storage->deleteCase($testCase);

        return back()->with('success', "Test case \"{$name}\" deleted.");
    }
}

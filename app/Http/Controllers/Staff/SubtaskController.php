<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Problem;
use App\Models\Subtask;
use App\Services\Problems\TestCaseStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SubtaskController extends Controller
{
    public function store(Request $request, Problem $problem): RedirectResponse
    {
        Gate::authorize('update', $problem);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'points' => ['required', 'integer', 'min:0', 'max:1000'],
            'is_sample' => ['boolean'],
            'time_limit_ms' => ['nullable', 'integer', 'min:100', 'max:15000'],
            'memory_limit_kb' => ['nullable', 'integer', 'min:16384', 'max:524288'],
        ]);

        $nextOrder = ((int) $problem->subtasks()->max('order_index')) + 1;

        $problem->subtasks()->create([
            'order_index' => $nextOrder,
            'name' => $validated['name'],
            'points' => (bool) ($validated['is_sample'] ?? false) ? 0 : (int) $validated['points'],
            'is_sample' => (bool) ($validated['is_sample'] ?? false),
            'time_limit_ms' => $validated['time_limit_ms'] ?? null,
            'memory_limit_kb' => $validated['memory_limit_kb'] ?? null,
        ]);

        $problem->markUnverified();

        return back()->with('success', "Subtask \"{$validated['name']}\" added.");
    }

    public function update(Request $request, Problem $problem, Subtask $subtask): RedirectResponse
    {
        Gate::authorize('update', $problem);
        abort_unless($subtask->problem_id === $problem->id, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'points' => ['required', 'integer', 'min:0', 'max:1000'],
            'is_sample' => ['boolean'],
            'time_limit_ms' => ['nullable', 'integer', 'min:100', 'max:15000'],
            'memory_limit_kb' => ['nullable', 'integer', 'min:16384', 'max:524288'],
        ]);

        $isSample = (bool) ($validated['is_sample'] ?? false);

        $subtask->update([
            'name' => $validated['name'],
            'points' => $isSample ? 0 : (int) $validated['points'],
            'is_sample' => $isSample,
            'time_limit_ms' => $validated['time_limit_ms'] ?? null,
            'memory_limit_kb' => $validated['memory_limit_kb'] ?? null,
        ]);

        // Refresh or clear sample previews when sample flag changes
        foreach ($subtask->testCases as $testCase) {
            $testCase->update([
                'sample_input_preview' => $isSample ? mb_substr($testCase->readInput(), 0, 2000) : null,
                'sample_output_preview' => $isSample ? mb_substr($testCase->readExpectedOutput(), 0, 2000) : null,
            ]);
        }

        $problem->markUnverified();

        return back()->with('success', "Subtask \"{$subtask->name}\" updated.");
    }

    public function destroy(Problem $problem, Subtask $subtask, TestCaseStorage $storage): RedirectResponse
    {
        Gate::authorize('update', $problem);
        abort_unless($subtask->problem_id === $problem->id, 404);

        $name = $subtask->name;
        $storage->deleteAllInSubtask($subtask);
        $subtask->delete();

        return back()->with('success', "Subtask \"{$name}\" deleted.");
    }
}

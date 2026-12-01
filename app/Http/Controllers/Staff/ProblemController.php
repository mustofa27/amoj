<?php

namespace App\Http\Controllers\Staff;

use App\Enums\ProblemDifficulty;
use App\Enums\ValidationStatus;
use App\Http\Controllers\Controller;
use App\Jobs\ValidateProblemReferenceJob;
use App\Models\Language;
use App\Models\Problem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProblemController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Problem::class);

        $search = trim((string) $request->string('search'));
        $difficulty = $request->string('difficulty')->toString();
        $status = $request->string('status')->toString();

        $problems = Problem::query()
            ->with('author:id,name')
            ->withCount(['subtasks', 'testCases'])
            ->withSum('subtasks', 'points')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('title', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%");
                });
            })
            ->when(in_array($difficulty, ['basic', 'intermediate', 'advanced'], true), function ($query) use ($difficulty) {
                $query->where('difficulty', $difficulty);
            })
            ->when(in_array($status, ['unverified', 'running', 'valid', 'failed'], true), function ($query) use ($status) {
                $query->where('validation_status', $status);
            })
            ->latest('updated_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Problem $problem) => [
                'id' => $problem->id,
                'slug' => $problem->slug,
                'title' => $problem->title,
                'difficulty' => $problem->difficulty->value,
                'difficulty_label' => $problem->difficulty->label(),
                'topic_tags' => $problem->topic_tags ?? [],
                'time_limit_ms' => $problem->time_limit_ms,
                'memory_limit_kb' => $problem->memory_limit_kb,
                'validation_status' => $problem->validation_status->value,
                'validation_label' => $problem->validation_status->label(),
                'is_published' => $problem->is_published,
                'subtasks_count' => $problem->subtasks_count,
                'test_cases_count' => $problem->test_cases_count,
                'total_points' => (int) ($problem->subtasks_sum_points ?? 0),
                'author_name' => $problem->author?->name ?? 'Unknown',
                'updated_at' => $problem->updated_at?->diffForHumans(),
            ]);

        return Inertia::render('Staff/Problems/Index', [
            'problems' => $problems,
            'filters' => [
                'search' => $search,
                'difficulty' => $difficulty,
                'status' => $status,
            ],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Problem::class);

        return Inertia::render('Staff/Problems/Form', [
            'problem' => null,
            'languages' => Language::query()->active()->get(['id', 'name', 'slug', 'monaco_language', 'starter_template']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Problem::class);

        $validated = $this->validateProblemPayload($request);
        $slug = $this->resolveUniqueSlug(($validated['slug'] ?? '') !== '' ? $validated['slug'] : $validated['title']);

        $problem = Problem::create([
            ...$validated,
            'author_id' => $request->user()->id,
            'slug' => $slug,
            'topic_tags' => $this->parseTopicTags($request->input('topic_tags')),
            'validation_status' => ValidationStatus::Unverified,
            'is_published' => false,
        ]);

        // Scaffold starter Sample + Main subtask for immediate test case upload
        $problem->subtasks()->createMany([
            [
                'order_index' => 1,
                'name' => 'Sample Cases',
                'points' => 0,
                'is_sample' => true,
            ],
            [
                'order_index' => 2,
                'name' => 'Subtask 1 (Full Constraints)',
                'points' => 100,
                'is_sample' => false,
            ],
        ]);

        return redirect()
            ->route('staff.problems.show', $problem)
            ->with('success', "Problem \"{$problem->title}\" created. Add test cases and validate your reference solution.");
    }

    public function show(Problem $problem): Response
    {
        Gate::authorize('view', $problem);

        $problem->load([
            'author:id,name',
            'referenceLanguage:id,name,slug',
            'subtasks.testCases',
        ]);

        return Inertia::render('Staff/Problems/Show', [
            'problem' => [
                'id' => $problem->id,
                'slug' => $problem->slug,
                'title' => $problem->title,
                'statement_md' => $problem->statement_md,
                'input_format_md' => $problem->input_format_md,
                'output_format_md' => $problem->output_format_md,
                'constraints_md' => $problem->constraints_md,
                'difficulty' => $problem->difficulty->value,
                'difficulty_label' => $problem->difficulty->label(),
                'topic_tags' => $problem->topic_tags ?? [],
                'time_limit_ms' => $problem->time_limit_ms,
                'memory_limit_kb' => $problem->memory_limit_kb,
                'starter_code' => $problem->starter_code,
                'reference_language_id' => $problem->reference_language_id,
                'reference_language_name' => $problem->referenceLanguage?->name,
                'reference_code' => $problem->reference_code,
                'validation_status' => $problem->validation_status->value,
                'validation_label' => $problem->validation_status->label(),
                'validation_report' => $problem->validation_report,
                'last_validated_at' => $problem->last_validated_at?->toDateTimeString(),
                'is_published' => $problem->is_published,
                'author_name' => $problem->author?->name ?? 'Unknown',
                'total_points' => (int) $problem->subtasks->sum('points'),
                'subtasks' => $problem->subtasks->map(fn ($subtask) => [
                    'id' => $subtask->id,
                    'order_index' => $subtask->order_index,
                    'name' => $subtask->name,
                    'points' => $subtask->points,
                    'is_sample' => $subtask->is_sample,
                    'time_limit_ms' => $subtask->time_limit_ms,
                    'memory_limit_kb' => $subtask->memory_limit_kb,
                    'test_cases' => $subtask->testCases->map(fn ($tc) => [
                        'id' => $tc->id,
                        'order_index' => $tc->order_index,
                        'name' => $tc->name,
                        'input_size_bytes' => $tc->input_size_bytes,
                        'expected_output_size_bytes' => $tc->expected_output_size_bytes,
                        'sha256_hash' => substr($tc->sha256_hash, 0, 12),
                        'sample_input_preview' => $tc->sample_input_preview,
                        'sample_output_preview' => $tc->sample_output_preview,
                    ]),
                ]),
            ],
            'languages' => Language::query()->active()->get(['id', 'name', 'slug', 'monaco_language']),
            'canPublish' => Gate::allows('publish', $problem),
            'canDelete' => Gate::allows('delete', $problem),
        ]);
    }

    public function edit(Problem $problem): Response
    {
        Gate::authorize('update', $problem);

        return Inertia::render('Staff/Problems/Form', [
            'problem' => [
                'id' => $problem->id,
                'slug' => $problem->slug,
                'title' => $problem->title,
                'statement_md' => $problem->statement_md,
                'input_format_md' => $problem->input_format_md ?? '',
                'output_format_md' => $problem->output_format_md ?? '',
                'constraints_md' => $problem->constraints_md ?? '',
                'difficulty' => $problem->difficulty->value,
                'topic_tags' => $problem->topic_tags ?? [],
                'time_limit_ms' => $problem->time_limit_ms,
                'memory_limit_kb' => $problem->memory_limit_kb,
                'starter_code' => $problem->starter_code ?? '',
                'reference_language_id' => $problem->reference_language_id,
                'reference_code' => $problem->reference_code ?? '',
            ],
            'languages' => Language::query()->active()->get(['id', 'name', 'slug', 'monaco_language', 'starter_template']),
        ]);
    }

    public function update(Request $request, Problem $problem): RedirectResponse
    {
        Gate::authorize('update', $problem);

        $validated = $this->validateProblemPayload($request, $problem);
        $slug = $this->resolveUniqueSlug(($validated['slug'] ?? '') !== '' ? $validated['slug'] : $validated['title'], $problem->id);

        $executionRelevantChanged =
            (int) $validated['time_limit_ms'] !== $problem->time_limit_ms
            || (int) $validated['memory_limit_kb'] !== $problem->memory_limit_kb
            || (int) ($validated['reference_language_id'] ?? 0) !== (int) ($problem->reference_language_id ?? 0)
            || (string) ($validated['reference_code'] ?? '') !== (string) ($problem->reference_code ?? '');

        $problem->update([
            ...$validated,
            'slug' => $slug,
            'topic_tags' => $this->parseTopicTags($request->input('topic_tags')),
            'validation_status' => $executionRelevantChanged
                ? ValidationStatus::Unverified
                : $problem->validation_status,
        ]);

        return redirect()
            ->route('staff.problems.show', $problem)
            ->with('success', 'Problem details saved.');
    }

    public function validateReference(Request $request, Problem $problem): RedirectResponse
    {
        Gate::authorize('validate', $problem);

        $validated = $request->validate([
            'reference_language_id' => ['required', 'integer', 'exists:languages,id'],
            'reference_code' => ['required', 'string', 'min:10'],
        ]);

        $problem->update([
            'reference_language_id' => $validated['reference_language_id'],
            'reference_code' => $validated['reference_code'],
        ]);

        if ($problem->testCases()->count() === 0) {
            return back()->with('error', 'Upload or add at least one test case before validating the reference solution.');
        }

        $problem->forceFill([
            'validation_status' => ValidationStatus::Running,
        ])->save();

        ValidateProblemReferenceJob::dispatch($problem->id);

        return back()->with('success', 'Reference solution validation queued on Judge0.');
    }

    public function togglePublish(Problem $problem): RedirectResponse
    {
        Gate::authorize('publish', $problem);

        if (! $problem->is_published && $problem->validation_status !== ValidationStatus::Valid) {
            return back()->with('error', 'Validate the reference solution (100% AC) before publishing this problem.');
        }

        $problem->update([
            'is_published' => ! $problem->is_published,
        ]);

        $state = $problem->is_published ? 'published' : 'unpublished';

        return back()->with('success', "Problem is now {$state}.");
    }

    public function destroy(Problem $problem): RedirectResponse
    {
        Gate::authorize('delete', $problem);

        Storage::disk('local')->deleteDirectory("testcases/problem_{$problem->id}");
        $title = $problem->title;
        $problem->delete();

        return redirect()
            ->route('staff.problems.index')
            ->with('success', "Problem \"{$title}\" deleted.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validateProblemPayload(Request $request, ?Problem $problem = null): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'slug' => [
                'nullable',
                'string',
                'max:120',
                'regex:/^[a-z0-9\-]+$/',
                Rule::unique('problems', 'slug')->ignore($problem?->id),
            ],
            'statement_md' => ['required', 'string'],
            'input_format_md' => ['nullable', 'string'],
            'output_format_md' => ['nullable', 'string'],
            'constraints_md' => ['nullable', 'string'],
            'difficulty' => ['required', Rule::enum(ProblemDifficulty::class)],
            'time_limit_ms' => ['required', 'integer', 'min:100', 'max:15000'],
            'memory_limit_kb' => ['required', 'integer', 'min:16384', 'max:524288'],
            'starter_code' => ['nullable', 'string'],
            'reference_language_id' => ['nullable', 'integer', 'exists:languages,id'],
            'reference_code' => ['nullable', 'string'],
        ]);
    }

    private function resolveUniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'problem';
        $slug = $base;
        $counter = 2;

        while (
            Problem::query()
                ->where('slug', $slug)
                ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    /**
     * @return array<int, string>
     */
    private function parseTopicTags(mixed $raw): array
    {
        $items = is_array($raw)
            ? $raw
            : explode(',', (string) $raw);

        return array_values(array_unique(array_filter(array_map(
            static fn ($tag): string => trim((string) $tag),
            $items
        ), static fn (string $tag): bool => $tag !== '')));
    }
}

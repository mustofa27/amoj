<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Save } from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';
import MarkdownMath from '@/Components/MarkdownMath.vue';
import type { LanguageItem, ProblemDifficulty } from '@/types';

interface EditableProblem {
    id: number;
    slug: string;
    title: string;
    statement_md: string;
    input_format_md: string;
    output_format_md: string;
    constraints_md: string;
    difficulty: ProblemDifficulty;
    topic_tags: string[];
    time_limit_ms: number;
    memory_limit_kb: number;
    starter_code: string;
    reference_language_id: number | null;
    reference_code: string;
}

const props = defineProps<{
    problem: EditableProblem | null;
    languages: LanguageItem[];
}>();

const isEditing = computed(() => props.problem !== null);

const defaultCppId = props.languages.find((l) => l.slug === 'cpp-gpp')?.id ?? props.languages[0]?.id ?? null;

const form = useForm({
    title: props.problem?.title ?? '',
    slug: props.problem?.slug ?? '',
    difficulty: (props.problem?.difficulty ?? 'basic') as ProblemDifficulty,
    topic_tags: (props.problem?.topic_tags ?? []).join(', '),
    time_limit_ms: props.problem?.time_limit_ms ?? 1000,
    memory_limit_kb: props.problem?.memory_limit_kb ?? 262144,
    statement_md: props.problem?.statement_md ?? 'Describe the problem here. Use `$N \\le 10^5$` for inline math and `$$...$$` for display math.',
    input_format_md: props.problem?.input_format_md ?? '',
    output_format_md: props.problem?.output_format_md ?? '',
    constraints_md: props.problem?.constraints_md ?? '- **Subtask 1 (100 points):** $1 \\le N \\le 10^5$',
    starter_code: props.problem?.starter_code ?? '',
    reference_language_id: props.problem?.reference_language_id ?? defaultCppId,
    reference_code: props.problem?.reference_code ?? '',
});

function submit(): void {
    if (isEditing.value && props.problem) {
        form.put(route('staff.problems.update', props.problem.id));
    } else {
        form.post(route('staff.problems.store'));
    }
}
</script>

<template>
    <Head :title="isEditing ? `Edit ${problem?.title}` : 'New Problem'" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <Link
                        :href="isEditing && problem ? route('staff.problems.show', problem.id) : route('staff.problems.index')"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-800 bg-slate-900 text-slate-300 transition hover:border-slate-700 hover:text-white"
                    >
                        <ArrowLeft class="h-4 w-4" />
                    </Link>
                    <div>
                        <h1 class="text-2xl font-bold tracking-tight text-white">
                            {{ isEditing ? 'Edit Problem' : 'Create Programming Problem' }}
                        </h1>
                        <p class="text-xs text-slate-400">
                            Markdown + KaTeX live preview updates as you type.
                        </p>
                    </div>
                </div>
            </div>

            <form class="grid grid-cols-1 gap-6 xl:grid-cols-12" @submit.prevent="submit">
                <div class="space-y-5 rounded-2xl border border-slate-800 bg-slate-900/60 p-6 xl:col-span-7">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-300">Problem Title *</label>
                            <input
                                v-model="form.title"
                                type="text"
                                required
                                placeholder="e.g. Shortest Path in Grid"
                                class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-indigo-500 focus:outline-none"
                            />
                            <p v-if="form.errors.title" class="mt-1 text-xs text-rose-400">{{ form.errors.title }}</p>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-slate-300">URL Slug (optional)</label>
                            <input
                                v-model="form.slug"
                                type="text"
                                placeholder="auto-generated-from-title"
                                class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-sm text-white focus:border-indigo-500 focus:outline-none"
                            />
                            <p v-if="form.errors.slug" class="mt-1 text-xs text-rose-400">{{ form.errors.slug }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-300">Difficulty</label>
                            <select
                                v-model="form.difficulty"
                                class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-indigo-500 focus:outline-none"
                            >
                                <option value="basic">Basic</option>
                                <option value="intermediate">Intermediate</option>
                                <option value="advanced">Advanced</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-slate-300">Time Limit (ms)</label>
                            <input
                                v-model.number="form.time_limit_ms"
                                type="number"
                                min="100"
                                max="15000"
                                step="100"
                                class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-sm text-white focus:border-indigo-500 focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-slate-300">Memory Limit (KB)</label>
                            <input
                                v-model.number="form.memory_limit_kb"
                                type="number"
                                min="16384"
                                max="524288"
                                step="16384"
                                class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-sm text-white focus:border-indigo-500 focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-slate-300">Topic Tags (CSV)</label>
                            <input
                                v-model="form.topic_tags"
                                type="text"
                                placeholder="Loops, Arrays, DP"
                                class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-indigo-500 focus:outline-none"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-300">Problem Statement (Markdown + LaTeX) *</label>
                        <textarea
                            v-model="form.statement_md"
                            rows="6"
                            required
                            class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-xs text-slate-200 focus:border-indigo-500 focus:outline-none"
                        />
                        <p v-if="form.errors.statement_md" class="mt-1 text-xs text-rose-400">{{ form.errors.statement_md }}</p>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-300">Input Format</label>
                            <textarea
                                v-model="form.input_format_md"
                                rows="3"
                                class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-xs text-slate-200 focus:border-indigo-500 focus:outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-300">Output Format</label>
                            <textarea
                                v-model="form.output_format_md"
                                rows="3"
                                class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-xs text-slate-200 focus:border-indigo-500 focus:outline-none"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-300">Constraints & Subtask Notes</label>
                        <textarea
                            v-model="form.constraints_md"
                            rows="3"
                            class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-xs text-slate-200 focus:border-indigo-500 focus:outline-none"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-300">
                            Starter Code Template (optional — also excluded from Dolos plagiarism scans)
                        </label>
                        <textarea
                            v-model="form.starter_code"
                            rows="5"
                            placeholder="#include <iostream>..."
                            class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-xs text-slate-200 focus:border-indigo-500 focus:outline-none"
                        />
                    </div>

                    <div class="rounded-xl border border-slate-800 bg-slate-950/60 p-4">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h3 class="text-xs font-semibold uppercase tracking-wider text-indigo-300">
                                    Reference Model Solution (optional here — editable in Validator tab)
                                </h3>
                            </div>
                            <select
                                v-model="form.reference_language_id"
                                class="rounded-lg border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs text-white focus:border-indigo-500 focus:outline-none"
                            >
                                <option v-for="lang in languages" :key="lang.id" :value="lang.id">
                                    {{ lang.name }}
                                </option>
                            </select>
                        </div>
                        <textarea
                            v-model="form.reference_code"
                            rows="6"
                            placeholder="Paste your verified C/C++ model solution..."
                            class="mt-3 w-full rounded-lg border border-slate-800 bg-slate-950 px-3 py-2 font-mono text-xs text-slate-200 focus:border-indigo-500 focus:outline-none"
                        />
                    </div>

                    <div class="flex items-center justify-end gap-3 border-t border-slate-800 pt-4">
                        <Link
                            :href="isEditing && problem ? route('staff.problems.show', problem.id) : route('staff.problems.index')"
                            class="rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300 transition hover:bg-slate-800"
                        >
                            Cancel
                        </Link>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-5 py-2 text-sm font-semibold text-white transition hover:bg-indigo-500 disabled:opacity-60"
                        >
                            <Save class="h-4 w-4" />
                            {{ form.processing ? 'Saving...' : (isEditing ? 'Save Changes' : 'Create Problem') }}
                        </button>
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-800 bg-slate-900/40 p-6 xl:col-span-5">
                    <div class="border-b border-slate-800 pb-4">
                        <span class="text-[11px] font-semibold uppercase tracking-wider text-indigo-400">
                            Live Student Preview
                        </span>
                        <h2 class="mt-1 text-xl font-bold text-white">
                            {{ form.title || 'Untitled Problem' }}
                        </h2>
                        <p class="mt-1 font-mono text-xs text-slate-400">
                            Time Limit: {{ (form.time_limit_ms / 1000).toFixed(2) }} s · Memory Limit: {{ Math.round(form.memory_limit_kb / 1024) }} MB
                        </p>
                    </div>

                    <div class="mt-5 space-y-5">
                        <div>
                            <MarkdownMath :content="form.statement_md" />
                        </div>

                        <div v-if="form.input_format_md.trim()">
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-400">Input Format</h3>
                            <div class="mt-2">
                                <MarkdownMath :content="form.input_format_md" />
                            </div>
                        </div>

                        <div v-if="form.output_format_md.trim()">
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-400">Output Format</h3>
                            <div class="mt-2">
                                <MarkdownMath :content="form.output_format_md" />
                            </div>
                        </div>

                        <div v-if="form.constraints_md.trim()">
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-400">Constraints & Subtasks</h3>
                            <div class="mt-2">
                                <MarkdownMath :content="form.constraints_md" />
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </AppLayout>
</template>

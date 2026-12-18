<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    CheckCircle2,
    Clock,
    Edit3,
    FileArchive,
    Globe,
    Play,
    Plus,
    Trash2,
    XCircle,
} from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';
import MarkdownMath from '@/Components/MarkdownMath.vue';
import type { LanguageItem, ProblemDetail } from '@/types';

const props = defineProps<{
    problem: ProblemDetail;
    languages: LanguageItem[];
    canPublish: boolean;
    canDelete: boolean;
}>();

const activeTab = ref<'statement' | 'subtasks' | 'validator'>('subtasks');

const sampleCases = computed(() =>
    props.problem.subtasks
        .filter((s) => s.is_sample)
        .flatMap((s) => s.test_cases)
);

const newSubtaskForm = useForm({
    name: '',
    points: 50,
    is_sample: false,
    time_limit_ms: null as number | null,
});

function createSubtask(): void {
    newSubtaskForm.post(route('staff.problems.subtasks.store', props.problem.id), {
        preserveScroll: true,
        onSuccess: () => {
            newSubtaskForm.reset();
        },
    });
}

function deleteSubtask(subtaskId: number, name: string): void {
    if (!confirm(`Delete subtask "${name}" and all its test cases?`)) {
        return;
    }
    router.delete(route('staff.problems.subtasks.destroy', [props.problem.id, subtaskId]), {
        preserveScroll: true,
    });
}

const manualCaseOpen = reactive<Record<number, boolean>>({});
const manualCaseDrafts = reactive<Record<number, { name: string; input: string; expected_output: string }>>({});

function toggleManualCase(subtaskId: number): void {
    if (!manualCaseDrafts[subtaskId]) {
        manualCaseDrafts[subtaskId] = { name: '', input: '', expected_output: '' };
    }
    manualCaseOpen[subtaskId] = !manualCaseOpen[subtaskId];
}

function addManualCase(subtaskId: number): void {
    const draft = manualCaseDrafts[subtaskId];
    if (!draft) {
        return;
    }

    router.post(
        route('staff.problems.subtasks.test-cases.store', [props.problem.id, subtaskId]),
        draft,
        {
            preserveScroll: true,
            onSuccess: () => {
                manualCaseDrafts[subtaskId] = { name: '', input: '', expected_output: '' };
                manualCaseOpen[subtaskId] = false;
            },
        }
    );
}

const zipReplace = reactive<Record<number, boolean>>({});
const zipUploading = reactive<Record<number, boolean>>({});

function uploadZip(subtaskId: number, event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) {
        return;
    }

    zipUploading[subtaskId] = true;
    router.post(
        route('staff.problems.subtasks.test-cases.zip', [props.problem.id, subtaskId]),
        {
            zip_file: file,
            replace_existing: Boolean(zipReplace[subtaskId]),
        },
        {
            forceFormData: true,
            preserveScroll: true,
            onFinish: () => {
                zipUploading[subtaskId] = false;
                input.value = '';
            },
        }
    );
}

function deleteTestCase(subtaskId: number, testCaseId: number): void {
    router.delete(
        route('staff.problems.subtasks.test-cases.destroy', [props.problem.id, subtaskId, testCaseId]),
        { preserveScroll: true }
    );
}

const validatorForm = useForm({
    reference_language_id:
        props.problem.reference_language_id ??
        props.languages.find((l) => l.slug === 'cpp-gpp')?.id ??
        props.languages[0]?.id ??
        null,
    reference_code: props.problem.reference_code ?? '',
});

function runValidation(): void {
    validatorForm.post(route('staff.problems.validate', props.problem.id), {
        preserveScroll: true,
    });
}

function togglePublish(): void {
    router.patch(route('staff.problems.publish', props.problem.id), {}, { preserveScroll: true });
}

function deleteProblem(): void {
    if (!confirm(`Permanently delete "${props.problem.title}" and all test case files?`)) {
        return;
    }
    router.delete(route('staff.problems.destroy', props.problem.id));
}

function verdictPillClass(verdict: string): string {
    switch (verdict) {
        case 'AC':
            return 'bg-emerald-500/20 text-emerald-300';
        case 'WA':
            return 'bg-rose-500/20 text-rose-300';
        case 'TLE':
            return 'bg-amber-500/20 text-amber-300';
        case 'MLE':
            return 'bg-orange-500/20 text-orange-300';
        case 'CE':
            return 'bg-purple-500/20 text-purple-300';
        default:
            return 'bg-slate-800 text-slate-300';
    }
}
</script>

<template>
    <Head :title="problem.title" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div class="flex items-start gap-3">
                    <Link
                        :href="route('staff.problems.index')"
                        class="mt-0.5 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-slate-800 bg-slate-900 text-slate-300 transition hover:border-slate-700 hover:text-white"
                    >
                        <ArrowLeft class="h-4 w-4" />
                    </Link>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="text-2xl font-bold tracking-tight text-white">{{ problem.title }}</h1>
                            <span class="rounded-full bg-slate-800 px-2.5 py-0.5 text-xs font-medium text-slate-300">
                                {{ problem.difficulty_label }}
                            </span>
                            <span
                                class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium"
                                :class="
                                    problem.validation_status === 'valid'
                                        ? 'bg-emerald-500/15 text-emerald-300'
                                        : problem.validation_status === 'failed'
                                          ? 'bg-rose-500/15 text-rose-300'
                                          : 'bg-amber-500/15 text-amber-300'
                                "
                            >
                                <CheckCircle2 v-if="problem.validation_status === 'valid'" class="h-3.5 w-3.5" />
                                <XCircle v-else-if="problem.validation_status === 'failed'" class="h-3.5 w-3.5" />
                                <Clock v-else class="h-3.5 w-3.5" />
                                {{ problem.validation_label }}
                            </span>
                        </div>
                        <p class="mt-1 font-mono text-xs text-slate-400">
                            {{ problem.slug }} · TL {{ (problem.time_limit_ms / 1000).toFixed(2) }}s · ML {{ Math.round(problem.memory_limit_kb / 1024) }}MB · {{ problem.total_points }} pts total
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        :href="route('staff.problems.try', problem.id)"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-xs font-semibold text-emerald-300 transition hover:bg-emerald-500/20"
                    >
                        <Play class="h-3.5 w-3.5" />
                        Try Problem
                    </Link>

                    <Link
                        :href="route('staff.problems.edit', problem.id)"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-xs font-medium text-slate-200 transition hover:bg-slate-800"
                    >
                        <Edit3 class="h-3.5 w-3.5" />
                        Edit Statement
                    </Link>

                    <button
                        v-if="canPublish"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-xs font-semibold transition"
                        :class="
                            problem.is_published
                                ? 'border border-indigo-500/40 bg-indigo-500/15 text-indigo-200 hover:bg-indigo-500/25'
                                : 'bg-indigo-600 text-white hover:bg-indigo-500'
                        "
                        @click="togglePublish"
                    >
                        <Globe class="h-3.5 w-3.5" />
                        {{ problem.is_published ? 'Published (Unpublish)' : 'Publish Problem' }}
                    </button>

                    <button
                        v-if="canDelete"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs font-medium text-rose-300 transition hover:bg-rose-500/20"
                        @click="deleteProblem"
                    >
                        <Trash2 class="h-3.5 w-3.5" />
                        Delete
                    </button>
                </div>
            </div>

            <div class="flex gap-1 overflow-x-auto whitespace-nowrap border-b border-slate-800">
                <button
                    type="button"
                    class="border-b-2 px-4 py-2.5 text-sm font-medium transition"
                    :class="activeTab === 'statement' ? 'border-indigo-500 text-white' : 'border-transparent text-slate-400 hover:text-slate-200'"
                    @click="activeTab = 'statement'"
                >
                    Statement Preview
                </button>
                <button
                    type="button"
                    class="border-b-2 px-4 py-2.5 text-sm font-medium transition"
                    :class="activeTab === 'subtasks' ? 'border-indigo-500 text-white' : 'border-transparent text-slate-400 hover:text-slate-200'"
                    @click="activeTab = 'subtasks'"
                >
                    Subtasks & Test Cases ({{ problem.subtasks.length }})
                </button>
                <button
                    type="button"
                    class="border-b-2 px-4 py-2.5 text-sm font-medium transition"
                    :class="activeTab === 'validator' ? 'border-indigo-500 text-white' : 'border-transparent text-slate-400 hover:text-slate-200'"
                    @click="activeTab = 'validator'"
                >
                    Reference Validator
                </button>
            </div>

            <!-- TAB 1: Statement Preview -->
            <div v-if="activeTab === 'statement'" class="space-y-6 rounded-2xl border border-slate-800 bg-slate-900/50 p-6">
                <MarkdownMath :content="problem.statement_md" />

                <div v-if="problem.input_format_md">
                    <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-400">Input Format</h2>
                    <div class="mt-2">
                        <MarkdownMath :content="problem.input_format_md" />
                    </div>
                </div>

                <div v-if="problem.output_format_md">
                    <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-400">Output Format</h2>
                    <div class="mt-2">
                        <MarkdownMath :content="problem.output_format_md" />
                    </div>
                </div>

                <div v-if="problem.constraints_md">
                    <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-400">Constraints & Subtasks</h2>
                    <div class="mt-2">
                        <MarkdownMath :content="problem.constraints_md" />
                    </div>
                </div>

                <div v-if="sampleCases.length > 0" class="space-y-4 border-t border-slate-800 pt-5">
                    <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-400">Sample Test Cases</h2>
                    <div
                        v-for="(sc, idx) in sampleCases"
                        :key="sc.id"
                        class="grid grid-cols-1 gap-4 md:grid-cols-2"
                    >
                        <div class="rounded-xl border border-slate-800 bg-slate-950 p-4">
                            <p class="text-xs font-semibold text-slate-400">Sample Input {{ idx + 1 }}</p>
                            <pre class="mt-2 overflow-x-auto font-mono text-xs text-slate-200">{{ sc.sample_input_preview }}</pre>
                        </div>
                        <div class="rounded-xl border border-slate-800 bg-slate-950 p-4">
                            <p class="text-xs font-semibold text-slate-400">Sample Output {{ idx + 1 }}</p>
                            <pre class="mt-2 overflow-x-auto font-mono text-xs text-emerald-300">{{ sc.sample_output_preview }}</pre>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 2: Subtasks & Test Cases -->
            <div v-if="activeTab === 'subtasks'" class="space-y-6">
                <div
                    v-if="problem.total_points !== 100"
                    class="flex items-center gap-3 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-xs text-amber-200"
                >
                    <AlertTriangle class="h-4 w-4 shrink-0" />
                    <span>
                        Subtask points currently sum to <strong>{{ problem.total_points }}</strong>. Standard IOI problems sum to 100 points across non-sample subtasks.
                    </span>
                </div>

                <div
                    v-for="subtask in problem.subtasks"
                    :key="subtask.id"
                    class="rounded-2xl border border-slate-800 bg-slate-900/60 p-5"
                >
                    <div class="flex flex-col gap-3 border-b border-slate-800 pb-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <div class="flex items-center gap-2">
                                <h3 class="text-base font-semibold text-white">{{ subtask.name }}</h3>
                                <span
                                    v-if="subtask.is_sample"
                                    class="rounded bg-sky-500/15 px-2 py-0.5 text-[11px] font-medium text-sky-300"
                                >
                                    Sample (0 pts)
                                </span>
                                <span
                                    v-else
                                    class="rounded bg-indigo-500/15 px-2 py-0.5 font-mono text-xs font-semibold text-indigo-300"
                                >
                                    {{ subtask.points }} pts
                                </span>
                            </div>
                            <p class="mt-0.5 text-xs text-slate-400">
                                {{ subtask.test_cases.length }} test case(s)
                                <span v-if="subtask.time_limit_ms"> · Custom TL: {{ subtask.time_limit_ms }} ms</span>
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs font-medium text-slate-200 transition hover:bg-slate-800"
                                @click="toggleManualCase(subtask.id)"
                            >
                                <Plus class="h-3.5 w-3.5" />
                                Add Case
                            </button>

                            <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-indigo-600/90 px-3 py-1.5 text-xs font-medium text-white transition hover:bg-indigo-500">
                                <FileArchive class="h-3.5 w-3.5" />
                                {{ zipUploading[subtask.id] ? 'Uploading...' : 'Import ZIP (.in/.out)' }}
                                <input
                                    type="file"
                                    accept=".zip"
                                    class="hidden"
                                    :disabled="zipUploading[subtask.id]"
                                    @change="uploadZip(subtask.id, $event)"
                                />
                            </label>

                            <label class="inline-flex items-center gap-1.5 text-[11px] text-slate-400">
                                <input
                                    v-model="zipReplace[subtask.id]"
                                    type="checkbox"
                                    class="h-3.5 w-3.5 rounded border-slate-700 bg-slate-950 text-indigo-500"
                                />
                                Replace
                            </label>

                            <button
                                type="button"
                                class="rounded-lg p-1.5 text-slate-500 transition hover:bg-rose-500/10 hover:text-rose-400"
                                title="Delete subtask"
                                @click="deleteSubtask(subtask.id, subtask.name)"
                            >
                                <Trash2 class="h-4 w-4" />
                            </button>
                        </div>
                    </div>

                    <form
                        v-if="manualCaseOpen[subtask.id] && manualCaseDrafts[subtask.id]"
                        class="mt-4 space-y-3 rounded-xl border border-slate-800 bg-slate-950/80 p-4"
                        @submit.prevent="addManualCase(subtask.id)"
                    >
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <input
                                v-model="manualCaseDrafts[subtask.id].name"
                                type="text"
                                required
                                placeholder="Case name (e.g. 01)"
                                class="rounded-lg border border-slate-700 bg-slate-900 px-3 py-1.5 font-mono text-xs text-white focus:border-indigo-500 focus:outline-none"
                            />
                        </div>
                        <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                            <textarea
                                v-model="manualCaseDrafts[subtask.id].input"
                                rows="3"
                                placeholder="Standard input (stdin)"
                                class="rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 font-mono text-xs text-slate-200 focus:border-indigo-500 focus:outline-none"
                            />
                            <textarea
                                v-model="manualCaseDrafts[subtask.id].expected_output"
                                rows="3"
                                required
                                placeholder="Expected output (stdout)"
                                class="rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 font-mono text-xs text-slate-200 focus:border-indigo-500 focus:outline-none"
                            />
                        </div>
                        <div class="flex justify-end gap-2">
                            <button
                                type="button"
                                class="rounded-lg px-3 py-1.5 text-xs text-slate-400 hover:text-white"
                                @click="manualCaseOpen[subtask.id] = false"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                class="rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500"
                            >
                                Save Test Case
                            </button>
                        </div>
                    </form>

                    <div v-if="subtask.test_cases.length === 0" class="mt-4 text-xs text-slate-500">
                        No test cases yet. Add one manually or upload a ZIP containing matching <code class="text-slate-300">01.in</code> / <code class="text-slate-300">01.out</code> pairs.
                    </div>

                    <div v-else class="mt-4 overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-800/80 text-xs">
                            <thead class="text-left text-slate-500">
                                <tr>
                                    <th class="py-2 pr-4">Case</th>
                                    <th class="py-2 pr-4">Input Size</th>
                                    <th class="py-2 pr-4">Output Size</th>
                                    <th class="py-2 pr-4">SHA-256</th>
                                    <th class="py-2 text-right">Remove</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/50 font-mono text-slate-300">
                                <tr v-for="tc in subtask.test_cases" :key="tc.id">
                                    <td class="py-2 pr-4 text-white">{{ tc.name }}</td>
                                    <td class="py-2 pr-4">{{ tc.input_size_bytes }} B</td>
                                    <td class="py-2 pr-4">{{ tc.expected_output_size_bytes }} B</td>
                                    <td class="py-2 pr-4 text-slate-500">{{ tc.sha256_hash }}</td>
                                    <td class="py-2 text-right">
                                        <button
                                            type="button"
                                            class="text-rose-400 hover:text-rose-300"
                                            @click="deleteTestCase(subtask.id, tc.id)"
                                        >
                                            Delete
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <form
                    class="rounded-2xl border border-dashed border-slate-700 bg-slate-900/40 p-5"
                    @submit.prevent="createSubtask"
                >
                    <h3 class="text-sm font-semibold text-white">Add New Subtask</h3>
                    <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-12">
                        <input
                            v-model="newSubtaskForm.name"
                            type="text"
                            required
                            placeholder="e.g. Subtask 2: N <= 200,000"
                            class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-indigo-500 focus:outline-none sm:col-span-5"
                        />
                        <input
                            v-model.number="newSubtaskForm.points"
                            type="number"
                            min="0"
                            max="1000"
                            :disabled="newSubtaskForm.is_sample"
                            placeholder="Points"
                            class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-sm text-white focus:border-indigo-500 focus:outline-none disabled:opacity-50 sm:col-span-2"
                        />
                        <label class="flex items-center gap-2 text-xs text-slate-300 sm:col-span-2">
                            <input
                                v-model="newSubtaskForm.is_sample"
                                type="checkbox"
                                class="h-4 w-4 rounded border-slate-700 bg-slate-950 text-indigo-500"
                            />
                            Sample only
                        </label>
                        <button
                            type="submit"
                            :disabled="newSubtaskForm.processing"
                            class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-slate-800 px-4 py-2 text-xs font-semibold text-white transition hover:bg-indigo-600 sm:col-span-3"
                        >
                            <Plus class="h-4 w-4" />
                            Add Subtask
                        </button>
                    </div>
                </form>
            </div>

            <!-- TAB 3: Reference Validator -->
            <div v-if="activeTab === 'validator'" class="space-y-6">
                <form
                    class="rounded-2xl border border-slate-800 bg-slate-900/60 p-6"
                    @submit.prevent="runValidation"
                >
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 class="text-base font-semibold text-white">Model Reference Solution</h2>
                            <p class="mt-0.5 text-xs text-slate-400">
                                Runs your model solution against 100% of test cases on Judge0 CE to verify expected outputs and baseline runtime.
                            </p>
                        </div>

                        <div class="flex items-center gap-2">
                            <select
                                v-model="validatorForm.reference_language_id"
                                class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white focus:border-indigo-500 focus:outline-none"
                            >
                                <option v-for="lang in languages" :key="lang.id" :value="lang.id">
                                    {{ lang.name }}
                                </option>
                            </select>
                            <button
                                type="submit"
                                :disabled="validatorForm.processing"
                                class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-emerald-500 disabled:opacity-60"
                            >
                                <Play class="h-3.5 w-3.5" />
                                {{ validatorForm.processing ? 'Validating...' : 'Run Reference Validation' }}
                            </button>
                        </div>
                    </div>

                    <textarea
                        v-model="validatorForm.reference_code"
                        rows="12"
                        required
                        placeholder="#include <iostream>..."
                        class="mt-4 w-full rounded-xl border border-slate-800 bg-slate-950 p-4 font-mono text-xs text-slate-200 focus:border-indigo-500 focus:outline-none"
                    />
                    <p v-if="validatorForm.errors.reference_code" class="mt-1.5 text-xs text-rose-400">
                        {{ validatorForm.errors.reference_code }}
                    </p>
                </form>

                <div
                    v-if="problem.validation_report"
                    class="space-y-4 rounded-2xl border border-slate-800 bg-slate-900/60 p-6"
                >
                    <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-800 pb-4">
                        <div>
                            <h3 class="text-base font-semibold text-white">Latest Validation Report</h3>
                            <p class="text-xs text-slate-400">
                                {{ problem.last_validated_at }} · {{ problem.validation_report.passed_cases }}/{{ problem.validation_report.total_cases }} cases passed
                            </p>
                        </div>

                        <div class="flex flex-wrap gap-3 font-mono text-xs">
                            <span class="rounded-lg bg-slate-950 px-3 py-1.5 text-slate-300">
                                Max Runtime: {{ problem.validation_report.max_time_ms ?? 0 }} ms
                            </span>
                            <span class="rounded-lg bg-slate-950 px-3 py-1.5 text-slate-300">
                                Peak Memory: {{ Math.round((problem.validation_report.max_memory_kb ?? 0) / 1024) }} MB
                            </span>
                            <span
                                v-if="problem.validation_report.safety_margin"
                                class="rounded-lg px-3 py-1.5"
                                :class="
                                    problem.validation_report.safety_margin >= 2
                                        ? 'bg-emerald-500/15 text-emerald-300'
                                        : 'bg-amber-500/15 text-amber-300'
                                "
                            >
                                TL Safety Margin: {{ problem.validation_report.safety_margin }}x
                            </span>
                        </div>
                    </div>

                    <div
                        v-if="problem.validation_report.error_message"
                        class="rounded-xl border border-rose-500/30 bg-rose-500/10 p-4 font-mono text-xs text-rose-200"
                    >
                        {{ problem.validation_report.error_message }}
                    </div>

                    <div
                        v-if="problem.validation_report.compile_output"
                        class="rounded-xl border border-purple-500/30 bg-purple-500/10 p-4"
                    >
                        <p class="text-xs font-semibold text-purple-300">Compiler Output</p>
                        <pre class="mt-2 overflow-x-auto font-mono text-xs text-purple-100">{{ problem.validation_report.compile_output }}</pre>
                    </div>

                    <div
                        v-for="sub in problem.validation_report.subtasks"
                        :key="sub.subtask_id"
                        class="rounded-xl border border-slate-800 bg-slate-950/70 p-4"
                    >
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-semibold text-white">{{ sub.name }}</span>
                            <span class="rounded px-2 py-0.5 font-mono text-xs font-semibold" :class="verdictPillClass(sub.verdict)">
                                {{ sub.verdict }}
                            </span>
                        </div>

                        <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            <div
                                v-for="c in sub.cases"
                                :key="c.test_case_id"
                                class="flex items-center justify-between rounded-lg border border-slate-800/80 bg-slate-900/70 px-3 py-2 font-mono text-xs"
                            >
                                <span class="truncate text-slate-300">{{ c.name }}</span>
                                <div class="flex items-center gap-2">
                                    <span class="text-slate-500">{{ c.time_ms }}ms</span>
                                    <span class="rounded px-1.5 py-0.5 font-semibold" :class="verdictPillClass(c.verdict)">
                                        {{ c.verdict }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

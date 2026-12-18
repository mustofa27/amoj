<script setup lang="ts">
import { reactive } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    BookOpen,
    CheckCircle2,
    Clock,
    Filter,
    Play,
    Plus,
    Search,
    XCircle,
} from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { Paginated, ProblemDifficulty, ProblemSummary, ValidationStatus } from '@/types';

const props = defineProps<{
    problems: Paginated<ProblemSummary>;
    filters: {
        search: string;
        difficulty: string;
        status: string;
    };
}>();

const filterForm = reactive({
    search: props.filters.search,
    difficulty: props.filters.difficulty,
    status: props.filters.status,
});

function applyFilters(): void {
    router.get(
        route('staff.problems.index'),
        {
            search: filterForm.search || undefined,
            difficulty: filterForm.difficulty || undefined,
            status: filterForm.status || undefined,
        },
        { preserveState: true, replace: true }
    );
}

function resetFilters(): void {
    filterForm.search = '';
    filterForm.difficulty = '';
    filterForm.status = '';
    applyFilters();
}

function difficultyBadge(diff: ProblemDifficulty): string {
    switch (diff) {
        case 'basic':
            return 'bg-emerald-500/15 text-emerald-300 ring-emerald-500/30';
        case 'intermediate':
            return 'bg-amber-500/15 text-amber-300 ring-amber-500/30';
        case 'advanced':
            return 'bg-rose-500/15 text-rose-300 ring-rose-500/30';
    }
}

function statusBadge(status: ValidationStatus): string {
    switch (status) {
        case 'valid':
            return 'bg-emerald-500/15 text-emerald-300 ring-emerald-500/30';
        case 'failed':
            return 'bg-rose-500/15 text-rose-300 ring-rose-500/30';
        case 'running':
            return 'bg-sky-500/15 text-sky-300 ring-sky-500/30';
        default:
            return 'bg-slate-800 text-slate-300 ring-slate-700';
    }
}
</script>

<template>
    <Head title="Problem Bank" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-white">Problem Bank</h1>
                    <p class="mt-1 text-sm text-slate-400">
                        Author curriculum problems from basic to advanced, upload IOI subtask test cases, and verify reference solutions on Judge0.
                    </p>
                </div>

                <Link
                    :href="route('staff.problems.create')"
                    class="inline-flex items-center gap-2 self-start rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-indigo-500"
                >
                    <Plus class="h-4 w-4" />
                    New Problem
                </Link>
            </div>

            <form
                class="grid grid-cols-1 gap-3 rounded-xl border border-slate-800 bg-slate-900/60 p-4 md:grid-cols-12"
                @submit.prevent="applyFilters"
            >
                <div class="relative md:col-span-5">
                    <Search class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-500" />
                    <input
                        v-model="filterForm.search"
                        type="text"
                        placeholder="Search by title or slug..."
                        class="w-full rounded-lg border border-slate-700 bg-slate-950 py-2 pr-3 pl-9 text-sm text-white placeholder-slate-500 focus:border-indigo-500 focus:outline-none"
                    />
                </div>

                <div class="md:col-span-3">
                    <select
                        v-model="filterForm.difficulty"
                        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200 focus:border-indigo-500 focus:outline-none"
                        @change="applyFilters"
                    >
                        <option value="">All Difficulties</option>
                        <option value="basic">Basic</option>
                        <option value="intermediate">Intermediate</option>
                        <option value="advanced">Advanced</option>
                    </select>
                </div>

                <div class="md:col-span-2">
                    <select
                        v-model="filterForm.status"
                        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200 focus:border-indigo-500 focus:outline-none"
                        @change="applyFilters"
                    >
                        <option value="">All Statuses</option>
                        <option value="valid">Verified</option>
                        <option value="unverified">Unverified</option>
                        <option value="failed">Failed</option>
                    </select>
                </div>

                <div class="flex items-center gap-2 md:col-span-2">
                    <button
                        type="submit"
                        class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-lg bg-slate-800 px-3 py-2 text-xs font-medium text-white transition hover:bg-slate-700"
                    >
                        <Filter class="h-3.5 w-3.5" />
                        Filter
                    </button>
                    <button
                        type="button"
                        class="rounded-lg border border-slate-800 px-2.5 py-2 text-xs text-slate-400 transition hover:bg-slate-800 hover:text-white"
                        @click="resetFilters"
                    >
                        Reset
                    </button>
                </div>
            </form>

            <div class="overflow-x-auto rounded-2xl border border-slate-800 bg-slate-900/60">
                <div v-if="problems.data.length === 0" class="p-12 text-center">
                    <BookOpen class="mx-auto h-10 w-10 text-slate-600" />
                    <h3 class="mt-3 text-sm font-semibold text-white">No problems found</h3>
                    <p class="mt-1 text-xs text-slate-400">
                        Create your first programming problem or adjust your filter criteria.
                    </p>
                </div>

                <table v-else class="min-w-full divide-y divide-slate-800">
                    <thead class="bg-slate-900/90 text-left text-xs font-semibold uppercase tracking-wider text-slate-400">
                        <tr>
                            <th class="px-5 py-3.5">Problem</th>
                            <th class="px-5 py-3.5">Difficulty</th>
                            <th class="px-5 py-3.5">Subtasks / Cases</th>
                            <th class="px-5 py-3.5">Validation</th>
                            <th class="px-5 py-3.5">State</th>
                            <th class="px-5 py-3.5 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80 text-sm">
                        <tr v-for="problem in problems.data" :key="problem.id" class="hover:bg-slate-900/90">
                            <td class="px-5 py-4">
                                <Link
                                    :href="route('staff.problems.show', problem.id)"
                                    class="font-semibold text-white transition hover:text-indigo-400"
                                >
                                    {{ problem.title }}
                                </Link>
                                <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                    <span class="font-mono text-xs text-slate-500">{{ problem.slug }}</span>
                                    <span
                                        v-for="tag in problem.topic_tags.slice(0, 3)"
                                        :key="tag"
                                        class="rounded bg-slate-800/80 px-1.5 py-0.5 text-[11px] text-slate-300"
                                    >
                                        {{ tag }}
                                    </span>
                                </div>
                            </td>
                            <td class="px-5 py-4">
                                <span
                                    class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset"
                                    :class="difficultyBadge(problem.difficulty)"
                                >
                                    {{ problem.difficulty_label }}
                                </span>
                            </td>
                            <td class="px-5 py-4 text-xs text-slate-300">
                                <div>{{ problem.subtasks_count }} subtasks · {{ problem.test_cases_count }} cases</div>
                                <div
                                    class="mt-0.5 font-mono"
                                    :class="problem.total_points === 100 ? 'text-emerald-400' : 'text-amber-400'"
                                >
                                    {{ problem.total_points }} pts total
                                </div>
                            </td>
                            <td class="px-5 py-4">
                                <span
                                    class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset"
                                    :class="statusBadge(problem.validation_status)"
                                >
                                    <CheckCircle2 v-if="problem.validation_status === 'valid'" class="h-3.5 w-3.5" />
                                    <XCircle v-else-if="problem.validation_status === 'failed'" class="h-3.5 w-3.5" />
                                    <Clock v-else class="h-3.5 w-3.5" />
                                    {{ problem.validation_label }}
                                </span>
                            </td>
                            <td class="px-5 py-4 text-xs">
                                <span
                                    class="inline-flex rounded px-2 py-0.5 font-medium"
                                    :class="problem.is_published ? 'bg-indigo-500/20 text-indigo-300' : 'bg-slate-800 text-slate-400'"
                                >
                                    {{ problem.is_published ? 'Published' : 'Draft' }}
                                </span>
                            </td>
                            <td class="px-5 py-4 text-right">
                                <div class="inline-flex items-center gap-2">
                                    <Link
                                        :href="route('staff.problems.try', problem.id)"
                                        class="inline-flex items-center gap-1 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-1.5 text-xs font-medium text-emerald-300 transition hover:bg-emerald-500/20"
                                    >
                                        <Play class="h-3 w-3" />
                                        Try
                                    </Link>
                                    <Link
                                        :href="route('staff.problems.show', problem.id)"
                                        class="inline-flex rounded-lg bg-slate-800 px-3 py-1.5 text-xs font-medium text-white transition hover:bg-indigo-600"
                                    >
                                        Open Workbench
                                    </Link>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>

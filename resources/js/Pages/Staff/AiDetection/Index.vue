<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, RefreshCw, Search } from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';

type Level = 'low' | 'medium' | 'high';

interface ReportRow {
    id: number;
    submission_id: number;
    student_name: string;
    student_nim: string | null;
    problem_label: string | null;
    problem_title: string;
    verdict: string;
    total_score: number;
    attempts: number;
    score: number;
    level: Level;
    signals: string[];
    review_status: 'unreviewed' | 'cleared' | 'flagged' | 'confirmed';
}

const props = defineProps<{
    session: { id: number; title: string; classroom_label: string };
    enabled: boolean;
    rows: ReportRow[];
}>();

const scanForm = useForm({});

function scan(): void {
    scanForm.post(route('staff.sessions.ai-detection.scan', props.session.id), { preserveScroll: true });
}

const showAll = ref(false);
const needsReview = computed(() => props.rows.filter((r) => r.level !== 'low' || r.review_status !== 'unreviewed'));
const visibleRows = computed(() => (showAll.value ? props.rows : needsReview.value));

const levelClass: Record<Level, string> = {
    high: 'bg-rose-500/20 text-rose-300',
    medium: 'bg-amber-500/20 text-amber-300',
    low: 'bg-slate-800 text-slate-300',
};

const statusClass: Record<ReportRow['review_status'], string> = {
    confirmed: 'bg-rose-500/20 text-rose-300',
    flagged: 'bg-amber-500/20 text-amber-300',
    cleared: 'bg-emerald-500/20 text-emerald-300',
    unreviewed: 'bg-slate-800 text-slate-300',
};
</script>

<template>
    <Head :title="`AI Use Review — ${session.title}`" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center gap-3">
                <Link
                    :href="route('staff.sessions.show', session.id)"
                    aria-label="Back to session"
                    class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-slate-800 bg-slate-900 text-slate-300 hover:text-white"
                >
                    <ArrowLeft class="h-4 w-4" />
                </Link>
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-white">AI Use Review</h1>
                    <p class="text-xs text-slate-400">{{ session.classroom_label }} · {{ session.title }}</p>
                </div>
                <button
                    type="button"
                    :disabled="scanForm.processing"
                    class="ml-auto inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-indigo-500 disabled:opacity-50"
                    @click="scan"
                >
                    <RefreshCw class="h-3.5 w-3.5" />
                    {{ scanForm.processing ? 'Checking...' : 'Check submissions' }}
                </button>
            </div>

            <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-xs leading-5 text-amber-200">
                Scores show which submissions to look at first. They do not prove AI use: a student may have pasted their own
                code from another editor. Ask the student to explain their solution before confirming. Grades are never changed automatically. Use Check submissions after a session ends to also compare
                timing, attempts, style and classmates' code. Your review decisions are kept.
            </div>

            <p v-if="!enabled" class="rounded-xl border border-slate-800 bg-slate-900/60 p-4 text-xs text-slate-300">
                AI use detection is turned off, so new submissions are not being checked.
            </p>

            <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900/60">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 px-5 py-4">
                    <h2 class="text-sm font-semibold text-white">
                        {{ showAll ? 'All checked submissions' : 'Medium, high or reviewed' }} ({{ visibleRows.length }})
                    </h2>
                    <label class="inline-flex items-center gap-2 text-xs text-slate-300">
                        <input v-model="showAll" type="checkbox" class="rounded border-slate-700 bg-slate-950" />
                        Include low scores
                    </label>
                </div>

                <p v-if="visibleRows.length === 0" class="p-10 text-center text-xs text-slate-400">
                    {{
                        rows.length === 0
                            ? 'Nothing has been checked yet. Select Check submissions to score this session, including past submissions.'
                            : 'No submissions need attention.'
                    }}
                </p>

                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-800 text-xs">
                        <thead class="bg-slate-900/90 text-left uppercase tracking-wider text-slate-400">
                            <tr>
                                <th class="px-5 py-3">Student</th>
                                <th class="px-5 py-3">Problem</th>
                                <th class="px-5 py-3">Score</th>
                                <th class="px-5 py-3">Evidence</th>
                                <th class="px-5 py-3">Review</th>
                                <th class="px-5 py-3"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/70 text-slate-300">
                            <tr v-for="row in visibleRows" :key="row.id" class="hover:bg-slate-900/80">
                                <td class="px-5 py-3.5">
                                    <p class="font-medium text-white">{{ row.student_name }}</p>
                                    <p class="font-mono text-[11px] text-slate-500">{{ row.student_nim || '—' }}</p>
                                </td>
                                <td class="px-5 py-3.5">
                                    <p>{{ row.problem_label ? `${row.problem_label}. ` : '' }}{{ row.problem_title }}</p>
                                    <p class="text-[11px] text-slate-500">
                                        {{ row.verdict }} · {{ row.total_score }} pts · {{ row.attempts }} {{ row.attempts === 1 ? 'attempt' : 'attempts' }}
                                    </p>
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="whitespace-nowrap rounded px-2 py-0.5 font-semibold capitalize" :class="levelClass[row.level]">
                                        {{ row.score }} · {{ row.level }}
                                    </span>
                                </td>
                                <td class="max-w-xs px-5 py-3.5">
                                    <p v-for="signal in row.signals" :key="signal">{{ signal }}</p>
                                    <span v-if="row.signals.length === 0" class="text-slate-500">None</span>
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="rounded px-2 py-0.5 font-medium capitalize" :class="statusClass[row.review_status]">
                                        {{ row.review_status }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-right">
                                    <Link
                                        :href="route('staff.sessions.ai-detection.show', [session.id, row.id])"
                                        class="inline-flex items-center gap-1.5 rounded-lg bg-slate-800 px-3 py-1.5 font-medium text-white transition hover:bg-indigo-600"
                                    >
                                        <Search class="h-3.5 w-3.5" />
                                        Review
                                    </Link>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AppLayout>
</template>

<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    CheckCircle2,
    FileSearch,
    GitCompare,
    Play,
    ShieldAlert,
    Users,
} from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';

interface RunHistoryItem {
    id: number;
    problem_id: number;
    problem_title: string;
    engine: string;
    status: string;
    threshold_percent: number;
    submissions_analyzed: number;
    flagged_pairs_count: number;
    triggered_by: string | null;
    created_human: string | null;
}

interface ClusterItem {
    cluster_id: number;
    size: number;
    max_similarity: number;
    students: Array<{ nim: string | null; name: string; submission_id: number }>;
}

interface PairRow {
    id: number;
    similarity_percent: number;
    similarity_score: number;
    longest_fragment: number;
    total_overlap: number;
    fragments_count: number;
    review_status: 'unreviewed' | 'cleared' | 'flagged' | 'confirmed';
    reviewer_name: string | null;
    reviewer_notes: string | null;
    student_a: { submission_id: number; nim: string | null; name: string; score: number };
    student_b: { submission_id: number; nim: string | null; name: string; score: number };
}

const props = defineProps<{
    session: {
        id: number;
        title: string;
        classroom_label: string;
        problems: Array<{ id: number; label: string; title: string }>;
    };
    driver: string;
    runs: RunHistoryItem[];
    activeRun: {
        id: number;
        problem_title: string;
        engine: string;
        status: string;
        threshold_percent: number;
        submissions_analyzed: number;
        flagged_pairs_count: number;
        summary: {
            clusters?: ClusterItem[];
            boilerplate_excluded?: boolean;
            note?: string;
            error_message?: string;
        };
        completed_at: string | null;
    } | null;
    pairs: PairRow[];
}>();

const scanForm = useForm({
    problem_id: props.session.problems[0]?.id ?? null,
    threshold_percent: 60,
});

function triggerScan(): void {
    scanForm.post(route('staff.sessions.plagiarism.run', props.session.id));
}

function selectRun(runId: number): void {
    router.get(route('staff.sessions.plagiarism.index', props.session.id), { run: runId }, { preserveScroll: true });
}

function similarityColor(percent: number): string {
    if (percent >= 85) return 'text-rose-400';
    if (percent >= 70) return 'text-amber-300';
    return 'text-sky-300';
}

function similarityBarColor(percent: number): string {
    if (percent >= 85) return 'bg-rose-500';
    if (percent >= 70) return 'bg-amber-400';
    return 'bg-sky-400';
}

function reviewBadge(status: PairRow['review_status']): string {
    switch (status) {
        case 'confirmed':
            return 'bg-rose-500/20 text-rose-300 ring-rose-500/30';
        case 'flagged':
            return 'bg-amber-500/20 text-amber-300 ring-amber-500/30';
        case 'cleared':
            return 'bg-emerald-500/20 text-emerald-300 ring-emerald-500/30';
        default:
            return 'bg-slate-800 text-slate-300 ring-slate-700';
    }
}
</script>

<template>
    <Head :title="`Plagiarism Workbench — ${session.title}`" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex items-center gap-3">
                    <Link
                        :href="route('staff.sessions.show', session.id)"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-800 bg-slate-900 text-slate-300 hover:text-white"
                    >
                        <ArrowLeft class="h-4 w-4" />
                    </Link>
                    <div>
                        <h1 class="text-2xl font-bold tracking-tight text-white">Plagiarism Workbench</h1>
                        <p class="text-xs text-slate-400">
                            {{ session.classroom_label }} · {{ session.title }} · Active engine:
                            <span class="font-mono text-indigo-300">{{ driver === 'dolos' ? 'Dolos Tree-sitter AST' : 'C/C++ Normalized Winnowing' }}</span>
                        </p>
                    </div>
                </div>

                <form
                    class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-800 bg-slate-900/70 p-3"
                    @submit.prevent="triggerScan"
                >
                    <select
                        v-model="scanForm.problem_id"
                        required
                        class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-white focus:border-indigo-500 focus:outline-none"
                    >
                        <option v-for="p in session.problems" :key="p.id" :value="p.id">
                            {{ p.label }}. {{ p.title }}
                        </option>
                    </select>

                    <div class="flex items-center gap-1.5 rounded-lg border border-slate-800 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-300">
                        <span>Threshold:</span>
                        <input
                            v-model.number="scanForm.threshold_percent"
                            type="number"
                            min="30"
                            max="99"
                            class="w-12 bg-transparent font-mono text-white focus:outline-none"
                        />
                        <span>%</span>
                    </div>

                    <button
                        type="submit"
                        :disabled="scanForm.processing || session.problems.length === 0"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white transition hover:bg-indigo-500 disabled:opacity-50"
                    >
                        <Play class="h-3.5 w-3.5" />
                        {{ scanForm.processing ? 'Scanning...' : 'Run Plagiarism Scan' }}
                    </button>
                </form>
            </div>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
                <!-- Past Scans Sidebar -->
                <aside class="space-y-3 rounded-2xl border border-slate-800 bg-slate-900/60 p-4 lg:col-span-3">
                    <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-400">Scan History</h2>

                    <div v-if="runs.length === 0" class="py-6 text-center text-xs text-slate-500">
                        No plagiarism scans run yet. Select a problem above and click "Run Plagiarism Scan".
                    </div>

                    <button
                        v-for="run in runs"
                        :key="run.id"
                        type="button"
                        class="w-full rounded-xl border p-3 text-left transition"
                        :class="activeRun?.id === run.id ? 'border-indigo-500 bg-indigo-500/10' : 'border-slate-800 bg-slate-950/60 hover:border-slate-700'"
                        @click="selectRun(run.id)"
                    >
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-semibold text-white">{{ run.problem_title }}</span>
                            <span class="font-mono text-[11px] text-slate-400">≥{{ run.threshold_percent }}%</span>
                        </div>
                        <p class="mt-1 text-[11px] text-slate-400">
                            {{ run.submissions_analyzed }} students ·
                            <strong :class="run.flagged_pairs_count > 0 ? 'text-rose-400' : 'text-emerald-400'">
                                {{ run.flagged_pairs_count }} pair(s)
                            </strong>
                        </p>
                        <p class="mt-0.5 text-[10px] text-slate-500">{{ run.engine }} · {{ run.created_human }}</p>
                    </button>
                </aside>

                <!-- Active Run Results -->
                <div class="space-y-6 lg:col-span-9">
                    <div
                        v-if="!activeRun"
                        class="rounded-2xl border border-slate-800 bg-slate-900/50 p-12 text-center"
                    >
                        <FileSearch class="mx-auto h-10 w-10 text-slate-600" />
                        <h3 class="mt-3 text-sm font-semibold text-white">Ready to analyze student submissions</h3>
                        <p class="mt-1 text-xs text-slate-400">
                            Compares each student's best submission per problem, automatically excluding starter boilerplate and ignoring renamed variables.
                        </p>
                    </div>

                    <template v-else>
                        <!-- Run Summary Banner -->
                        <div class="rounded-2xl border border-slate-800 bg-slate-900/60 p-5">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h2 class="text-base font-semibold text-white">
                                        {{ activeRun.problem_title }} (Scan #{{ activeRun.id }})
                                    </h2>
                                    <p class="text-xs text-slate-400">
                                        Analyzed {{ activeRun.submissions_analyzed }} distinct student submissions · Threshold ≥ {{ activeRun.threshold_percent }}% ·
                                        {{ activeRun.summary.boilerplate_excluded ? 'Starter boilerplate excluded' : 'Default C/C++ headers excluded' }}
                                    </p>
                                </div>
                                <span class="rounded-full bg-slate-800 px-3 py-1 font-mono text-xs text-slate-300">
                                    Engine: {{ activeRun.engine }}
                                </span>
                            </div>

                            <div
                                v-if="activeRun.summary.error_message"
                                class="mt-3 rounded-lg border border-rose-500/30 bg-rose-500/10 p-3 font-mono text-xs text-rose-200"
                            >
                                {{ activeRun.summary.error_message }}
                            </div>

                            <div
                                v-else-if="activeRun.summary.note"
                                class="mt-3 rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-200"
                            >
                                {{ activeRun.summary.note }}
                            </div>
                        </div>

                        <!-- Detected Copying Clusters -->
                        <section
                            v-if="(activeRun.summary.clusters ?? []).length > 0"
                            class="rounded-2xl border border-slate-800 bg-slate-900/60 p-5"
                        >
                            <div class="flex items-center gap-2">
                                <Users class="h-4 w-4 text-rose-400" />
                                <h3 class="text-sm font-semibold text-white">
                                    Detected Similarity Clusters ({{ activeRun.summary.clusters?.length }})
                                </h3>
                            </div>

                            <div class="mt-3 grid grid-cols-1 gap-3 md:grid-cols-2">
                                <div
                                    v-for="cluster in activeRun.summary.clusters"
                                    :key="cluster.cluster_id"
                                    class="rounded-xl border border-rose-500/20 bg-slate-950/70 p-4"
                                >
                                    <div class="flex items-center justify-between text-xs">
                                        <span class="font-semibold text-rose-300">Cluster #{{ cluster.cluster_id }} · {{ cluster.size }} Students</span>
                                        <span class="font-mono text-rose-400">Max {{ (cluster.max_similarity * 100).toFixed(1) }}%</span>
                                    </div>
                                    <div class="mt-2 flex flex-wrap gap-1.5">
                                        <span
                                            v-for="st in cluster.students"
                                            :key="st.submission_id"
                                            class="rounded bg-slate-900 px-2 py-0.5 text-[11px] text-slate-300 ring-1 ring-slate-800"
                                        >
                                            {{ st.nim ? `${st.nim} · ` : '' }}{{ st.name }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <!-- Suspicious Pairs Table -->
                        <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900/60">
                            <div class="border-b border-slate-800 px-5 py-4">
                                <h3 class="text-sm font-semibold text-white">Suspicious Pairs ({{ pairs.length }})</h3>
                            </div>

                            <div v-if="pairs.length === 0" class="p-10 text-center">
                                <CheckCircle2 class="mx-auto h-8 w-8 text-emerald-500" />
                                <p class="mt-2 text-sm font-medium text-white">No pairs above {{ activeRun.threshold_percent }}% similarity</p>
                                <p class="mt-0.5 text-xs text-slate-400">All analyzed submissions appear structurally independent.</p>
                            </div>

                            <table v-else class="min-w-full divide-y divide-slate-800 text-xs">
                                <thead class="bg-slate-900/90 text-left uppercase tracking-wider text-slate-400">
                                    <tr>
                                        <th class="px-5 py-3">Student A</th>
                                        <th class="px-5 py-3">Student B</th>
                                        <th class="px-5 py-3">Similarity</th>
                                        <th class="px-5 py-3">Review Status</th>
                                        <th class="px-5 py-3 text-right">Inspect</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-800/70">
                                    <tr v-for="pair in pairs" :key="pair.id" class="hover:bg-slate-900/80">
                                        <td class="px-5 py-3.5">
                                            <p class="font-medium text-white">{{ pair.student_a.name }}</p>
                                            <p class="font-mono text-[11px] text-slate-500">
                                                {{ pair.student_a.nim || '—' }} · {{ pair.student_a.score }} pts
                                            </p>
                                        </td>
                                        <td class="px-5 py-3.5">
                                            <p class="font-medium text-white">{{ pair.student_b.name }}</p>
                                            <p class="font-mono text-[11px] text-slate-500">
                                                {{ pair.student_b.nim || '—' }} · {{ pair.student_b.score }} pts
                                            </p>
                                        </td>
                                        <td class="px-5 py-3.5">
                                            <div class="flex items-center gap-2">
                                                <span class="font-mono text-sm font-bold" :class="similarityColor(pair.similarity_percent)">
                                                    {{ pair.similarity_percent }}%
                                                </span>
                                                <div class="h-1.5 w-20 overflow-hidden rounded-full bg-slate-800">
                                                    <div
                                                        class="h-full rounded-full"
                                                        :class="similarityBarColor(pair.similarity_percent)"
                                                        :style="{ width: `${Math.min(100, pair.similarity_percent)}%` }"
                                                    />
                                                </div>
                                            </div>
                                            <p class="mt-0.5 text-[10px] text-slate-500">
                                                {{ pair.fragments_count }} matched block(s) · max {{ pair.longest_fragment }} tokens
                                            </p>
                                        </td>
                                        <td class="px-5 py-3.5">
                                            <span
                                                class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-medium capitalize ring-1 ring-inset"
                                                :class="reviewBadge(pair.review_status)"
                                            >
                                                <ShieldAlert v-if="pair.review_status === 'confirmed'" class="h-3 w-3" />
                                                <AlertTriangle v-else-if="pair.review_status === 'flagged'" class="h-3 w-3" />
                                                {{ pair.review_status }}
                                            </span>
                                        </td>
                                        <td class="px-5 py-3.5 text-right">
                                            <Link
                                                :href="route('staff.sessions.plagiarism.compare', [session.id, pair.id])"
                                                class="inline-flex items-center gap-1.5 rounded-lg bg-slate-800 px-3 py-1.5 font-medium text-white transition hover:bg-indigo-600"
                                            >
                                                <GitCompare class="h-3.5 w-3.5" />
                                                Side-by-Side Diff
                                            </Link>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </section>
                    </template>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

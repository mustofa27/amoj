<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Bot, Code2, Download, Edit3, FileSearch, Lock, Play, Plus, RefreshCw, Trash2, X } from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';

interface SessionProblemRow {
    id: number;
    label: string;
    title: string;
    max_points: number;
}

interface ScoreRow {
    user_id: number;
    nim: string | null;
    name: string;
    checked_in_at: string | null;
    ip_address: string | null;
    scores: Record<string, { score: number | null; verdict: string | null; attempts: number }>;
    total_score: number;
}

interface RecentSubmissionRow {
    id: number;
    student_name: string;
    student_nim: string | null;
    problem_title: string;
    language_name: string;
    status: string;
    verdict: string;
    total_score: number;
    max_time_ms: number | null;
    max_memory_kb: number | null;
    submitted_human: string;
    source_code: string;
    compile_output: string | null;
}

const props = defineProps<{
    session: {
        id: number;
        classroom_id: number;
        classroom_label: string;
        title: string;
        description: string | null;
        mode: string;
        mode_label: string;
        starts_at: string;
        ends_at: string;
        is_active_now: boolean;
        is_ended: boolean;
        join_pin: string | null;
        allowed_ip_cidrs: string[];
        feedback_policy_label: string;
        allow_custom_run: boolean;
        submission_cooldown_sec: number;
        max_submissions_per_problem: number | null;
        is_published: boolean;
        problems: SessionProblemRow[];
    };
    scoreRows: ScoreRow[];
    recentSubmissions: RecentSubmissionRow[];
    availableProblems: Array<{ id: number; title: string; difficulty: string }>;
    canManageSession: boolean;
}>();

const selectedProblemId = ref<number | ''>('');
const inspectedSubmission = ref<RecentSubmissionRow | null>(null);

function attachProblem(): void {
    if (!selectedProblemId.value) {
        return;
    }
    router.post(
        route('staff.sessions.problems.attach', props.session.id),
        { problem_id: selectedProblemId.value },
        { preserveScroll: true, onSuccess: () => (selectedProblemId.value = '') }
    );
}

function rejudge(submissionId: number): void {
    router.post(route('staff.sessions.submissions.rejudge', [props.session.id, submissionId]), {}, { preserveScroll: true });
}

function detachProblem(problemId: number, title: string): void {
    if (!confirm(`Remove "${title}" from this session?`)) {
        return;
    }
    router.delete(route('staff.sessions.problems.detach', [props.session.id, problemId]), { preserveScroll: true });
}

function toggleCustomRun(): void {
    router.patch(route('staff.sessions.custom-run.toggle', props.session.id), {}, { preserveScroll: true });
}

function deleteSession(): void {
    if (!confirm(`Permanently delete "${props.session.title}" along with all its attendance, submissions, and plagiarism records?`)) {
        return;
    }
    router.delete(route('staff.sessions.destroy', props.session.id));
}

function verdictBadge(verdict: string | null): string {
    switch (verdict) {
        case 'AC':
            return 'bg-emerald-500/20 text-emerald-300';
        case 'PA':
            return 'bg-amber-500/20 text-amber-300';
        case 'WA':
        case 'TLE':
        case 'MLE':
        case 'RE':
            return 'bg-rose-500/20 text-rose-300';
        case 'CE':
            return 'bg-purple-500/20 text-purple-300';
        default:
            return 'bg-slate-800 text-slate-400';
    }
}
</script>

<template>
    <Head :title="`${session.title} — Monitor`" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div class="flex items-start gap-3">
                    <Link
                        :href="route('staff.classes.show', session.classroom_id)"
                        class="mt-0.5 inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-800 bg-slate-900 text-slate-300 hover:text-white"
                    >
                        <ArrowLeft class="h-4 w-4" />
                    </Link>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="text-2xl font-bold tracking-tight text-white">{{ session.title }}</h1>
                            <span
                                class="rounded px-2 py-0.5 text-xs font-semibold"
                                :class="session.mode === 'exam' ? 'bg-rose-500/20 text-rose-300' : 'bg-sky-500/20 text-sky-300'"
                            >
                                {{ session.mode_label }}
                            </span>
                            <span
                                class="rounded px-2 py-0.5 text-xs font-medium"
                                :class="session.allow_custom_run ? 'bg-emerald-500/15 text-emerald-300' : 'bg-slate-800 text-slate-400'"
                            >
                                Run Code: {{ session.allow_custom_run ? 'On' : 'Off' }}
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-slate-400">
                            {{ session.classroom_label }} · {{ session.starts_at }} → {{ session.ends_at }} · {{ session.feedback_policy_label }}
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <Link
                        :href="route('staff.sessions.plagiarism.index', session.id)"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-indigo-500"
                    >
                        <FileSearch class="h-3.5 w-3.5" />
                        Plagiarism Workbench
                    </Link>

                    <Link
                        :href="route('staff.sessions.ai-detection.index', session.id)"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-indigo-500"
                    >
                        <Bot class="h-3.5 w-3.5" />
                        AI Use Review
                    </Link>

                    <a
                        :href="route('staff.sessions.gradebook.csv', session.id)"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 bg-slate-900 px-3.5 py-2 text-xs font-semibold text-slate-200 transition hover:bg-slate-800"
                    >
                        <Download class="h-3.5 w-3.5" />
                        Export Gradebook CSV
                    </a>

                    <button
                        v-if="canManageSession"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border px-3.5 py-2 text-xs font-semibold transition"
                        :class="
                            session.allow_custom_run
                                ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300 hover:bg-emerald-500/20'
                                : 'border-slate-700 bg-slate-900 text-slate-300 hover:bg-slate-800'
                        "
                        @click="toggleCustomRun"
                    >
                        <Play class="h-3.5 w-3.5" />
                        {{ session.allow_custom_run ? 'Disable Run Code' : 'Enable Run Code' }}
                    </button>

                    <Link
                        v-if="canManageSession"
                        :href="route('staff.sessions.edit', session.id)"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 bg-slate-900 px-3.5 py-2 text-xs font-semibold text-slate-200 transition hover:bg-slate-800"
                    >
                        <Edit3 class="h-3.5 w-3.5" />
                        Edit Session
                    </Link>

                    <button
                        v-if="canManageSession"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-rose-500/30 bg-rose-500/10 px-3.5 py-2 text-xs font-semibold text-rose-300 transition hover:bg-rose-500/20"
                        @click="deleteSession"
                    >
                        <Trash2 class="h-3.5 w-3.5" />
                        Delete
                    </button>

                    <div
                        v-if="session.join_pin"
                        class="flex items-center gap-2 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-2 text-xs text-amber-200"
                    >
                        <Lock class="h-4 w-4" />
                        <span>Join PIN:</span>
                        <strong class="font-mono text-base tracking-widest text-white">{{ session.join_pin }}</strong>
                    </div>

                    <div v-if="availableProblems.length > 0" class="flex items-center gap-2">
                        <select
                            v-model="selectedProblemId"
                            class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white"
                        >
                            <option value="">Attach problem...</option>
                            <option v-for="p in availableProblems" :key="p.id" :value="p.id">{{ p.title }}</option>
                        </select>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 rounded-lg bg-slate-800 px-3 py-2 text-xs font-medium text-white hover:bg-indigo-600"
                            @click="attachProblem"
                        >
                            <Plus class="h-3.5 w-3.5" />
                            Attach
                        </button>
                    </div>
                </div>
            </div>

            <!-- Score Matrix (Highest-Single-Submission Scoring) -->
            <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900/60">
                <div class="border-b border-slate-800 px-6 py-4">
                    <h2 class="text-base font-semibold text-white">Live Score Matrix & Attendance</h2>
                    <p class="text-xs text-slate-400">Scores reflect each student's highest single submission per problem.</p>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-800 text-xs">
                        <thead class="bg-slate-900/90 text-left uppercase tracking-wider text-slate-400">
                            <tr>
                                <th class="px-5 py-3">NIM</th>
                                <th class="px-5 py-3">Student</th>
                                <th class="px-5 py-3">Check-In</th>
                                <th v-for="p in session.problems" :key="p.id" class="px-4 py-3 text-center">
                                    <Link
                                        :href="route('staff.problems.try', p.id)"
                                        :title="`Try ${p.title}`"
                                        class="transition hover:text-indigo-400"
                                    >
                                        {{ p.label }} ({{ p.max_points }})
                                    </Link>
                                    <button
                                        v-if="canManageSession"
                                        type="button"
                                        class="ml-1 text-slate-600 transition hover:text-rose-400"
                                        :title="`Remove ${p.title}`"
                                        @click="detachProblem(p.id, p.title)"
                                    >
                                        ×
                                    </button>
                                </th>
                                <th class="px-5 py-3 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/70">
                            <tr v-for="row in scoreRows" :key="row.user_id" class="hover:bg-slate-900/80">
                                <td class="px-5 py-3 font-mono text-indigo-300">{{ row.nim || '—' }}</td>
                                <td class="px-5 py-3 font-medium text-white">{{ row.name }}</td>
                                <td class="px-5 py-3 font-mono text-slate-400">
                                    <span v-if="row.checked_in_at" class="text-emerald-400">{{ row.checked_in_at }}</span>
                                    <span v-else class="text-slate-600">Absent</span>
                                </td>
                                <td v-for="p in session.problems" :key="p.id" class="px-4 py-3 text-center font-mono">
                                    <span
                                        v-if="row.scores[p.label]?.score !== null"
                                        class="inline-flex rounded px-2 py-0.5 font-semibold"
                                        :class="verdictBadge(row.scores[p.label]?.verdict)"
                                    >
                                        {{ row.scores[p.label]?.score }}
                                    </span>
                                    <span v-else class="text-slate-600">—</span>
                                </td>
                                <td class="px-5 py-3 text-right font-mono text-sm font-bold text-white">
                                    {{ row.total_score }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Recent Submissions Feed -->
            <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900/60">
                <div class="border-b border-slate-800 px-6 py-4">
                    <h2 class="text-base font-semibold text-white">Recent Submissions ({{ recentSubmissions.length }})</h2>
                </div>

                <div v-if="recentSubmissions.length === 0" class="p-8 text-center text-xs text-slate-500">
                    No student submissions received yet.
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-800 text-xs">
                        <thead class="bg-slate-900/90 text-left uppercase tracking-wider text-slate-400">
                            <tr>
                                <th class="px-5 py-3">#</th>
                                <th class="px-5 py-3">Student</th>
                                <th class="px-5 py-3">Problem</th>
                                <th class="px-5 py-3">Verdict / Score</th>
                                <th class="px-5 py-3">Time / Mem</th>
                                <th class="px-5 py-3">When</th>
                                <th class="px-5 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/70 text-slate-300">
                            <tr v-for="sub in recentSubmissions" :key="sub.id">
                                <td class="px-5 py-3 font-mono text-slate-500">#{{ sub.id }}</td>
                                <td class="px-5 py-3">
                                    <p class="font-medium text-white">{{ sub.student_name }}</p>
                                    <p class="font-mono text-[11px] text-slate-500">{{ sub.student_nim }}</p>
                                </td>
                                <td class="px-5 py-3">{{ sub.problem_title }}</td>
                                <td class="px-5 py-3 font-mono">
                                    <span class="rounded px-2 py-0.5 font-semibold" :class="verdictBadge(sub.verdict)">
                                        {{ sub.verdict }} · {{ sub.total_score }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 font-mono text-slate-400">
                                    {{ sub.max_time_ms ?? 0 }}ms · {{ Math.round((sub.max_memory_kb ?? 0) / 1024) }}MB
                                </td>
                                <td class="px-5 py-3 text-slate-400">{{ sub.submitted_human }}</td>
                                <td class="px-5 py-3 text-right">
                                    <button
                                        type="button"
                                        class="mr-2 inline-flex items-center gap-1 rounded bg-slate-800 px-2.5 py-1 text-slate-200 hover:bg-indigo-600"
                                        @click="inspectedSubmission = sub"
                                    >
                                        <Code2 class="h-3.5 w-3.5" />
                                        Code
                                    </button>
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded border border-slate-700 px-2 py-1 text-slate-300 hover:bg-slate-800"
                                        @click="rejudge(sub.id)"
                                    >
                                        <RefreshCw class="h-3 w-3" />
                                        Rejudge
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Code Inspection Modal -->
            <div
                v-if="inspectedSubmission"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4"
                @click.self="inspectedSubmission = null"
            >
                <div class="max-h-[85vh] w-full max-w-4xl overflow-hidden rounded-2xl border border-slate-700 bg-slate-900 shadow-2xl">
                    <div class="flex items-center justify-between border-b border-slate-800 px-5 py-3.5">
                        <div>
                            <h3 class="text-sm font-semibold text-white">
                                Submission #{{ inspectedSubmission.id }} — {{ inspectedSubmission.student_name }} ({{ inspectedSubmission.language_name }})
                            </h3>
                            <p class="text-xs text-slate-400">
                                {{ inspectedSubmission.problem_title }} · {{ inspectedSubmission.verdict }} ({{ inspectedSubmission.total_score }} pts)
                            </p>
                        </div>
                        <button type="button" class="text-slate-400 hover:text-white" @click="inspectedSubmission = null">
                            <X class="h-5 w-5" />
                        </button>
                    </div>
                    <div class="max-h-[70vh] overflow-y-auto p-5">
                        <pre class="overflow-x-auto rounded-xl border border-slate-800 bg-slate-950 p-4 font-mono text-xs text-slate-200">{{ inspectedSubmission.source_code }}</pre>
                        <div v-if="inspectedSubmission.compile_output" class="mt-4 rounded-xl border border-purple-500/30 bg-purple-500/10 p-4">
                            <p class="text-xs font-semibold text-purple-300">Compiler Output</p>
                            <pre class="mt-1 overflow-x-auto font-mono text-xs text-purple-100">{{ inspectedSubmission.compile_output }}</pre>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

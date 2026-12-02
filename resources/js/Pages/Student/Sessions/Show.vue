<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Clock, Code2 } from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';

interface SessionProblemCard {
    id: number;
    label: string;
    title: string;
    difficulty: string;
    max_points: number;
    time_limit_ms: number;
    memory_limit_kb: number;
    best_score: number | null;
    best_verdict: string | null;
    attempts: number;
}

const props = defineProps<{
    session: {
        id: number;
        title: string;
        description: string | null;
        course_label: string;
        mode: string;
        mode_label: string;
        starts_at: string;
        ends_at: string;
        is_upcoming: boolean;
        is_ended: boolean;
        feedback_policy_label: string;
        allow_custom_run: boolean;
        problems: SessionProblemCard[];
    };
}>();

const countdown = ref('');
let timer: number | null = null;

function updateCountdown(): void {
    const target = new Date(props.session.is_upcoming ? props.session.starts_at : props.session.ends_at).getTime();
    const diff = target - Date.now();
    if (diff <= 0) {
        countdown.value = props.session.is_upcoming ? 'Starting...' : 'Ended';
        return;
    }
    const hrs = Math.floor(diff / 3600000);
    const mins = Math.floor((diff % 3600000) / 60000);
    const secs = Math.floor((diff % 60000) / 1000);
    countdown.value = `${String(hrs).padStart(2, '0')}:${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
}

onMounted(() => {
    updateCountdown();
    timer = window.setInterval(updateCountdown, 1000);
});

onBeforeUnmount(() => {
    if (timer) {
        window.clearInterval(timer);
    }
});
</script>

<template>
    <Head :title="session.title" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-3">
                    <Link
                        :href="route('student.sessions.index')"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-800 bg-slate-900 text-slate-300 hover:text-white"
                    >
                        <ArrowLeft class="h-4 w-4" />
                    </Link>
                    <div>
                        <div class="flex items-center gap-2">
                            <h1 class="text-2xl font-bold tracking-tight text-white">{{ session.title }}</h1>
                            <span
                                class="rounded px-2 py-0.5 text-xs font-semibold"
                                :class="session.mode === 'exam' ? 'bg-rose-500/20 text-rose-300' : 'bg-sky-500/20 text-sky-300'"
                            >
                                {{ session.mode_label }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-400">
                            {{ session.course_label }} · {{ session.feedback_policy_label }}
                        </p>
                    </div>
                </div>

                <div class="inline-flex items-center gap-2 self-start rounded-xl border border-slate-800 bg-slate-900 px-4 py-2 font-mono text-sm text-indigo-300">
                    <Clock class="h-4 w-4" />
                    <span>{{ session.is_upcoming ? 'Starts in' : (session.is_ended ? 'Status:' : 'Time Left:') }}</span>
                    <strong class="text-white">{{ countdown }}</strong>
                </div>
            </div>

            <!-- Mobile Problem Cards (< md) -->
            <div class="space-y-3 md:hidden">
                <div
                    v-for="p in session.problems"
                    :key="p.id"
                    class="rounded-2xl border border-slate-800 bg-slate-900/60 p-4"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-2.5">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-indigo-500/15 font-mono text-sm font-bold text-indigo-300">
                                {{ p.label }}
                            </span>
                            <div>
                                <p class="text-sm font-semibold text-white">{{ p.title }}</p>
                                <p class="text-xs text-slate-400">
                                    {{ p.difficulty }} · {{ p.max_points }} pts · {{ (p.time_limit_ms / 1000).toFixed(1) }}s
                                </p>
                            </div>
                        </div>

                        <span
                            v-if="p.best_score !== null"
                            class="shrink-0 rounded px-2 py-0.5 font-mono text-xs font-semibold"
                            :class="p.best_verdict === 'AC' ? 'bg-emerald-500/20 text-emerald-300' : 'bg-amber-500/20 text-amber-300'"
                        >
                            {{ p.best_score }}/{{ p.max_points }}
                        </span>
                        <span
                            v-else-if="p.best_verdict === 'SUBMITTED'"
                            class="shrink-0 rounded bg-indigo-500/20 px-2 py-0.5 font-mono text-xs text-indigo-300"
                        >
                            Sent
                        </span>
                    </div>

                    <div class="mt-4">
                        <Link
                            v-if="!session.is_upcoming"
                            :href="route('student.ide.solve', [session.id, p.id])"
                            class="flex w-full items-center justify-center gap-2 rounded-xl bg-indigo-600 py-2.5 text-xs font-semibold text-white active:bg-indigo-500"
                        >
                            <Code2 class="h-4 w-4" />
                            Open Code Editor
                        </Link>
                        <p v-else class="text-center text-xs text-slate-500">Locked until session starts</p>
                    </div>
                </div>
            </div>

            <!-- Desktop Table (md+) -->
            <div class="hidden overflow-hidden rounded-2xl border border-slate-800 bg-slate-900/60 md:block">
                <table class="min-w-full divide-y divide-slate-800 text-sm">
                    <thead class="bg-slate-900/90 text-left text-xs uppercase tracking-wider text-slate-400">
                        <tr>
                            <th class="px-5 py-3.5">Code</th>
                            <th class="px-5 py-3.5">Problem</th>
                            <th class="px-5 py-3.5">Limits</th>
                            <th class="px-5 py-3.5">Best Score</th>
                            <th class="px-5 py-3.5 text-right">Workspace</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80">
                        <tr v-for="p in session.problems" :key="p.id" class="hover:bg-slate-900/80">
                            <td class="px-5 py-4 font-mono text-base font-bold text-indigo-400">{{ p.label }}</td>
                            <td class="px-5 py-4">
                                <p class="font-semibold text-white">{{ p.title }}</p>
                                <p class="text-xs text-slate-400">{{ p.difficulty }} · Max {{ p.max_points }} pts</p>
                            </td>
                            <td class="px-5 py-4 font-mono text-xs text-slate-400">
                                {{ (p.time_limit_ms / 1000).toFixed(1) }}s · {{ Math.round(p.memory_limit_kb / 1024) }}MB
                            </td>
                            <td class="px-5 py-4 font-mono text-xs">
                                <span
                                    v-if="p.best_score !== null"
                                    class="rounded px-2 py-0.5 font-semibold"
                                    :class="p.best_verdict === 'AC' ? 'bg-emerald-500/20 text-emerald-300' : 'bg-amber-500/20 text-amber-300'"
                                >
                                    {{ p.best_score }} / {{ p.max_points }} ({{ p.best_verdict }})
                                </span>
                                <span v-else-if="p.best_verdict === 'SUBMITTED'" class="rounded bg-indigo-500/20 px-2 py-0.5 text-indigo-300">
                                    Submitted ({{ p.attempts }})
                                </span>
                                <span v-else class="text-slate-600">Not attempted</span>
                            </td>
                            <td class="px-5 py-4 text-right">
                                <Link
                                    v-if="!session.is_upcoming"
                                    :href="route('student.ide.solve', [session.id, p.id])"
                                    class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white transition hover:bg-indigo-500"
                                >
                                    <Code2 class="h-3.5 w-3.5" />
                                    Open IDE
                                </Link>
                                <span v-else class="text-xs text-slate-500">Locked until start</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>

<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CalendarClock, CheckCircle2, Code2, Lock } from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';

interface StudentSessionCard {
    id: number;
    title: string;
    course_code: string;
    course_name: string;
    class_name: string;
    mode: string;
    mode_label: string;
    starts_display: string;
    ends_display: string;
    status: 'upcoming' | 'active' | 'ended';
    requires_pin: boolean;
    checked_in: boolean;
    problems_count: number;
}

defineProps<{
    sessions: StudentSessionCard[];
}>();
</script>

<template>
    <Head title="My Labs & Exams" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-white">My Lab Practicums & Exams</h1>
                <p class="mt-1 text-sm text-slate-400">
                    Open an active lab or exam session to write, test, and submit your C/C++ solutions.
                </p>
            </div>

            <div v-if="sessions.length === 0" class="rounded-2xl border border-slate-800 bg-slate-900/50 p-12 text-center">
                <CalendarClock class="mx-auto h-10 w-10 text-slate-600" />
                <h2 class="mt-3 text-sm font-semibold text-white">No sessions assigned yet</h2>
                <p class="mt-1 text-xs text-slate-400">You will see your lab practicums and exams here once your lecturer schedules them.</p>
            </div>

            <div v-else class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div
                    v-for="s in sessions"
                    :key="s.id"
                    class="flex flex-col justify-between rounded-2xl border border-slate-800 bg-slate-900/60 p-6"
                >
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <span
                                class="rounded px-2 py-0.5 text-xs font-semibold"
                                :class="s.mode === 'exam' ? 'bg-rose-500/20 text-rose-300' : 'bg-sky-500/20 text-sky-300'"
                            >
                                {{ s.mode_label }}
                            </span>
                            <span
                                class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                                :class="
                                    s.status === 'active'
                                        ? 'bg-emerald-500/20 text-emerald-300'
                                        : s.status === 'upcoming'
                                          ? 'bg-indigo-500/20 text-indigo-300'
                                          : 'bg-slate-800 text-slate-400'
                                "
                            >
                                {{ s.status === 'active' ? 'Live Now' : s.status === 'upcoming' ? 'Upcoming' : 'Ended' }}
                            </span>
                        </div>

                        <h2 class="mt-3 text-lg font-semibold text-white">{{ s.title }}</h2>
                        <p class="mt-0.5 text-xs text-slate-400">
                            {{ s.course_code }} — {{ s.course_name }} ({{ s.class_name }})
                        </p>
                        <p class="mt-2 font-mono text-xs text-slate-500">
                            {{ s.starts_display }} → {{ s.ends_display }} · {{ s.problems_count }} problem(s)
                        </p>
                    </div>

                    <div class="mt-5 flex items-center justify-between border-t border-slate-800 pt-4">
                        <span v-if="s.checked_in" class="inline-flex items-center gap-1 text-xs text-emerald-400">
                            <CheckCircle2 class="h-3.5 w-3.5" />
                            Checked In
                        </span>
                        <span v-else-if="s.requires_pin" class="inline-flex items-center gap-1 text-xs text-amber-300">
                            <Lock class="h-3.5 w-3.5" />
                            Requires PIN
                        </span>
                        <span v-else class="text-xs text-slate-500">Open Access</span>

                        <Link
                            :href="route('student.sessions.show', s.id)"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-indigo-500"
                        >
                            <Code2 class="h-3.5 w-3.5" />
                            {{ s.status === 'ended' ? 'Review Results' : 'Enter Session' }}
                        </Link>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

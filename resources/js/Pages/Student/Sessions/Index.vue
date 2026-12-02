<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { CalendarClock, CheckCircle2, Code2, GraduationCap, KeyRound, Lock, Plus } from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';

interface EnrolledClassItem {
    id: number;
    course_code: string;
    course_name: string;
    name: string;
    semester: string;
    lecturer_name: string;
}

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
    enrolledClasses: EnrolledClassItem[];
    sessions: StudentSessionCard[];
}>();

const joinForm = useForm({
    join_code: '',
});

function submitJoin(): void {
    joinForm.post(route('student.classes.join'), {
        preserveScroll: true,
        onSuccess: () => joinForm.reset('join_code'),
    });
}
</script>

<template>
    <Head title="My Labs & Exams" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-white">My Lab Practicums & Exams</h1>
                    <p class="mt-1 text-sm text-slate-400">
                        Join a class with your lecturer's code, then open an active lab or exam to code and submit.
                    </p>
                </div>

                <!-- Join a Class by Code -->
                <form
                    class="flex flex-col gap-2 rounded-xl border border-slate-800 bg-slate-900/70 p-3 sm:flex-row sm:items-start"
                    @submit.prevent="submitJoin"
                >
                    <div>
                        <div class="relative">
                            <KeyRound class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-500" />
                            <input
                                v-model="joinForm.join_code"
                                type="text"
                                required
                                maxlength="16"
                                placeholder="Enter Class Join Code"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 py-2.5 pr-3 pl-9 font-mono text-base tracking-widest text-white uppercase placeholder-slate-500 focus:border-indigo-500 focus:outline-none sm:w-52 sm:py-2 sm:text-xs"
                            />
                        </div>
                        <p v-if="joinForm.errors.join_code" class="mt-1 text-[11px] text-rose-400">
                            {{ joinForm.errors.join_code }}
                        </p>
                    </div>

                    <button
                        type="submit"
                        :disabled="joinForm.processing"
                        class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-indigo-500 disabled:opacity-60"
                    >
                        <Plus class="h-3.5 w-3.5" />
                        {{ joinForm.processing ? 'Joining...' : 'Join Class' }}
                    </button>
                </form>
            </div>

            <!-- Enrolled Classes Strip -->
            <section v-if="enrolledClasses.length > 0" class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-400">
                    <GraduationCap class="h-4 w-4 text-indigo-400" />
                    My Classes:
                </span>
                <span
                    v-for="cls in enrolledClasses"
                    :key="cls.id"
                    class="inline-flex items-center gap-1.5 rounded-full border border-slate-800 bg-slate-900/80 px-3 py-1 text-xs text-slate-200"
                >
                    <span class="font-mono font-semibold text-indigo-300">{{ cls.course_code }}</span>
                    <span>{{ cls.name }}</span>
                    <span class="text-slate-500">· {{ cls.semester }}</span>
                </span>
            </section>

            <div v-if="sessions.length === 0" class="rounded-2xl border border-slate-800 bg-slate-900/50 p-12 text-center">
                <CalendarClock class="mx-auto h-10 w-10 text-slate-600" />
                <h2 class="mt-3 text-sm font-semibold text-white">
                    {{ enrolledClasses.length === 0 ? 'You have not joined any class yet' : 'No sessions assigned yet' }}
                </h2>
                <p class="mt-1 text-xs text-slate-400">
                    {{
                        enrolledClasses.length === 0
                            ? 'Ask your lecturer for the 8-character Class Join Code and enter it above.'
                            : 'You will see your lab practicums and exams here once your lecturer schedules them.'
                    }}
                </p>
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

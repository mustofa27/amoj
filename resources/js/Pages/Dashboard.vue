<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    BookOpenCheck,
    CalendarClock,
    Code2,
    Cpu,
    GraduationCap,
    Server,
    Terminal,
    Users,
} from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { DashboardStats, LanguageItem, SharedPageProps } from '@/types';

defineProps<{
    activeLanguages: LanguageItem[];
    stats: DashboardStats | null;
    judge0ConfiguredUrl: string;
}>();

const page = usePage<SharedPageProps>();
const user = computed(() => page.props.auth.user);
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout>
        <div class="space-y-8">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-white">
                        Welcome back, {{ user?.name }}
                    </h1>
                    <p class="mt-1 text-sm text-slate-400">
                        {{
                            user?.is_staff
                                ? 'Manage your classes, lab practicums, timed exams, problem bank, and plagiarism reviews.'
                                : 'Access your enrolled classes, lab practicums, and timed exams.'
                        }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        v-if="user?.role === 'student'"
                        :href="route('student.sessions.index')"
                        class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-indigo-500"
                    >
                        <CalendarClock class="h-4 w-4" />
                        Open My Labs & Exams
                    </Link>

                    <Link
                        v-if="user?.is_staff"
                        :href="route('staff.classes.index')"
                        class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-indigo-500"
                    >
                        <GraduationCap class="h-4 w-4" />
                        Manage Classes & Exams
                    </Link>

                    <Link
                        v-if="user?.is_staff"
                        :href="route('staff.problems.index')"
                        class="inline-flex items-center gap-2 rounded-lg border border-slate-700 bg-slate-900 px-4 py-2 text-sm font-medium text-slate-200 transition hover:bg-slate-800"
                    >
                        <BookOpenCheck class="h-4 w-4" />
                        Problem Bank
                    </Link>

                    <Link
                        v-if="user?.role === 'lecturer'"
                        :href="route('admin.languages.index')"
                        class="inline-flex items-center gap-2 rounded-lg border border-slate-700 bg-slate-900 px-4 py-2 text-sm font-medium text-slate-200 transition hover:bg-slate-800"
                    >
                        <Cpu class="h-4 w-4" />
                        Manage Languages
                    </Link>

                    <Link
                        :href="route('playground.index')"
                        class="inline-flex items-center gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-2 text-sm font-medium text-emerald-300 transition hover:bg-emerald-500/20"
                    >
                        <Terminal class="h-4 w-4" />
                        Code Playground
                    </Link>
                </div>
            </div>

            <div v-if="stats" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
                    <div class="flex items-center justify-between text-slate-400">
                        <span class="text-xs font-medium uppercase tracking-wider">Students</span>
                        <GraduationCap class="h-4 w-4 text-emerald-400" />
                    </div>
                    <p class="mt-3 text-3xl font-bold text-white">{{ stats.students }}</p>
                </div>

                <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
                    <div class="flex items-center justify-between text-slate-400">
                        <span class="text-xs font-medium uppercase tracking-wider">Teaching Assistants</span>
                        <Users class="h-4 w-4 text-amber-400" />
                    </div>
                    <p class="mt-3 text-3xl font-bold text-white">{{ stats.tas }}</p>
                </div>

                <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
                    <div class="flex items-center justify-between text-slate-400">
                        <span class="text-xs font-medium uppercase tracking-wider">Problems in Bank</span>
                        <BookOpenCheck class="h-4 w-4 text-indigo-400" />
                    </div>
                    <p class="mt-3 text-3xl font-bold text-white">{{ stats.problems }}</p>
                </div>

                <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
                    <div class="flex items-center justify-between text-slate-400">
                        <span class="text-xs font-medium uppercase tracking-wider">Judge Sandbox</span>
                        <Server class="h-4 w-4 text-sky-400" />
                    </div>
                    <p class="mt-3 truncate font-mono text-xs text-slate-300">{{ judge0ConfiguredUrl }}</p>
                    <p class="mt-1 text-[11px] text-slate-500">{{ stats.active_languages }} active language(s)</p>
                </div>
            </div>

            <!-- Student Quick Launch Card -->
            <section
                v-if="user?.role === 'student'"
                class="rounded-2xl border border-indigo-500/30 bg-indigo-500/10 p-6"
            >
                <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-base font-semibold text-white">Ready for your Lab Practicum or Exam?</h2>
                        <p class="mt-1 text-xs text-slate-300">
                            Enter your lecturer's Class Join Code or open any active coding session from your workspace.
                        </p>
                    </div>
                    <Link
                        :href="route('student.sessions.index')"
                        class="inline-flex items-center justify-center gap-2 self-start rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-indigo-500 sm:self-auto"
                    >
                        <Code2 class="h-4 w-4" />
                        Go to My Labs & Exams
                    </Link>
                </div>
            </section>

            <section class="rounded-2xl border border-slate-800 bg-slate-900/50 p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-base font-semibold text-white">Enabled Programming Languages</h2>
                        <p class="mt-0.5 text-xs text-slate-400">
                            Available compilers and flags for lab practicums and exams.
                        </p>
                    </div>
                </div>

                <div class="mt-5 grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div
                        v-for="lang in activeLanguages"
                        :key="lang.id"
                        class="rounded-xl border border-slate-800 bg-slate-950/70 p-4"
                    >
                        <div class="flex items-center justify-between">
                            <span class="font-medium text-white">{{ lang.name }}</span>
                            <span class="rounded bg-indigo-500/15 px-2 py-0.5 font-mono text-xs text-indigo-300">
                                Judge0 #{{ lang.judge0_id }}
                            </span>
                        </div>
                        <p class="mt-2 font-mono text-xs text-slate-400">
                            {{ lang.compiler_flags || 'Default flags' }}
                        </p>
                    </div>
                </div>
            </section>
        </div>
    </AppLayout>
</template>

<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    BookOpenCheck,
    Code2,
    Cpu,
    FileSearch,
    GraduationCap,
    Server,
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

const roadmapModules = [
    {
        phase: 'Phase 2',
        title: 'Problem Bank & Reference Validator',
        description: 'Markdown + KaTeX statements, IOI subtasks, ZIP test-case uploads, and Judge0 model-solution verification.',
        icon: BookOpenCheck,
    },
    {
        phase: 'Phase 3',
        title: 'Lab Practicums, Timed Exams & Monaco IDE',
        description: 'Class enrollment, Lab vs Exam session modes (PIN/IP lock, custom input runner, live subtask verdicts).',
        icon: Code2,
    },
    {
        phase: 'Phase 4',
        title: 'AST Plagiarism Workbench & Gradebook',
        description: 'Dolos C/C++ Tree-sitter similarity detection with boilerplate filtering, side-by-side diff, and CSV/XLSX export.',
        icon: FileSearch,
    },
];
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
                        Problem Bank, IOI Subtasks, ZIP test-case uploads, and Judge0 Reference Validation are ready.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        v-if="user?.role === 'student'"
                        :href="route('student.sessions.index')"
                        class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-indigo-500"
                    >
                        <Code2 class="h-4 w-4" />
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
                        <span class="text-xs font-medium uppercase tracking-wider">Active Compilers</span>
                        <Code2 class="h-4 w-4 text-indigo-400" />
                    </div>
                    <p class="mt-3 text-3xl font-bold text-white">{{ stats.active_languages }}</p>
                </div>

                <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
                    <div class="flex items-center justify-between text-slate-400">
                        <span class="text-xs font-medium uppercase tracking-wider">Judge0 Sandbox</span>
                        <Server class="h-4 w-4 text-sky-400" />
                    </div>
                    <p class="mt-3 truncate font-mono text-xs text-slate-300">{{ judge0ConfiguredUrl }}</p>
                    <p class="mt-1 text-[11px] text-slate-500">Run <code class="text-slate-300">php artisan judge0:ping --smoke-test</code></p>
                </div>
            </div>

            <section class="rounded-2xl border border-slate-800 bg-slate-900/50 p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-base font-semibold text-white">Enabled Programming Languages</h2>
                        <p class="mt-0.5 text-xs text-slate-400">
                            Backed by Judge0 CE — lecturers can toggle additional languages anytime.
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

            <section class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <div
                    v-for="mod in roadmapModules"
                    :key="mod.phase"
                    class="rounded-xl border border-slate-800/80 bg-slate-900/40 p-5"
                >
                    <div class="flex items-center justify-between">
                        <span class="rounded-full bg-slate-800 px-2.5 py-0.5 text-[11px] font-semibold text-slate-300">
                            {{ mod.phase }}
                        </span>
                        <component :is="mod.icon" class="h-4 w-4 text-slate-500" />
                    </div>
                    <h3 class="mt-3 text-sm font-semibold text-white">{{ mod.title }}</h3>
                    <p class="mt-1.5 text-xs leading-relaxed text-slate-400">{{ mod.description }}</p>
                </div>
            </section>
        </div>
    </AppLayout>
</template>

<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    BookOpenCheck,
    Code2,
    Cpu,
    FileSearch,
    Lock,
    ShieldCheck,
    Smartphone,
    Terminal,
} from 'lucide-vue-next';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import type { SharedPageProps } from '@/types';

defineProps<{
    ssoEnabled: boolean;
    allowLocalLogin: boolean;
    activeLanguages: string[];
    highlights: {
        problems: number;
        classes: number;
    };
}>();

const page = usePage<SharedPageProps>();
const user = computed(() => page.props.auth.user);

const features = [
    {
        title: 'Sandboxed C & C++ Judging',
        description: 'Isolated execution with IOI-style subtasks, partial scoring, strict time/memory limits, and instant compiler diagnostics.',
        icon: Cpu,
        accent: 'text-indigo-400 bg-indigo-500/15 ring-indigo-500/30',
    },
    {
        title: 'Lab Practicums & Timed Exams',
        description: 'Join classes with a code, run custom inputs during labs, or lock down exams with PIN attendance and campus IP guards.',
        icon: Lock,
        accent: 'text-emerald-400 bg-emerald-500/15 ring-emerald-500/30',
    },
    {
        title: 'Laptop & Mobile Phone Ready',
        description: 'VS Code Monaco Editor on laptops and a touch-friendly C/C++ editor with a 1-tap quick-symbol bar on Android & iOS phones.',
        icon: Smartphone,
        accent: 'text-sky-400 bg-sky-500/15 ring-sky-500/30',
    },
    {
        title: 'Plagiarism & Gradebook Suite',
        description: 'AST & normalized token similarity detection with boilerplate filtering, side-by-side diff review, and 1-click CSV gradebooks.',
        icon: FileSearch,
        accent: 'text-amber-400 bg-amber-500/15 ring-amber-500/30',
    },
];
</script>

<template>
    <Head title="Informatics Engineering Online Judge" />

    <div class="flex min-h-screen flex-col bg-slate-950 text-slate-100">
        <!-- Top Navigation -->
        <header class="sticky top-0 z-30 border-b border-slate-800/80 bg-slate-950/90 backdrop-blur">
            <div class="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6 lg:px-8">
                <Link :href="route('home')" class="flex items-center gap-2.5">
                    <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-indigo-600/20 text-indigo-400 ring-1 ring-indigo-500/40">
                        <Terminal class="h-5 w-5" />
                    </div>
                    <div class="leading-tight">
                        <span class="block text-sm font-bold tracking-wide text-white">AMOJ</span>
                        <span class="hidden text-[11px] text-slate-400 sm:block">Informatics Online Judge</span>
                    </div>
                </Link>

                <div class="flex items-center gap-2.5">
                    <ThemeToggle />

                    <template v-if="user">
                        <Link
                            :href="route('dashboard')"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-indigo-500 sm:text-sm"
                        >
                            Open Dashboard
                            <ArrowRight class="h-4 w-4" />
                        </Link>
                    </template>
                    <template v-else>
                        <a
                            v-if="ssoEnabled"
                            :href="route('sso.redirect')"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-indigo-500 sm:px-4 sm:text-sm"
                        >
                            <ShieldCheck class="h-4 w-4" />
                            Poltera SSO
                        </a>
                        <Link
                            v-if="allowLocalLogin || !ssoEnabled"
                            :href="route('login')"
                            class="inline-flex items-center gap-1.5 rounded-lg px-3.5 py-2 text-xs font-semibold transition sm:px-4 sm:text-sm"
                            :class="ssoEnabled ? 'border border-slate-700 bg-slate-900 text-slate-200 hover:bg-slate-800' : 'bg-indigo-600 text-white hover:bg-indigo-500'"
                        >
                            Sign In
                        </Link>
                    </template>
                </div>
            </div>
        </header>

        <!-- Hero Section -->
        <main class="flex-1">
            <section class="relative overflow-hidden border-b border-slate-800/80">
                <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_top,rgba(99,102,241,0.16),transparent_60%)]" />

                <div class="relative mx-auto grid max-w-6xl grid-cols-1 items-center gap-10 px-4 py-14 sm:px-6 sm:py-20 lg:grid-cols-12 lg:px-8">
                    <div class="space-y-6 lg:col-span-7">
                        <div class="inline-flex items-center gap-2 rounded-full border border-indigo-500/30 bg-indigo-500/10 px-3 py-1 text-xs font-medium text-indigo-300">
                            <Code2 class="h-3.5 w-3.5" />
                            Informatics Engineering Lab & Exam Platform
                        </div>

                        <h1 class="text-3xl font-extrabold tracking-tight text-white sm:text-5xl sm:leading-tight">
                            Learn programming from
                            <span class="bg-gradient-to-r from-indigo-400 to-sky-400 bg-clip-text text-transparent">
                                basic syntax to algorithms.
                            </span>
                        </h1>

                        <p class="max-w-xl text-sm leading-relaxed text-slate-400 sm:text-base">
                            Write, test, and submit C and C++ solutions in real time for weekly lab practicums and timed exams —
                            built for both laptops and mobile phones with automated subtask grading.
                        </p>

                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                            <template v-if="user">
                                <Link
                                    :href="user.role === 'student' ? route('student.sessions.index') : route('staff.classes.index')"
                                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 px-6 py-3 text-sm font-semibold text-white transition hover:bg-indigo-500"
                                >
                                    {{ user.role === 'student' ? 'Go to My Labs & Exams' : 'Manage Classes & Sessions' }}
                                    <ArrowRight class="h-4 w-4" />
                                </Link>
                                <Link
                                    :href="route('dashboard')"
                                    class="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-700 bg-slate-900 px-6 py-3 text-sm font-semibold text-slate-200 transition hover:bg-slate-800"
                                >
                                    Dashboard
                                </Link>
                            </template>
                            <template v-else>
                                <a
                                    v-if="ssoEnabled"
                                    :href="route('sso.redirect')"
                                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 px-6 py-3 text-sm font-semibold text-white transition hover:bg-indigo-500"
                                >
                                    <ShieldCheck class="h-4 w-4" />
                                    Sign in with Poltera SSO
                                </a>
                                <Link
                                    v-if="allowLocalLogin || !ssoEnabled"
                                    :href="route('login')"
                                    class="inline-flex items-center justify-center gap-2 rounded-xl px-6 py-3 text-sm font-semibold transition"
                                    :class="ssoEnabled ? 'border border-slate-700 bg-slate-900 text-slate-200 hover:bg-slate-800' : 'bg-indigo-600 text-white hover:bg-indigo-500'"
                                >
                                    Sign in with Email / NIM
                                    <ArrowRight class="h-4 w-4" />
                                </Link>
                            </template>
                        </div>

                        <div class="flex flex-wrap items-center gap-x-6 gap-y-2 pt-2 text-xs text-slate-400">
                            <span class="inline-flex items-center gap-1.5">
                                <BookOpenCheck class="h-4 w-4 text-emerald-400" />
                                {{ highlights.problems }} Curriculum Problems
                            </span>
                            <span v-if="activeLanguages.length > 0" class="inline-flex items-center gap-1.5">
                                <Terminal class="h-4 w-4 text-indigo-400" />
                                {{ activeLanguages.join(' · ') }}
                            </span>
                        </div>
                    </div>

                    <!-- Code Preview Card -->
                    <div class="lg:col-span-5">
                        <div class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900/90 shadow-2xl shadow-indigo-950/30">
                            <div class="flex items-center justify-between border-b border-slate-800 bg-slate-900 px-4 py-2.5 text-xs">
                                <div class="flex items-center gap-1.5">
                                    <span class="h-2.5 w-2.5 rounded-full bg-rose-500/70" />
                                    <span class="h-2.5 w-2.5 rounded-full bg-amber-500/70" />
                                    <span class="h-2.5 w-2.5 rounded-full bg-emerald-500/70" />
                                    <span class="ml-2 font-mono text-slate-400">solution.cpp</span>
                                </div>
                                <span class="rounded bg-emerald-500/15 px-2 py-0.5 font-mono text-[11px] font-semibold text-emerald-300">
                                    AC · 100/100
                                </span>
                            </div>
                            <pre class="overflow-x-auto bg-slate-950 p-4 font-mono text-xs leading-6 text-slate-300"><code><span class="text-indigo-400">#include</span> &lt;iostream&gt;
<span class="text-indigo-400">using namespace</span> std;

<span class="text-sky-400">int</span> main() {
    <span class="text-sky-400">long long</span> a, b;
    <span class="text-indigo-400">if</span> (cin &gt;&gt; a &gt;&gt; b) {
        cout &lt;&lt; (a + b) &lt;&lt; <span class="text-emerald-300">'\n'</span>;
    }
    <span class="text-indigo-400">return</span> <span class="text-amber-300">0</span>;
}</code></pre>
                            <div class="grid grid-cols-2 gap-2 border-t border-slate-800 bg-slate-900/70 p-3 font-mono text-[11px]">
                                <div class="flex items-center justify-between rounded-lg bg-slate-950 px-3 py-1.5">
                                    <span class="text-slate-400">Subtask 1</span>
                                    <span class="font-semibold text-emerald-300">40/40 AC</span>
                                </div>
                                <div class="flex items-center justify-between rounded-lg bg-slate-950 px-3 py-1.5">
                                    <span class="text-slate-400">Subtask 2</span>
                                    <span class="font-semibold text-emerald-300">60/60 AC</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Feature Grid -->
            <section class="mx-auto max-w-6xl px-4 py-14 sm:px-6 lg:px-8">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div
                        v-for="feat in features"
                        :key="feat.title"
                        class="rounded-2xl border border-slate-800 bg-slate-900/50 p-5"
                    >
                        <div class="inline-flex h-10 w-10 items-center justify-center rounded-xl ring-1 ring-inset" :class="feat.accent">
                            <component :is="feat.icon" class="h-5 w-5" />
                        </div>
                        <h2 class="mt-4 text-sm font-semibold text-white">{{ feat.title }}</h2>
                        <p class="mt-1.5 text-xs leading-relaxed text-slate-400">{{ feat.description }}</p>
                    </div>
                </div>
            </section>
        </main>

        <!-- Footer -->
        <footer class="border-t border-slate-800/80 py-6 text-center text-xs text-slate-500">
            <div class="mx-auto max-w-6xl px-4">
                AMOJ · Informatics Engineering Online Judge
            </div>
        </footer>
    </div>
</template>

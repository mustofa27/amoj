<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import {
    ArrowLeft,
    BookOpen,
    Check,
    CloudCheck,
    Code2,
    Copy,
    FileCode2,
    Play,
    RotateCcw,
    Send,
    Terminal,
} from 'lucide-vue-next';
import MarkdownMath from '@/Components/MarkdownMath.vue';
import MobileCodeEditor from '@/Components/MobileCodeEditor.vue';
import MonacoCodeEditor from '@/Components/MonacoCodeEditor.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import type { LanguageItem, SharedPageProps } from '@/types';

interface SampleCase {
    index: number;
    name: string;
    input: string;
    output: string;
}

interface DryRunCaseResult {
    test_case_id: number;
    name: string;
    verdict: string;
    time_ms: number;
    memory_kb: number;
    status_description: string;
}

interface DryRunSubtaskResult {
    subtask_id: number;
    name: string;
    points: number;
    earned_points: number;
    is_sample: boolean;
    verdict: string;
    max_time_ms: number;
    max_memory_kb: number;
    cases: DryRunCaseResult[];
}

interface DryRunResult {
    id: number;
    ran_at: string;
    verdict: string;
    language_name: string;
    total_score: number;
    max_points: number;
    total_cases: number;
    passed_cases: number;
    failed_cases: number;
    max_time_ms: number;
    max_memory_kb: number;
    compile_output: string | null;
    subtasks: DryRunSubtaskResult[];
}

const props = defineProps<{
    problem: {
        id: number;
        slug: string;
        title: string;
        difficulty_label: string;
        statement_md: string;
        input_format_md: string | null;
        output_format_md: string | null;
        constraints_md: string | null;
        time_limit_ms: number;
        memory_limit_kb: number;
        starter_code: string | null;
        has_reference_code: boolean;
        reference_language_id: number | null;
        reference_code: string | null;
        total_cases: number;
        total_points: number;
        samples: SampleCase[];
        subtasks: Array<{ name: string; points: number; cases_count: number }>;
    };
    languages: LanguageItem[];
    initialCode: string;
    initialLanguageId: number | null;
}>();

const page = usePage<SharedPageProps>();
const currentUserId = computed(() => page.props.auth.user?.id ?? 'guest');

function draftCodeKey(langId: number): string {
    return `amoj:staff_try:u${currentUserId.value}:p${props.problem.id}:l${langId}`;
}

function draftLangKey(): string {
    return `amoj:staff_try_lang:u${currentUserId.value}:p${props.problem.id}`;
}

function draftStdinKey(): string {
    return `amoj:staff_try_stdin:u${currentUserId.value}:p${props.problem.id}`;
}

function safeReadStorage(key: string): string | null {
    try {
        return window.localStorage.getItem(key);
    } catch {
        return null;
    }
}

function safeWriteStorage(key: string, value: string): void {
    try {
        window.localStorage.setItem(key, value);
    } catch {
        // Ignore storage quota or private browsing errors
    }
}

function safeRemoveStorage(key: string): void {
    try {
        window.localStorage.removeItem(key);
    } catch {
        // Ignore storage errors
    }
}

const leftTab = ref<'statement' | 'history'>('statement');
const bottomTab = ref<'custom' | 'verdict'>('custom');

const mobileTab = ref<'problem' | 'code' | 'output'>('problem');
const isMobileViewport = ref(false);
const preferMonacoOnMobile = ref(false);

const selectedLanguageId = ref<number>(props.initialLanguageId ?? props.languages[0]?.id ?? 0);
const code = ref<string>(props.initialCode);
const customInput = ref<string>(props.problem.samples[0]?.input ?? '');
const draftStatus = ref<'idle' | 'saving' | 'saved' | 'restored'>('idle');
let draftSaveTimer: number | null = null;
let stdinSaveTimer: number | null = null;
let hydratingDraft = false;
let runCounter = 1;

const runningCustom = ref(false);
const customOutput = ref<{
    verdict: string;
    status_description: string;
    stdout: string;
    stderr: string;
    compile_output: string;
    time_ms: number | null;
    memory_kb: number | null;
} | null>(null);

const testingAll = ref(false);
const testRuns = ref<DryRunResult[]>([]);
const actionError = ref<string | null>(null);
const copiedIndex = ref<number | null>(null);

const selectedLanguage = computed(() =>
    props.languages.find((l) => l.id === selectedLanguageId.value) ?? props.languages[0]
);
const latestRun = computed(() => testRuns.value[0] ?? null);
const useTouchEditor = computed(() => isMobileViewport.value && !preferMonacoOnMobile.value);

function checkViewport(): void {
    isMobileViewport.value = window.innerWidth < 1024;
}

function flushDraftNow(): void {
    if (draftSaveTimer) {
        window.clearTimeout(draftSaveTimer);
        draftSaveTimer = null;
    }
    if (stdinSaveTimer) {
        window.clearTimeout(stdinSaveTimer);
        stdinSaveTimer = null;
    }
    if (!selectedLanguageId.value) {
        return;
    }
    safeWriteStorage(draftCodeKey(selectedLanguageId.value), code.value);
    safeWriteStorage(draftLangKey(), String(selectedLanguageId.value));
    safeWriteStorage(draftStdinKey(), customInput.value);
    draftStatus.value = 'saved';
}

function handleVisibilityChange(): void {
    if (document.visibilityState === 'hidden') {
        flushDraftNow();
    }
}

watch(code, () => {
    if (hydratingDraft || !selectedLanguageId.value) {
        return;
    }
    draftStatus.value = 'saving';
    if (draftSaveTimer) {
        window.clearTimeout(draftSaveTimer);
    }
    draftSaveTimer = window.setTimeout(() => {
        safeWriteStorage(draftCodeKey(selectedLanguageId.value), code.value);
        safeWriteStorage(draftLangKey(), String(selectedLanguageId.value));
        draftStatus.value = 'saved';
        draftSaveTimer = null;
    }, 350);
});

watch(customInput, () => {
    if (hydratingDraft) {
        return;
    }
    if (stdinSaveTimer) {
        window.clearTimeout(stdinSaveTimer);
    }
    stdinSaveTimer = window.setTimeout(() => {
        safeWriteStorage(draftStdinKey(), customInput.value);
        stdinSaveTimer = null;
    }, 350);
});

watch(selectedLanguageId, (newLangId, oldLangId) => {
    if (hydratingDraft || !newLangId) {
        return;
    }
    if (oldLangId) {
        safeWriteStorage(draftCodeKey(oldLangId), code.value);
    }
    safeWriteStorage(draftLangKey(), String(newLangId));

    const cachedForNewLang = safeReadStorage(draftCodeKey(newLangId));
    const targetLang = props.languages.find((l) => l.id === newLangId);
    hydratingDraft = true;
    if (cachedForNewLang !== null) {
        code.value = cachedForNewLang;
        draftStatus.value = 'restored';
    } else if (targetLang?.starter_template) {
        code.value = targetLang.starter_template;
        draftStatus.value = 'idle';
    }
    window.setTimeout(() => {
        hydratingDraft = false;
    }, 0);
});

onMounted(() => {
    hydratingDraft = true;
    const savedLangRaw = safeReadStorage(draftLangKey());
    if (savedLangRaw) {
        const parsed = Number(savedLangRaw);
        if (props.languages.some((l) => l.id === parsed)) {
            selectedLanguageId.value = parsed;
        }
    }

    if (selectedLanguageId.value) {
        const savedCode = safeReadStorage(draftCodeKey(selectedLanguageId.value));
        if (savedCode !== null) {
            code.value = savedCode;
            draftStatus.value = 'restored';
        }
    }

    const savedStdin = safeReadStorage(draftStdinKey());
    if (savedStdin !== null) {
        customInput.value = savedStdin;
    }
    window.setTimeout(() => {
        hydratingDraft = false;
    }, 0);

    checkViewport();
    window.addEventListener('resize', checkViewport);
    window.addEventListener('beforeunload', flushDraftNow);
    document.addEventListener('visibilitychange', handleVisibilityChange);
});

onBeforeUnmount(() => {
    flushDraftNow();
    window.removeEventListener('resize', checkViewport);
    window.removeEventListener('beforeunload', flushDraftNow);
    document.removeEventListener('visibilitychange', handleVisibilityChange);
});

function resetToStarter(): void {
    if (!confirm('Reset editor to starter code template?')) {
        return;
    }
    if (selectedLanguageId.value) {
        safeRemoveStorage(draftCodeKey(selectedLanguageId.value));
    }
    hydratingDraft = true;
    code.value = props.problem.starter_code || selectedLanguage.value?.starter_template || '';
    draftStatus.value = 'idle';
    window.setTimeout(() => {
        hydratingDraft = false;
    }, 0);
}

function loadReferenceSolution(): void {
    if (!props.problem.reference_code) {
        return;
    }
    const refLangId = props.problem.reference_language_id;
    hydratingDraft = true;
    if (refLangId && props.languages.some((l) => l.id === refLangId)) {
        selectedLanguageId.value = refLangId;
    }
    code.value = props.problem.reference_code;
    draftStatus.value = 'idle';
    window.setTimeout(() => {
        hydratingDraft = false;
    }, 0);
}

function copySample(sample: SampleCase): void {
    navigator.clipboard?.writeText(sample.input);
    customInput.value = sample.input;
    bottomTab.value = 'custom';
    copiedIndex.value = sample.index;
    window.setTimeout(() => (copiedIndex.value = null), 1500);
}

async function runCustom(): Promise<void> {
    if (!selectedLanguageId.value) {
        actionError.value = 'No active compiler language is configured.';
        return;
    }
    actionError.value = null;
    runningCustom.value = true;
    bottomTab.value = 'custom';
    if (isMobileViewport.value) {
        mobileTab.value = 'output';
    }
    try {
        const { data } = await axios.post(
            route('staff.problems.try.run', props.problem.id),
            {
                language_id: selectedLanguageId.value,
                source_code: code.value,
                stdin: customInput.value,
            }
        );
        customOutput.value = data;
    } catch (err: unknown) {
        if (axios.isAxiosError(err)) {
            actionError.value = (err.response?.data as { message?: string })?.message ?? 'Custom execution failed.';
        } else {
            actionError.value = 'Custom execution failed.';
        }
    } finally {
        runningCustom.value = false;
    }
}

async function testAllCases(): Promise<void> {
    if (!selectedLanguageId.value) {
        actionError.value = 'No active compiler language is configured.';
        return;
    }
    actionError.value = null;
    testingAll.value = true;
    bottomTab.value = 'verdict';
    if (isMobileViewport.value) {
        mobileTab.value = 'output';
    }
    try {
        const { data } = await axios.post(
            route('staff.problems.try.submit', props.problem.id),
            {
                language_id: selectedLanguageId.value,
                source_code: code.value,
            }
        );
        if (data.result) {
            testRuns.value = [
                {
                    id: runCounter++,
                    ran_at: new Date().toLocaleTimeString(),
                    ...data.result,
                },
                ...testRuns.value,
            ];
        }
    } catch (err: unknown) {
        if (axios.isAxiosError(err)) {
            actionError.value = (err.response?.data as { message?: string })?.message ?? 'Test evaluation failed.';
        } else {
            actionError.value = 'Test evaluation failed.';
        }
    } finally {
        testingAll.value = false;
    }
}

function verdictClass(verdict: string): string {
    switch (verdict) {
        case 'AC':
            return 'bg-emerald-500/20 text-emerald-300';
        case 'PA':
            return 'bg-amber-500/20 text-amber-300';
        case 'CE':
            return 'bg-purple-500/20 text-purple-300';
        default:
            return 'bg-rose-500/20 text-rose-300';
    }
}
</script>

<template>
    <Head :title="`Try: ${problem.title}`" />

    <div class="flex h-dvh flex-col overflow-hidden bg-slate-950 text-slate-100">
        <!-- Top Toolbar -->
        <header class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-b border-slate-800 bg-slate-900/95 px-3 py-2 lg:h-13 lg:flex-nowrap lg:px-4 lg:py-0">
            <div class="flex min-w-0 items-center gap-2.5">
                <Link
                    :href="route('staff.problems.show', problem.id)"
                    class="inline-flex shrink-0 items-center gap-1 rounded-lg border border-slate-800 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-300 hover:text-white"
                >
                    <ArrowLeft class="h-3.5 w-3.5" />
                    <span class="hidden sm:inline">Workbench</span>
                </Link>

                <div class="flex min-w-0 items-center gap-2">
                    <span class="truncate text-sm font-semibold text-white">{{ problem.title }}</span>
                    <span class="hidden shrink-0 rounded bg-amber-500/15 px-2 py-0.5 text-[10px] font-semibold text-amber-300 sm:inline">
                        Staff Dry-Run
                    </span>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <span
                    v-if="draftStatus !== 'idle'"
                    class="hidden items-center gap-1 rounded-lg bg-slate-950/80 px-2 py-1 text-[11px] xl:inline-flex"
                    :class="draftStatus === 'saving' ? 'text-slate-400' : 'text-emerald-400'"
                >
                    <CloudCheck class="h-3.5 w-3.5" />
                    {{
                        draftStatus === 'saving'
                            ? 'Saving...'
                            : draftStatus === 'restored'
                              ? 'Draft restored'
                              : 'Saved'
                    }}
                </span>

                <button
                    v-if="problem.has_reference_code"
                    type="button"
                    title="Load saved model reference solution into editor"
                    class="hidden items-center gap-1 rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1 text-xs text-slate-300 hover:bg-slate-800 hover:text-white md:inline-flex"
                    @click="loadReferenceSolution"
                >
                    <FileCode2 class="h-3.5 w-3.5 text-indigo-400" />
                    Load Reference
                </button>

                <select
                    v-model="selectedLanguageId"
                    :disabled="languages.length === 0"
                    aria-label="Programming language"
                    class="max-w-[130px] rounded-lg border border-slate-700 bg-slate-950 px-2 py-1 text-xs text-white focus:border-indigo-500 focus:outline-none sm:max-w-none sm:px-2.5"
                >
                    <option v-for="lang in languages" :key="lang.id" :value="lang.id">
                        {{ lang.name }}
                    </option>
                </select>

                <ThemeToggle compact />

                <button
                    type="button"
                    title="Reset to starter code"
                    class="rounded-lg border border-slate-700 bg-slate-950 p-1.5 text-slate-400 hover:text-white"
                    @click="resetToStarter"
                >
                    <RotateCcw class="h-3.5 w-3.5" />
                </button>

                <button
                    type="button"
                    :disabled="runningCustom || languages.length === 0"
                    class="hidden items-center gap-1.5 rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-slate-700 disabled:opacity-60 lg:inline-flex"
                    @click="runCustom"
                >
                    <Play class="h-3.5 w-3.5 text-emerald-400" />
                    {{ runningCustom ? 'Running...' : 'Run Code' }}
                </button>

                <button
                    type="button"
                    :disabled="testingAll || problem.total_cases === 0 || languages.length === 0"
                    class="hidden items-center gap-1.5 rounded-lg bg-indigo-600 px-4 py-1.5 text-xs font-semibold text-white transition hover:bg-indigo-500 disabled:cursor-not-allowed disabled:opacity-50 lg:inline-flex"
                    @click="testAllCases"
                >
                    <Send class="h-3.5 w-3.5" />
                    {{ testingAll ? 'Testing...' : 'Test All Cases' }}
                </button>
            </div>
        </header>

        <!-- Mobile Tab Switcher (< lg) -->
        <div class="grid shrink-0 grid-cols-3 border-b border-slate-800 bg-slate-900/80 lg:hidden">
            <button
                type="button"
                class="flex items-center justify-center gap-1.5 border-b-2 py-2.5 text-xs font-semibold transition"
                :class="mobileTab === 'problem' ? 'border-indigo-500 text-white' : 'border-transparent text-slate-400'"
                @click="mobileTab = 'problem'"
            >
                <BookOpen class="h-3.5 w-3.5" />
                Problem
            </button>
            <button
                type="button"
                class="flex items-center justify-center gap-1.5 border-b-2 py-2.5 text-xs font-semibold transition"
                :class="mobileTab === 'code' ? 'border-indigo-500 text-white' : 'border-transparent text-slate-400'"
                @click="mobileTab = 'code'"
            >
                <Code2 class="h-3.5 w-3.5" />
                Code
            </button>
            <button
                type="button"
                class="flex items-center justify-center gap-1.5 border-b-2 py-2.5 text-xs font-semibold transition"
                :class="mobileTab === 'output' ? 'border-indigo-500 text-white' : 'border-transparent text-slate-400'"
                @click="mobileTab = 'output'"
            >
                <Terminal class="h-3.5 w-3.5" />
                Output
                <span
                    v-if="latestRun"
                    class="rounded px-1.5 py-0.5 font-mono text-[10px]"
                    :class="verdictClass(latestRun.verdict)"
                >
                    {{ latestRun.verdict }}
                </span>
            </button>
        </div>

        <!-- Main Workspace -->
        <div class="grid min-h-0 flex-1 grid-cols-1 lg:grid-cols-12">
            <!-- Left Pane: Problem Statement & Test History -->
            <div
                class="min-h-0 flex-col border-slate-800 bg-slate-950 lg:col-span-5 lg:flex lg:border-r"
                :class="mobileTab === 'problem' ? 'flex' : 'hidden'"
            >
                <div class="hidden border-b border-slate-800 bg-slate-900/50 px-4 lg:flex">
                    <button
                        type="button"
                        class="border-b-2 px-3 py-2.5 text-xs font-semibold transition"
                        :class="leftTab === 'statement' ? 'border-indigo-500 text-white' : 'border-transparent text-slate-400 hover:text-slate-200'"
                        @click="leftTab = 'statement'"
                    >
                        Problem Statement
                    </button>
                    <button
                        type="button"
                        class="border-b-2 px-3 py-2.5 text-xs font-semibold transition"
                        :class="leftTab === 'history' ? 'border-indigo-500 text-white' : 'border-transparent text-slate-400 hover:text-slate-200'"
                        @click="leftTab = 'history'"
                    >
                        Test Runs ({{ testRuns.length }})
                    </button>
                </div>

                <div v-if="leftTab === 'statement' || isMobileViewport" class="min-h-0 flex-1 space-y-5 overflow-y-auto p-4 sm:p-5">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="text-lg font-bold text-white sm:text-xl">{{ problem.title }}</h1>
                            <span class="rounded-full bg-slate-800 px-2.5 py-0.5 text-[11px] font-medium text-slate-300">
                                {{ problem.difficulty_label }}
                            </span>
                        </div>
                        <p class="mt-1 font-mono text-xs text-slate-400">
                            TL: {{ (problem.time_limit_ms / 1000).toFixed(2) }} s · ML: {{ Math.round(problem.memory_limit_kb / 1024) }} MB · {{ problem.total_cases }} test case(s) · {{ problem.total_points }} pts
                        </p>
                    </div>

                    <MarkdownMath :content="problem.statement_md" />

                    <div v-if="problem.input_format_md">
                        <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-400">Input Format</h2>
                        <div class="mt-1.5"><MarkdownMath :content="problem.input_format_md" /></div>
                    </div>

                    <div v-if="problem.output_format_md">
                        <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-400">Output Format</h2>
                        <div class="mt-1.5"><MarkdownMath :content="problem.output_format_md" /></div>
                    </div>

                    <div v-if="problem.constraints_md">
                        <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-400">Constraints & Subtasks</h2>
                        <div class="mt-1.5"><MarkdownMath :content="problem.constraints_md" /></div>
                    </div>

                    <div v-if="problem.samples.length > 0" class="space-y-3 border-t border-slate-800 pt-4">
                        <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-400">Sample Cases</h2>
                        <div v-for="sc in problem.samples" :key="sc.index" class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-3">
                                <div class="flex items-center justify-between">
                                    <span class="text-[11px] font-semibold text-slate-400">Input {{ sc.index }}</span>
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 text-[11px] text-indigo-400 hover:text-indigo-300"
                                        @click="copySample(sc)"
                                    >
                                        <Check v-if="copiedIndex === sc.index" class="h-3 w-3" />
                                        <Copy v-else class="h-3 w-3" />
                                        {{ copiedIndex === sc.index ? 'Loaded' : 'Use' }}
                                    </button>
                                </div>
                                <pre class="mt-1.5 overflow-x-auto font-mono text-xs text-slate-200">{{ sc.input }}</pre>
                            </div>
                            <div class="rounded-xl border border-slate-800 bg-slate-900/70 p-3">
                                <span class="text-[11px] font-semibold text-slate-400">Output {{ sc.index }}</span>
                                <pre class="mt-1.5 overflow-x-auto font-mono text-xs text-emerald-300">{{ sc.output }}</pre>
                            </div>
                        </div>
                    </div>

                    <button
                        type="button"
                        class="flex w-full items-center justify-center gap-2 rounded-xl bg-indigo-600/20 py-3 text-xs font-semibold text-indigo-300 ring-1 ring-indigo-500/30 lg:hidden"
                        @click="mobileTab = 'code'"
                    >
                        <Code2 class="h-4 w-4" />
                        Open Code Editor
                    </button>
                </div>

                <!-- Desktop Test Runs History Tab -->
                <div v-else class="min-h-0 flex-1 space-y-3 overflow-y-auto p-5">
                    <div v-if="testRuns.length === 0" class="py-10 text-center text-xs text-slate-500">
                        Click <strong>Test All Cases</strong> to run your code against every subtask without changing the problem's saved reference solution.
                    </div>

                    <div
                        v-for="run in testRuns"
                        :key="run.id"
                        class="rounded-xl border border-slate-800 bg-slate-900/60 p-4 text-xs"
                    >
                        <div class="flex items-center justify-between">
                            <span class="font-mono text-slate-400">Dry-Run #{{ run.id }} · {{ run.language_name }}</span>
                            <span class="rounded px-2 py-0.5 font-mono font-semibold" :class="verdictClass(run.verdict)">
                                {{ run.verdict }} · {{ run.total_score }}/{{ run.max_points }} pts
                            </span>
                        </div>
                        <p class="mt-1 text-[11px] text-slate-500">
                            {{ run.ran_at }} · {{ run.passed_cases }}/{{ run.total_cases }} cases · {{ run.max_time_ms }} ms
                        </p>

                        <div v-if="run.subtasks.length > 0" class="mt-3 space-y-1.5">
                            <div
                                v-for="st in run.subtasks"
                                :key="st.subtask_id"
                                class="flex items-center justify-between rounded-lg bg-slate-950 px-3 py-1.5 font-mono text-[11px]"
                            >
                                <span class="text-slate-300">{{ st.name }}</span>
                                <div class="flex items-center gap-2">
                                    <span v-if="!st.is_sample" class="text-slate-400">{{ st.earned_points }}/{{ st.points }}</span>
                                    <span class="rounded px-1.5 py-0.5 font-semibold" :class="verdictClass(st.verdict)">
                                        {{ st.verdict }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <pre
                            v-if="run.compile_output"
                            class="mt-3 overflow-x-auto rounded-lg border border-purple-500/30 bg-purple-950/30 p-2.5 font-mono text-[11px] text-purple-200"
                        >{{ run.compile_output }}</pre>
                    </div>
                </div>
            </div>

            <!-- Right Pane: Code Editor + Custom Input / Test Results Drawer -->
            <div
                class="min-h-0 flex-col lg:col-span-7 lg:flex"
                :class="mobileTab === 'code' || mobileTab === 'output' ? 'flex' : 'hidden'"
            >
                <div
                    class="min-h-0 flex-1 flex-col bg-[#1e1e1e] lg:flex"
                    :class="mobileTab === 'code' ? 'flex' : 'hidden'"
                >
                    <div class="flex shrink-0 items-center justify-between border-b border-slate-800 bg-slate-900/70 px-3 py-1.5 text-[11px] text-slate-400 lg:hidden">
                        <span class="inline-flex items-center gap-1.5">
                            <span>{{ useTouchEditor ? 'Mobile Touch Editor' : 'Monaco Editor' }}</span>
                            <span
                                v-if="draftStatus !== 'idle'"
                                class="text-[10px]"
                                :class="draftStatus === 'saving' ? 'text-slate-500' : 'text-emerald-400'"
                            >
                                · {{ draftStatus === 'saving' ? 'Saving...' : (draftStatus === 'restored' ? 'Draft restored' : 'Saved') }}
                            </span>
                        </span>
                        <button
                            type="button"
                            class="font-medium text-indigo-400 hover:text-indigo-300"
                            @click="preferMonacoOnMobile = !preferMonacoOnMobile"
                        >
                            Switch to {{ useTouchEditor ? 'Monaco' : 'Touch Editor' }}
                        </button>
                    </div>

                    <div class="min-h-0 flex-1">
                        <MobileCodeEditor
                            v-if="useTouchEditor"
                            v-model="code"
                        />
                        <MonacoCodeEditor
                            v-else
                            v-model="code"
                            :language="selectedLanguage?.monaco_language ?? 'cpp'"
                        />
                    </div>
                </div>

                <!-- Output & Test Results Drawer -->
                <div
                    class="min-h-0 flex-1 flex-col border-slate-800 bg-slate-900/90 lg:flex lg:h-64 lg:flex-none lg:border-t"
                    :class="mobileTab === 'output' ? 'flex' : 'hidden'"
                >
                    <div class="flex shrink-0 items-center justify-between border-b border-slate-800 px-3 sm:px-4">
                        <div class="flex gap-1">
                            <button
                                type="button"
                                class="border-b-2 px-3 py-2 text-xs font-semibold transition"
                                :class="bottomTab === 'custom' ? 'border-indigo-500 text-white' : 'border-transparent text-slate-400'"
                                @click="bottomTab = 'custom'"
                            >
                                <Terminal class="mr-1 inline h-3.5 w-3.5" />
                                Custom Input
                            </button>
                            <button
                                type="button"
                                class="border-b-2 px-3 py-2 text-xs font-semibold transition"
                                :class="bottomTab === 'verdict' ? 'border-indigo-500 text-white' : 'border-transparent text-slate-400'"
                                @click="bottomTab = 'verdict'"
                            >
                                Test Results ({{ testRuns.length }})
                            </button>
                        </div>

                        <p v-if="actionError" class="truncate text-xs text-rose-400">{{ actionError }}</p>
                    </div>

                    <div v-if="bottomTab === 'custom'" class="grid min-h-0 flex-1 grid-cols-1 gap-3 overflow-y-auto p-3 sm:grid-cols-2">
                        <div class="flex flex-col">
                            <label class="text-[11px] font-semibold text-slate-400">Standard Input (stdin)</label>
                            <textarea
                                v-model="customInput"
                                rows="4"
                                class="mt-1 min-h-0 flex-1 rounded-lg border border-slate-800 bg-slate-950 p-2.5 font-mono text-sm text-slate-200 focus:border-indigo-500 focus:outline-none sm:text-xs"
                            />
                        </div>

                        <div class="flex flex-col">
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] font-semibold text-slate-400">Output</span>
                                <span v-if="customOutput" class="font-mono text-[11px] text-slate-400">
                                    {{ customOutput.status_description }} · {{ customOutput.time_ms ?? 0 }} ms
                                </span>
                            </div>
                            <pre class="mt-1 min-h-[100px] flex-1 overflow-auto rounded-lg border border-slate-800 bg-slate-950 p-2.5 font-mono text-xs text-emerald-300">{{
                                runningCustom
                                    ? 'Compiling and running...'
                                    : customOutput
                                      ? (customOutput.compile_output || customOutput.stderr || customOutput.stdout || '(empty output)')
                                      : 'Click "Run Code" to test your program against custom input.'
                            }}</pre>
                        </div>
                    </div>

                    <div v-else class="min-h-0 flex-1 space-y-3 overflow-y-auto p-4 text-xs">
                        <div v-if="actionError" class="rounded-lg border border-rose-500/30 bg-rose-500/10 p-3 text-rose-200">
                            {{ actionError }}
                        </div>

                        <div v-if="testingAll" class="text-slate-300">
                            Running your solution against all {{ problem.total_cases }} test case(s)...
                        </div>

                        <div v-else-if="!latestRun" class="text-slate-500">
                            Click <strong>Test All Cases</strong> to run your code against every subtask and test case (does not overwrite saved reference code).
                        </div>

                        <template v-else>
                            <div
                                v-for="run in (isMobileViewport ? testRuns : [latestRun])"
                                :key="run.id"
                                class="space-y-3 rounded-xl border border-slate-800 bg-slate-950/60 p-3.5"
                            >
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="font-semibold text-white">
                                        Dry-Run #{{ run.id }} · {{ run.passed_cases }}/{{ run.total_cases }} cases · {{ run.max_time_ms }} ms
                                    </span>
                                    <span class="rounded px-2.5 py-0.5 font-mono font-semibold" :class="verdictClass(run.verdict)">
                                        {{ run.verdict }} ({{ run.total_score }}/{{ run.max_points }} pts)
                                    </span>
                                </div>

                                <div v-if="run.subtasks.length > 0" class="space-y-2">
                                    <div
                                        v-for="st in run.subtasks"
                                        :key="st.subtask_id"
                                        class="rounded-lg border border-slate-800 bg-slate-900/90 p-2.5"
                                    >
                                        <div class="flex items-center justify-between font-mono text-[11px]">
                                            <span class="font-semibold text-slate-200">{{ st.name }}</span>
                                            <span class="rounded px-1.5 py-0.5 font-semibold" :class="verdictClass(st.verdict)">
                                                {{ st.verdict }}{{ !st.is_sample ? ` ${st.earned_points}/${st.points}` : ' (Sample)' }}
                                            </span>
                                        </div>
                                        <div v-if="st.cases.length > 0" class="mt-2 flex flex-wrap gap-1.5 font-mono text-[10px]">
                                            <span
                                                v-for="c in st.cases"
                                                :key="c.name"
                                                class="rounded border border-slate-800 bg-slate-950 px-2 py-0.5"
                                                :class="verdictClass(c.verdict)"
                                            >
                                                {{ c.name }}: {{ c.verdict }} ({{ c.time_ms }}ms)
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <pre
                                    v-if="run.compile_output"
                                    class="overflow-x-auto rounded-lg border border-purple-500/30 bg-purple-950/30 p-3 font-mono text-[11px] text-purple-200"
                                >{{ run.compile_output }}</pre>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sticky Thumb-Friendly Mobile Action Footer (< lg) -->
        <footer class="flex shrink-0 items-center gap-2 border-t border-slate-800 bg-slate-900/95 px-3 py-2.5 lg:hidden">
            <button
                type="button"
                :disabled="runningCustom || languages.length === 0"
                class="flex flex-1 items-center justify-center gap-1.5 rounded-xl border border-slate-700 bg-slate-800 py-2.5 text-sm font-semibold text-white active:bg-slate-700 disabled:opacity-60"
                @click="runCustom"
            >
                <Play class="h-4 w-4 text-emerald-400" />
                {{ runningCustom ? 'Running...' : 'Run Code' }}
            </button>

            <button
                type="button"
                :disabled="testingAll || problem.total_cases === 0 || languages.length === 0"
                class="flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-indigo-600 py-2.5 text-sm font-semibold text-white active:bg-indigo-500 disabled:cursor-not-allowed disabled:opacity-50"
                @click="testAllCases"
            >
                <Send class="h-4 w-4" />
                {{ testingAll ? 'Testing...' : 'Test All' }}
            </button>
        </footer>
    </div>
</template>

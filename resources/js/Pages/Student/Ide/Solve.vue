<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import {
    ArrowLeft,
    BookOpen,
    Check,
    Clock,
    CloudCheck,
    Code2,
    Copy,
    Play,
    RotateCcw,
    Send,
    Terminal,
} from 'lucide-vue-next';
import MarkdownMath from '@/Components/MarkdownMath.vue';
import MobileCodeEditor from '@/Components/MobileCodeEditor.vue';
import MonacoCodeEditor from '@/Components/MonacoCodeEditor.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import { useEditorTelemetry } from '@/composables/useEditorTelemetry';
import type { LanguageItem, SharedPageProps } from '@/types';

interface SampleCase {
    index: number;
    name: string;
    input: string;
    output: string;
}

interface SubtaskResultDto {
    subtask_id: number;
    name: string;
    points: number;
    earned_points: number;
    is_sample: boolean;
    verdict: string;
    max_time_ms: number | null;
    max_memory_kb: number | null;
    cases: Array<{ name: string; verdict: string; time_ms: number; memory_kb: number }>;
}

interface StudentSubmissionDto {
    id: number;
    problem_id: number;
    language_name: string | null;
    status: string;
    verdict: string;
    total_score: number | null;
    max_time_ms: number | null;
    max_memory_kb: number | null;
    compile_output: string | null;
    submitted_human: string | null;
    feedback_restricted: boolean;
    subtasks: SubtaskResultDto[];
}

const props = defineProps<{
    session: {
        id: number;
        title: string;
        mode: string;
        mode_label: string;
        ends_at: string;
        is_accepting_submissions: boolean;
        allow_custom_run: boolean;
        submission_cooldown_sec: number;
        max_submissions_per_problem: number | null;
        problems: Array<{ id: number; label: string; title: string }>;
    };
    problem: {
        id: number;
        label: string;
        title: string;
        statement_md: string;
        input_format_md: string | null;
        output_format_md: string | null;
        constraints_md: string | null;
        time_limit_ms: number;
        memory_limit_kb: number;
        starter_code: string | null;
        samples: SampleCase[];
        subtasks: Array<{ name: string; points: number }>;
    };
    aiDetectionEnabled: boolean;
    languages: LanguageItem[];
    initialCode: string;
    initialLanguageId: number;
    submissions: StudentSubmissionDto[];
}>();

const page = usePage<SharedPageProps>();
const currentUserId = computed(() => page.props.auth.user?.id ?? 'guest');

// Local draft caching helpers (per user, session, problem, and language)
function draftCodeKey(langId: number): string {
    return `amoj:draft:u${currentUserId.value}:s${props.session.id}:p${props.problem.id}:l${langId}`;
}

function draftLangKey(): string {
    return `amoj:draft_lang:u${currentUserId.value}:s${props.session.id}:p${props.problem.id}`;
}

function draftStdinKey(): string {
    return `amoj:draft_stdin:u${currentUserId.value}:s${props.session.id}:p${props.problem.id}`;
}

const telemetry = useEditorTelemetry(
    () => `amoj:activity:u${currentUserId.value}:s${props.session.id}:p${props.problem.id}`,
    props.aiDetectionEnabled
);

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

// Desktop tabs
const leftTab = ref<'statement' | 'submissions'>('statement');
const bottomTab = ref<'custom' | 'verdict'>(props.session.allow_custom_run ? 'custom' : 'verdict');

// Mobile (< lg) 3-pane full-height switcher & editor mode
const mobileTab = ref<'problem' | 'code' | 'output'>('problem');
const isMobileViewport = ref(false);
const preferMonacoOnMobile = ref(false);

const selectedLanguageId = ref<number>(props.initialLanguageId);
const code = ref<string>(props.initialCode);
const customInput = ref<string>(props.problem.samples[0]?.input ?? '');
const draftStatus = ref<'idle' | 'saving' | 'saved' | 'restored'>('idle');
let draftSaveTimer: number | null = null;
let stdinSaveTimer: number | null = null;
let hydratingDraft = false;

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
const actionError = ref<string | null>(null);

const submitting = ref(false);
const submissionList = ref<StudentSubmissionDto[]>([...props.submissions]);
const copiedIndex = ref<number | null>(null);

const selectedLanguage = computed(() =>
    props.languages.find((l) => l.id === selectedLanguageId.value) ?? props.languages[0]
);

const latestSubmission = computed(() => submissionList.value[0] ?? null);
const useTouchEditor = computed(() => isMobileViewport.value && !preferMonacoOnMobile.value);

// Live countdown timer & viewport detection
const countdown = ref('');
let clockTimer: number | null = null;
let pollTimer: number | null = null;

function checkViewport(): void {
    isMobileViewport.value = window.innerWidth < 1024;
}

function updateCountdown(): void {
    const diff = new Date(props.session.ends_at).getTime() - Date.now();
    if (diff <= 0) {
        countdown.value = '00:00:00';
        return;
    }
    const hrs = Math.floor(diff / 3600000);
    const mins = Math.floor((diff % 3600000) / 60000);
    const secs = Math.floor((diff % 60000) / 1000);
    countdown.value = `${String(hrs).padStart(2, '0')}:${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
}

function hasPendingSubmissions(): boolean {
    return submissionList.value.some((s) => s.status === 'queued' || s.status === 'judging');
}

async function pollSubmissions(): Promise<void> {
    if (!hasPendingSubmissions()) {
        return;
    }
    try {
        const { data } = await axios.get(
            route('student.ide.submissions', [props.session.id, props.problem.id])
        );
        submissionList.value = data.submissions ?? [];
    } catch {
        // ignore transient polling errors
    }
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
    if (hydratingDraft) {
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
    if (hydratingDraft) {
        return;
    }
    if (oldLangId !== undefined) {
        safeWriteStorage(draftCodeKey(oldLangId), code.value);
    }
    safeWriteStorage(draftLangKey(), String(newLangId));

    const cachedForNewLang = safeReadStorage(draftCodeKey(newLangId));
    const targetLang = props.languages.find((l) => l.id === newLangId);
    hydratingDraft = true;
    const replacedCode = code.value;
    if (cachedForNewLang !== null) {
        code.value = cachedForNewLang;
        draftStatus.value = 'restored';
    } else if (targetLang?.starter_template) {
        code.value = targetLang.starter_template;
        draftStatus.value = 'idle';
    }
    if (code.value !== replacedCode) {
        telemetry.noteLoaded(code.value, replacedCode);
    }
    window.setTimeout(() => {
        hydratingDraft = false;
    }, 0);
});

onMounted(() => {
    // Hydrate cached language, code draft, and custom stdin from localStorage
    hydratingDraft = true;
    const savedLangRaw = safeReadStorage(draftLangKey());
    if (savedLangRaw) {
        const parsed = Number(savedLangRaw);
        if (props.languages.some((l) => l.id === parsed)) {
            selectedLanguageId.value = parsed;
        }
    }

    const savedCode = safeReadStorage(draftCodeKey(selectedLanguageId.value));
    if (savedCode !== null) {
        code.value = savedCode;
        draftStatus.value = 'restored';
    }

    telemetry.start(code.value, savedCode !== null);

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
    updateCountdown();
    clockTimer = window.setInterval(updateCountdown, 1000);
    pollTimer = window.setInterval(pollSubmissions, 2000);
});

onBeforeUnmount(() => {
    flushDraftNow();
    window.removeEventListener('resize', checkViewport);
    window.removeEventListener('beforeunload', flushDraftNow);
    document.removeEventListener('visibilitychange', handleVisibilityChange);
    if (clockTimer) window.clearInterval(clockTimer);
    if (pollTimer) window.clearInterval(pollTimer);
});

function resetToStarter(): void {
    if (!confirm('Reset editor to the starter code template? This will clear your saved draft for this language.')) {
        return;
    }
    safeRemoveStorage(draftCodeKey(selectedLanguageId.value));
    hydratingDraft = true;
    const replacedCode = code.value;
    code.value = props.problem.starter_code || selectedLanguage.value?.starter_template || '';
    telemetry.noteLoaded(code.value, replacedCode);
    draftStatus.value = 'idle';
    window.setTimeout(() => {
        hydratingDraft = false;
    }, 0);
}

function copySample(sample: SampleCase): void {
    navigator.clipboard?.writeText(sample.input);
    customInput.value = sample.input;
    if (props.session.allow_custom_run) {
        bottomTab.value = 'custom';
    }
    copiedIndex.value = sample.index;
    window.setTimeout(() => (copiedIndex.value = null), 1500);
}

async function runCustom(): Promise<void> {
    actionError.value = null;
    runningCustom.value = true;
    bottomTab.value = 'custom';
    if (isMobileViewport.value) {
        mobileTab.value = 'output';
    }
    try {
        const { data } = await axios.post(
            route('student.ide.run', [props.session.id, props.problem.id]),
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

async function submitSolution(): Promise<void> {
    actionError.value = null;
    submitting.value = true;
    bottomTab.value = 'verdict';
    if (isMobileViewport.value) {
        mobileTab.value = 'output';
    }
    try {
        const { data } = await axios.post(
            route('student.ide.submit', [props.session.id, props.problem.id]),
            {
                language_id: selectedLanguageId.value,
                source_code: code.value,
                telemetry: telemetry.payload(),
            }
        );
        if (data.submission) {
            submissionList.value = [data.submission, ...submissionList.value];
        }
    } catch (err: unknown) {
        if (axios.isAxiosError(err)) {
            actionError.value = (err.response?.data as { message?: string })?.message ?? 'Submission rejected.';
        } else {
            actionError.value = 'Submission rejected.';
        }
    } finally {
        submitting.value = false;
    }
}

function verdictClass(verdict: string): string {
    switch (verdict) {
        case 'AC':
            return 'bg-emerald-500/20 text-emerald-300';
        case 'PA':
            return 'bg-amber-500/20 text-amber-300';
        case 'SUBMITTED':
            return 'bg-indigo-500/20 text-indigo-300';
        case 'PENDING':
            return 'bg-sky-500/20 text-sky-300';
        case 'CE':
            return 'bg-purple-500/20 text-purple-300';
        default:
            return 'bg-rose-500/20 text-rose-300';
    }
}
</script>

<template>
    <Head :title="`${problem.label}. ${problem.title}`" />

    <div class="flex h-dvh flex-col overflow-hidden bg-slate-950 text-slate-100">
        <!-- Top IDE Toolbar (Responsive) -->
        <header class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-b border-slate-800 bg-slate-900/95 px-3 py-2 lg:h-13 lg:flex-nowrap lg:px-4 lg:py-0">
            <div class="flex min-w-0 items-center gap-2">
                <Link
                    :href="route('student.sessions.show', session.id)"
                    class="inline-flex shrink-0 items-center gap-1 rounded-lg border border-slate-800 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-300 hover:text-white"
                >
                    <ArrowLeft class="h-3.5 w-3.5" />
                    <span class="hidden max-w-[180px] truncate sm:inline">{{ session.title }}</span>
                    <span class="sm:hidden">Back</span>
                </Link>

                <div class="flex items-center gap-1 overflow-x-auto">
                    <Link
                        v-for="p in session.problems"
                        :key="p.id"
                        :href="route('student.ide.solve', [session.id, p.id])"
                        class="shrink-0 rounded px-2.5 py-1 font-mono text-xs font-semibold transition"
                        :class="p.id === problem.id ? 'bg-indigo-600 text-white' : 'bg-slate-800 text-slate-400 hover:text-white'"
                    >
                        {{ p.label }}
                    </Link>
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

                <span class="inline-flex items-center gap-1 rounded-lg bg-slate-950 px-2.5 py-1 font-mono text-xs text-indigo-300">
                    <Clock class="h-3.5 w-3.5" />
                    {{ countdown }}
                </span>

                <select
                    v-model="selectedLanguageId"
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

                <!-- Desktop Run & Submit buttons (Mobile uses sticky bottom bar below) -->
                <button
                    v-if="session.allow_custom_run"
                    type="button"
                    :disabled="runningCustom"
                    class="hidden items-center gap-1.5 rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-slate-700 disabled:opacity-60 lg:inline-flex"
                    @click="runCustom"
                >
                    <Play class="h-3.5 w-3.5 text-emerald-400" />
                    {{ runningCustom ? 'Running...' : 'Run Code' }}
                </button>

                <button
                    type="button"
                    :disabled="submitting || !session.is_accepting_submissions"
                    class="hidden items-center gap-1.5 rounded-lg bg-indigo-600 px-4 py-1.5 text-xs font-semibold text-white transition hover:bg-indigo-500 disabled:cursor-not-allowed disabled:opacity-50 lg:inline-flex"
                    @click="submitSolution"
                >
                    <Send class="h-3.5 w-3.5" />
                    {{ submitting ? 'Submitting...' : 'Submit' }}
                </button>
            </div>
        </header>

        <!-- Mobile Primary Workspace Tab Switcher (< lg) -->
        <div class="grid shrink-0 grid-cols-3 border-b border-slate-800 bg-slate-900/80 lg:hidden">
            <button
                type="button"
                class="flex items-center justify-center gap-1.5 border-b-2 py-2.5 text-xs font-semibold transition"
                :class="mobileTab === 'problem' ? 'border-indigo-500 text-white' : 'border-transparent text-slate-400'"
                @click="mobileTab = 'problem'"
            >
                <BookOpen class="h-3.5 w-3.5" />
                Problem {{ problem.label }}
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
                    v-if="latestSubmission"
                    class="rounded px-1.5 py-0.5 font-mono text-[10px]"
                    :class="verdictClass(latestSubmission.verdict)"
                >
                    {{ latestSubmission.verdict }}
                </span>
            </button>
        </div>

        <!-- Main Workspace: 3 Full-Height Views on Mobile, Split-Pane on Desktop (lg+) -->
        <div class="grid min-h-0 flex-1 grid-cols-1 lg:grid-cols-12">
            <!-- Left Pane: Problem Statement & Submissions -->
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
                        Problem {{ problem.label }}
                    </button>
                    <button
                        type="button"
                        class="border-b-2 px-3 py-2.5 text-xs font-semibold transition"
                        :class="leftTab === 'submissions' ? 'border-indigo-500 text-white' : 'border-transparent text-slate-400 hover:text-slate-200'"
                        @click="leftTab = 'submissions'"
                    >
                        My Submissions ({{ submissionList.length }})
                    </button>
                </div>

                <div v-if="leftTab === 'statement' || isMobileViewport" class="min-h-0 flex-1 space-y-5 overflow-y-auto p-4 sm:p-5">
                    <div>
                        <h1 class="text-lg font-bold text-white sm:text-xl">{{ problem.label }}. {{ problem.title }}</h1>
                        <p class="mt-1 font-mono text-xs text-slate-400">
                            Time Limit: {{ (problem.time_limit_ms / 1000).toFixed(2) }} s · Memory Limit: {{ Math.round(problem.memory_limit_kb / 1024) }} MB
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
                        Start Writing Code
                    </button>
                </div>

                <!-- Desktop Submissions Tab -->
                <div v-else class="min-h-0 flex-1 space-y-3 overflow-y-auto p-5">
                    <div v-if="submissionList.length === 0" class="py-10 text-center text-xs text-slate-500">
                        You haven't submitted a solution for this problem yet.
                    </div>

                    <div
                        v-for="sub in submissionList"
                        :key="sub.id"
                        class="rounded-xl border border-slate-800 bg-slate-900/60 p-4 text-xs"
                    >
                        <div class="flex items-center justify-between">
                            <span class="font-mono text-slate-400">#{{ sub.id }} · {{ sub.language_name }}</span>
                            <span class="rounded px-2 py-0.5 font-mono font-semibold" :class="verdictClass(sub.verdict)">
                                {{ sub.verdict }}{{ sub.total_score !== null ? ` · ${sub.total_score} pts` : '' }}
                            </span>
                        </div>
                        <p class="mt-1 text-[11px] text-slate-500">
                            {{ sub.submitted_human }}
                            <span v-if="sub.max_time_ms !== null"> · {{ sub.max_time_ms }} ms</span>
                        </p>

                        <div v-if="sub.subtasks.length > 0" class="mt-3 space-y-1.5">
                            <div
                                v-for="st in sub.subtasks"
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
                            v-if="sub.compile_output"
                            class="mt-3 overflow-x-auto rounded-lg border border-purple-500/30 bg-purple-950/30 p-2.5 font-mono text-[11px] text-purple-200"
                        >{{ sub.compile_output }}</pre>
                    </div>
                </div>
            </div>

            <!-- Right Pane: Code Editor + Output/Verdict Drawer -->
            <div
                class="min-h-0 flex-col lg:col-span-7 lg:flex"
                :class="mobileTab === 'code' || mobileTab === 'output' ? 'flex' : 'hidden'"
            >
                <!-- Code Editor Area (full height on mobile `code` tab, flex-1 on desktop) -->
                <div
                    class="min-h-0 flex-1 flex-col bg-[#1e1e1e] lg:flex"
                    :class="mobileTab === 'code' ? 'flex' : 'hidden'"
                >
                    <!-- Mobile Editor Mode Toggle (Touch Editor vs Monaco for external keyboard) -->
                    <div class="flex shrink-0 items-center justify-between border-b border-slate-800 bg-slate-900/70 px-3 py-1.5 text-[11px] text-slate-400 lg:hidden">
                        <span class="inline-flex items-center gap-1.5">
                            <span>{{ useTouchEditor ? 'Mobile Touch Editor' : 'Monaco Editor' }}</span>
                            <span
                                v-if="draftStatus !== 'idle'"
                                class="inline-flex items-center gap-0.5 text-[10px]"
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
                            @edit="telemetry.recordEdit"
                        />
                        <MonacoCodeEditor
                            v-else
                            v-model="code"
                            :language="selectedLanguage?.monaco_language ?? 'cpp'"
                            @edit="telemetry.recordEdit"
                        />
                    </div>

                    <p
                        v-if="aiDetectionEnabled"
                        class="shrink-0 border-t border-slate-800 bg-slate-900 px-3 py-1 text-[11px] text-slate-400"
                    >
                        Pasted code, typing activity and time away from this page are recorded and may be reviewed by your lecturer.
                    </p>
                </div>

                <!-- Output & Verdicts Area (full height on mobile `output` tab, h-60 bottom drawer on desktop) -->
                <div
                    class="min-h-0 flex-1 flex-col border-slate-800 bg-slate-900/90 lg:flex lg:h-60 lg:flex-none lg:border-t"
                    :class="mobileTab === 'output' ? 'flex' : 'hidden'"
                >
                    <div class="flex shrink-0 items-center justify-between border-b border-slate-800 px-3 sm:px-4">
                        <div class="flex gap-1">
                            <button
                                v-if="session.allow_custom_run"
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
                                Verdicts ({{ submissionList.length }})
                            </button>
                        </div>

                        <p v-if="actionError" class="truncate text-xs text-rose-400">{{ actionError }}</p>
                    </div>

                    <div v-if="bottomTab === 'custom' && session.allow_custom_run" class="grid min-h-0 flex-1 grid-cols-1 gap-3 overflow-y-auto p-3 sm:grid-cols-2">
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
                                customOutput
                                    ? (customOutput.compile_output || customOutput.stderr || customOutput.stdout || '(empty output)')
                                    : 'Tap "Run Code" to test your program against custom input.'
                            }}</pre>
                        </div>
                    </div>

                    <div v-else class="min-h-0 flex-1 space-y-3 overflow-y-auto p-4 text-xs">
                        <div v-if="actionError" class="rounded-lg border border-rose-500/30 bg-rose-500/10 p-3 text-rose-200">
                            {{ actionError }}
                        </div>

                        <div v-if="!latestSubmission" class="text-slate-500">
                            Tap <strong>Submit</strong> to evaluate your solution across all subtasks.
                        </div>

                        <template v-else>
                            <div
                                v-for="sub in (isMobileViewport ? submissionList : [latestSubmission])"
                                :key="sub.id"
                                class="space-y-3 rounded-xl border border-slate-800 bg-slate-950/60 p-3.5"
                            >
                                <div class="flex items-center justify-between">
                                    <span class="font-semibold text-white">Submission #{{ sub.id }}</span>
                                    <span class="rounded px-2.5 py-0.5 font-mono font-semibold" :class="verdictClass(sub.verdict)">
                                        {{ sub.verdict }}{{ sub.total_score !== null ? ` (${sub.total_score} pts)` : '' }}
                                    </span>
                                </div>

                                <div v-if="sub.subtasks.length > 0" class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                    <div
                                        v-for="st in sub.subtasks"
                                        :key="st.subtask_id"
                                        class="flex items-center justify-between rounded-lg border border-slate-800 bg-slate-900 px-3 py-2 font-mono text-[11px]"
                                    >
                                        <span class="truncate text-slate-300">{{ st.name }}</span>
                                        <span class="rounded px-1.5 py-0.5 font-semibold" :class="verdictClass(st.verdict)">
                                            {{ st.verdict }}{{ !st.is_sample ? ` ${st.earned_points}/${st.points}` : '' }}
                                        </span>
                                    </div>
                                </div>

                                <pre
                                    v-if="sub.compile_output"
                                    class="overflow-x-auto rounded-lg border border-purple-500/30 bg-purple-950/30 p-3 font-mono text-[11px] text-purple-200"
                                >{{ sub.compile_output }}</pre>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sticky Thumb-Friendly Mobile Action Footer (< lg) -->
        <footer class="flex shrink-0 items-center gap-2 border-t border-slate-800 bg-slate-900/95 px-3 py-2.5 lg:hidden">
            <button
                v-if="session.allow_custom_run"
                type="button"
                :disabled="runningCustom"
                class="flex flex-1 items-center justify-center gap-1.5 rounded-xl border border-slate-700 bg-slate-800 py-2.5 text-sm font-semibold text-white active:bg-slate-700 disabled:opacity-60"
                @click="runCustom"
            >
                <Play class="h-4 w-4 text-emerald-400" />
                {{ runningCustom ? 'Running...' : 'Run Code' }}
            </button>

            <button
                type="button"
                :disabled="submitting || !session.is_accepting_submissions"
                class="flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-indigo-600 py-2.5 text-sm font-semibold text-white active:bg-indigo-500 disabled:cursor-not-allowed disabled:opacity-50"
                @click="submitSolution"
            >
                <Send class="h-4 w-4" />
                {{ submitting ? 'Submitting...' : 'Submit' }}
            </button>
        </footer>
    </div>
</template>

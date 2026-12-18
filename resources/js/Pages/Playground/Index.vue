<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import {
    ArrowLeft,
    Check,
    CloudCheck,
    Code2,
    Copy,
    Download,
    Play,
    RotateCcw,
    Terminal,
    Trash2,
} from 'lucide-vue-next';
import MobileCodeEditor from '@/Components/MobileCodeEditor.vue';
import MonacoCodeEditor from '@/Components/MonacoCodeEditor.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import type { LanguageItem, SharedPageProps } from '@/types';

interface RunResult {
    verdict: string;
    status_description: string;
    stdout: string;
    stderr: string;
    compile_output: string;
    time_ms: number | null;
    memory_kb: number | null;
}

const props = defineProps<{
    languages: LanguageItem[];
    defaultLanguageId: number | null;
    defaultCode: string;
    timeLimitSec: number;
    memoryLimitMb: number;
}>();

const page = usePage<SharedPageProps>();
const currentUserId = computed(() => page.props.auth.user?.id ?? 'guest');

function draftCodeKey(langId: number): string {
    return `amoj:playground:code:u${currentUserId.value}:l${langId}`;
}

function draftLangKey(): string {
    return `amoj:playground:lang:u${currentUserId.value}`;
}

function draftStdinKey(): string {
    return `amoj:playground:stdin:u${currentUserId.value}`;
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

const mobileTab = ref<'code' | 'io'>('code');
const isMobileViewport = ref(false);
const preferMonacoOnMobile = ref(false);

const selectedLanguageId = ref<number>(props.defaultLanguageId ?? props.languages[0]?.id ?? 0);
const code = ref<string>(props.defaultCode);
const stdin = ref<string>('');
const draftStatus = ref<'idle' | 'saving' | 'saved' | 'restored'>('idle');
let draftSaveTimer: number | null = null;
let stdinSaveTimer: number | null = null;
let hydratingDraft = false;

const running = ref(false);
const runResult = ref<RunResult | null>(null);
const actionError = ref<string | null>(null);
const copiedOutput = ref(false);

const selectedLanguage = computed(() =>
    props.languages.find((l) => l.id === selectedLanguageId.value) ?? props.languages[0]
);
const useTouchEditor = computed(() => isMobileViewport.value && !preferMonacoOnMobile.value);

const renderedOutputText = computed(() => {
    if (!runResult.value) {
        return '';
    }
    const parts: string[] = [];
    if (runResult.value.compile_output) {
        parts.push(runResult.value.compile_output.trimEnd());
    }
    if (runResult.value.stderr) {
        parts.push(runResult.value.stderr.trimEnd());
    }
    if (runResult.value.stdout) {
        parts.push(runResult.value.stdout);
    }
    return parts.length > 0 ? parts.join('\n') : '(program exited with empty output)';
});

const outputToneClass = computed(() => {
    if (!runResult.value) {
        return 'text-slate-400';
    }
    if (runResult.value.verdict === 'CE' || (runResult.value.compile_output && !runResult.value.stdout)) {
        return 'text-purple-200';
    }
    if (runResult.value.verdict !== 'AC' || runResult.value.stderr) {
        return 'text-rose-300';
    }
    return 'text-emerald-300';
});

function verdictBadgeClass(verdict: string): string {
    switch (verdict) {
        case 'AC':
            return 'bg-emerald-500/20 text-emerald-300';
        case 'CE':
            return 'bg-purple-500/20 text-purple-300';
        case 'TLE':
            return 'bg-amber-500/20 text-amber-300';
        default:
            return 'bg-rose-500/20 text-rose-300';
    }
}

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
    safeWriteStorage(draftStdinKey(), stdin.value);
    draftStatus.value = 'saved';
}

function handleVisibilityChange(): void {
    if (document.visibilityState === 'hidden') {
        flushDraftNow();
    }
}

function handleGlobalKeydown(event: KeyboardEvent): void {
    if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') {
        event.preventDefault();
        if (!running.value && props.languages.length > 0) {
            void runCode();
        }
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

watch(stdin, () => {
    if (hydratingDraft) {
        return;
    }
    if (stdinSaveTimer) {
        window.clearTimeout(stdinSaveTimer);
    }
    stdinSaveTimer = window.setTimeout(() => {
        safeWriteStorage(draftStdinKey(), stdin.value);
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
    } else {
        code.value = targetLang?.starter_template ?? '';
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
        stdin.value = savedStdin;
    }

    window.setTimeout(() => {
        hydratingDraft = false;
    }, 0);

    checkViewport();
    window.addEventListener('resize', checkViewport);
    window.addEventListener('beforeunload', flushDraftNow);
    document.addEventListener('visibilitychange', handleVisibilityChange);
    window.addEventListener('keydown', handleGlobalKeydown);
});

onBeforeUnmount(() => {
    flushDraftNow();
    window.removeEventListener('resize', checkViewport);
    window.removeEventListener('beforeunload', flushDraftNow);
    document.removeEventListener('visibilitychange', handleVisibilityChange);
    window.removeEventListener('keydown', handleGlobalKeydown);
});

function resetToStarter(): void {
    if (!confirm('Reset the playground editor to this language starter template?')) {
        return;
    }
    if (selectedLanguageId.value) {
        safeRemoveStorage(draftCodeKey(selectedLanguageId.value));
    }
    hydratingDraft = true;
    code.value = selectedLanguage.value?.starter_template ?? '';
    draftStatus.value = 'idle';
    window.setTimeout(() => {
        hydratingDraft = false;
    }, 0);
}

function downloadSource(): void {
    const ext = selectedLanguage.value?.file_extension || 'txt';
    const blob = new Blob([code.value], { type: 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `main.${ext}`;
    link.click();
    URL.revokeObjectURL(url);
}

function copyOutput(): void {
    if (!runResult.value) {
        return;
    }
    navigator.clipboard?.writeText(renderedOutputText.value);
    copiedOutput.value = true;
    window.setTimeout(() => (copiedOutput.value = false), 1500);
}

async function runCode(): Promise<void> {
    if (!selectedLanguageId.value) {
        actionError.value = 'No active compiler language is configured.';
        return;
    }
    if (!code.value.trim()) {
        actionError.value = 'Please write some code before running.';
        return;
    }

    actionError.value = null;
    running.value = true;
    if (isMobileViewport.value) {
        mobileTab.value = 'io';
    }

    try {
        const { data } = await axios.post(route('playground.run'), {
            language_id: selectedLanguageId.value,
            source_code: code.value,
            stdin: stdin.value,
        });
        runResult.value = data;
    } catch (err: unknown) {
        if (axios.isAxiosError(err)) {
            actionError.value = (err.response?.data as { message?: string })?.message ?? 'Compilation or execution failed.';
        } else {
            actionError.value = 'Compilation or execution failed.';
        }
    } finally {
        running.value = false;
    }
}
</script>

<template>
    <Head title="Code Playground" />

    <div class="flex h-dvh flex-col overflow-hidden bg-slate-950 text-slate-100">
        <!-- Top Toolbar -->
        <header class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-b border-slate-800 bg-slate-900/95 px-3 py-2 lg:h-14 lg:flex-nowrap lg:px-4 lg:py-0">
            <div class="flex min-w-0 items-center gap-2.5">
                <Link
                    :href="route('dashboard')"
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-slate-800 bg-slate-950 px-2.5 py-1.5 text-xs text-slate-300 hover:text-white"
                >
                    <ArrowLeft class="h-3.5 w-3.5" />
                    <span class="hidden sm:inline">Dashboard</span>
                </Link>

                <div class="flex min-w-0 items-center gap-2">
                    <div class="hidden h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-indigo-600/20 text-indigo-400 ring-1 ring-indigo-500/30 sm:flex">
                        <Terminal class="h-4 w-4" />
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <h1 class="truncate text-sm font-semibold text-white">Code Playground</h1>
                            <span class="hidden rounded bg-emerald-500/15 px-1.5 py-0.5 text-[10px] font-medium text-emerald-300 sm:inline">
                                Sandbox Compiler
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <span
                    v-if="selectedLanguage?.compiler_flags"
                    class="hidden rounded-lg border border-slate-800 bg-slate-950 px-2.5 py-1 font-mono text-[11px] text-slate-400 xl:inline"
                >
                    {{ selectedLanguage.compiler_flags }}
                </span>

                <span
                    v-if="draftStatus !== 'idle'"
                    class="hidden items-center gap-1 rounded-lg bg-slate-950/80 px-2 py-1 text-[11px] md:inline-flex"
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

                <select
                    v-model="selectedLanguageId"
                    :disabled="languages.length === 0"
                    aria-label="Programming language"
                    class="max-w-[140px] rounded-lg border border-slate-700 bg-slate-950 px-2 py-1.5 text-xs text-white focus:border-indigo-500 focus:outline-none sm:max-w-none sm:px-2.5"
                >
                    <option v-for="lang in languages" :key="lang.id" :value="lang.id">
                        {{ lang.name }}
                    </option>
                </select>

                <ThemeToggle compact />

                <button
                    type="button"
                    title="Download source file"
                    class="rounded-lg border border-slate-700 bg-slate-950 p-1.5 text-slate-400 hover:text-white"
                    @click="downloadSource"
                >
                    <Download class="h-3.5 w-3.5" />
                </button>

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
                    :disabled="running || languages.length === 0"
                    title="Compile & Run (Ctrl+Enter)"
                    class="hidden items-center gap-1.5 rounded-lg bg-emerald-600 px-4 py-1.5 text-xs font-semibold text-white transition hover:bg-emerald-500 disabled:cursor-not-allowed disabled:opacity-60 lg:inline-flex"
                    @click="runCode"
                >
                    <Play class="h-3.5 w-3.5" />
                    {{ running ? 'Compiling & Running...' : 'Compile & Run' }}
                </button>
            </div>
        </header>

        <!-- Mobile Tab Switcher (< lg) -->
        <div class="grid shrink-0 grid-cols-2 border-b border-slate-800 bg-slate-900/80 lg:hidden">
            <button
                type="button"
                class="flex items-center justify-center gap-1.5 border-b-2 py-2.5 text-xs font-semibold transition"
                :class="mobileTab === 'code' ? 'border-indigo-500 text-white' : 'border-transparent text-slate-400'"
                @click="mobileTab = 'code'"
            >
                <Code2 class="h-3.5 w-3.5" />
                Code ({{ selectedLanguage?.file_extension ?? 'src' }})
            </button>
            <button
                type="button"
                class="flex items-center justify-center gap-1.5 border-b-2 py-2.5 text-xs font-semibold transition"
                :class="mobileTab === 'io' ? 'border-indigo-500 text-white' : 'border-transparent text-slate-400'"
                @click="mobileTab = 'io'"
            >
                <Terminal class="h-3.5 w-3.5" />
                Input & Output
                <span
                    v-if="runResult"
                    class="rounded px-1.5 py-0.5 font-mono text-[10px]"
                    :class="verdictBadgeClass(runResult.verdict)"
                >
                    {{ runResult.verdict }}
                </span>
            </button>
        </div>

        <!-- Main Workspace -->
        <div v-if="languages.length === 0" class="flex flex-1 items-center justify-center p-6 text-center">
            <div class="max-w-md rounded-2xl border border-slate-800 bg-slate-900/70 p-6">
                <Terminal class="mx-auto h-8 w-8 text-slate-500" />
                <h2 class="mt-3 text-base font-semibold text-white">No Active Compilers</h2>
                <p class="mt-1 text-xs text-slate-400">
                    Ask your lecturer to enable at least one programming language in the Language Registry before running code.
                </p>
            </div>
        </div>

        <div v-else class="grid min-h-0 flex-1 grid-cols-1 lg:grid-cols-12">
            <!-- Code Editor Pane -->
            <div
                class="min-h-0 flex-col border-slate-800 bg-[#1e1e1e] lg:col-span-8 lg:flex lg:border-r"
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

            <!-- Input & Compiler Output Pane -->
            <div
                class="min-h-0 flex-col bg-slate-900/70 lg:col-span-4 lg:flex"
                :class="mobileTab === 'io' ? 'flex' : 'hidden'"
            >
                <div class="flex shrink-0 items-center justify-between border-b border-slate-800 bg-slate-900/90 px-4 py-2.5 text-[11px] text-slate-400">
                    <span class="font-mono">
                        Limit: {{ timeLimitSec.toFixed(1) }}s · {{ memoryLimitMb }} MB
                    </span>
                    <span class="hidden text-slate-500 lg:inline">Shortcut: Ctrl+Enter</span>
                </div>

                <div class="grid min-h-0 flex-1 grid-rows-2 gap-3 p-3.5 sm:p-4">
                    <!-- Standard Input -->
                    <div class="flex min-h-0 flex-col">
                        <div class="flex items-center justify-between">
                            <label for="playground-stdin" class="text-xs font-semibold text-slate-300">
                                Standard Input (stdin)
                            </label>
                            <button
                                v-if="stdin"
                                type="button"
                                class="inline-flex items-center gap-1 text-[11px] text-slate-400 hover:text-white"
                                @click="stdin = ''"
                            >
                                <Trash2 class="h-3 w-3" />
                                Clear
                            </button>
                        </div>
                        <textarea
                            id="playground-stdin"
                            v-model="stdin"
                            placeholder="Optional input read by scanf / cin / input()..."
                            class="mt-1.5 min-h-0 flex-1 resize-none rounded-xl border border-slate-800 bg-slate-950 p-3 font-mono text-sm text-slate-200 placeholder:text-slate-600 focus:border-indigo-500 focus:outline-none sm:text-xs"
                        />
                    </div>

                    <!-- Compiler & Program Output -->
                    <div class="flex min-h-0 flex-col">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold text-slate-300">Compiler & Output</span>
                            <div class="flex items-center gap-2">
                                <span
                                    v-if="runResult"
                                    class="inline-flex items-center gap-1.5 rounded px-2 py-0.5 font-mono text-[11px] font-semibold"
                                    :class="verdictBadgeClass(runResult.verdict)"
                                >
                                    {{ runResult.status_description }}
                                    <span v-if="runResult.time_ms !== null" class="font-normal opacity-80">
                                        · {{ runResult.time_ms }}ms
                                    </span>
                                </span>
                                <button
                                    v-if="runResult"
                                    type="button"
                                    class="inline-flex items-center gap-1 text-[11px] text-slate-400 hover:text-white"
                                    @click="copyOutput"
                                >
                                    <Check v-if="copiedOutput" class="h-3 w-3 text-emerald-400" />
                                    <Copy v-else class="h-3 w-3" />
                                    {{ copiedOutput ? 'Copied' : 'Copy' }}
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="actionError"
                            class="mt-1.5 rounded-xl border border-rose-500/30 bg-rose-500/10 p-3 text-xs text-rose-200"
                        >
                            {{ actionError }}
                        </div>

                        <pre
                            class="mt-1.5 min-h-0 flex-1 overflow-auto rounded-xl border border-slate-800 bg-slate-950 p-3 font-mono text-xs leading-relaxed"
                            :class="outputToneClass"
                        >{{
                            running
                                ? 'Compiling and running inside sandbox...'
                                : runResult
                                  ? renderedOutputText
                                  : 'Click "Compile & Run" (or press Ctrl+Enter) to compile and test your code.'
                        }}</pre>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sticky Thumb-Friendly Mobile Action Footer (< lg) -->
        <footer v-if="languages.length > 0" class="flex shrink-0 items-center gap-2 border-t border-slate-800 bg-slate-900/95 px-3 py-2.5 lg:hidden">
            <button
                type="button"
                :disabled="running"
                class="flex flex-1 items-center justify-center gap-2 rounded-xl bg-emerald-600 py-2.5 text-sm font-semibold text-white active:bg-emerald-500 disabled:opacity-60"
                @click="runCode"
            >
                <Play class="h-4 w-4" />
                {{ running ? 'Compiling & Running...' : 'Compile & Run' }}
            </button>
        </footer>
    </div>
</template>

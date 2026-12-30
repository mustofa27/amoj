<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Save } from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';

type ReviewStatus = 'unreviewed' | 'cleared' | 'flagged' | 'confirmed';

const props = defineProps<{
    session: { id: number; title: string };
    report: {
        id: number;
        score: number;
        level: string;
        signals: Array<{ key: string; label: string; detail: string; points: number }>;
        telemetry: {
            typed_chars: number;
            external_count: number;
            active_ms: number;
            away_count: number;
            away_ms: number;
            external_inserts: Array<{
                text: string;
                chars: number;
                seconds_before_submit: number;
                seconds_after_return: number | null;
            }>;
        } | null;
        external_lines: number[];
        review_status: ReviewStatus;
        reviewer_notes: string;
        reviewer_name: string | null;
        reviewed_at: string | null;
    };
    submission: {
        id: number;
        student_name: string;
        student_nim: string | null;
        problem_title: string;
        language: string;
        verdict: string;
        total_score: number;
        submitted_at: string;
        source_code: string;
    };
    attempts: Array<{ id: number; submission_id: number; score: number; level: string; review_status: ReviewStatus }>;
}>();

const lines = computed(() => props.submission.source_code.replace(/\r\n?/g, '\n').split('\n'));
const externalLines = computed(() => new Set(props.report.external_lines));

const reviewForm = useForm({
    review_status: props.report.review_status,
    reviewer_notes: props.report.reviewer_notes,
});

function saveReview(): void {
    reviewForm.patch(route('staff.sessions.ai-detection.review', [props.session.id, props.report.id]), {
        preserveScroll: true,
    });
}

function duration(seconds: number): string {
    if (seconds < 60) return `${Math.round(seconds)} s`;
    if (seconds < 3600) return `${Math.round(seconds / 60)} min`;
    return `${(seconds / 3600).toFixed(1)} h`;
}
</script>

<template>
    <Head :title="`AI Use Review — Submission #${submission.id}`" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex items-center gap-3">
                <Link
                    :href="route('staff.sessions.ai-detection.index', session.id)"
                    aria-label="Back to AI Use Review"
                    class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-slate-800 bg-slate-900 text-slate-300 hover:text-white"
                >
                    <ArrowLeft class="h-4 w-4" />
                </Link>
                <div>
                    <h1 class="text-xl font-bold text-white">
                        {{ submission.student_name }}: {{ submission.problem_title }}
                    </h1>
                    <p class="text-xs text-slate-400">
                        NIM {{ submission.student_nim || '—' }} · Submission #{{ submission.id }} · {{ submission.language }} ·
                        {{ submission.verdict }} ({{ submission.total_score }} pts) · {{ submission.submitted_at }}
                    </p>
                </div>
            </div>

            <nav v-if="attempts.length > 1" aria-label="Attempts" class="flex flex-wrap items-center gap-2 text-xs">
                <span class="text-slate-400">Attempts:</span>
                <Link
                    v-for="attempt in attempts"
                    :key="attempt.id"
                    :href="route('staff.sessions.ai-detection.show', [session.id, attempt.id])"
                    class="rounded-lg px-2.5 py-1"
                    :class="attempt.id === report.id ? 'bg-indigo-600 text-white' : 'bg-slate-800 text-slate-300 hover:bg-slate-700'"
                >
                    #{{ attempt.submission_id }} · score {{ attempt.score }}
                </Link>
            </nav>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
                <div class="space-y-6 lg:col-span-5">
                    <section class="rounded-2xl border border-slate-800 bg-slate-900/60 p-5">
                        <h2 class="text-sm font-semibold text-white">
                            Evidence score {{ report.score }} of 100 <span class="font-normal text-slate-400">({{ report.level }})</span>
                        </h2>
                        <p class="mt-1 text-xs text-slate-400">
                            A guide for review, not proof. Students may paste their own code from another editor, and activity is reported by the student's browser.
                        </p>

                        <p v-if="report.signals.length === 0" class="mt-4 text-xs text-slate-300">Nothing unusual was found.</p>
                        <ul v-else class="mt-4 space-y-3">
                            <li v-for="signal in report.signals" :key="signal.key" class="flex justify-between gap-3 text-xs">
                                <div>
                                    <p class="font-medium text-white">{{ signal.label }}</p>
                                    <p class="mt-0.5 leading-5 text-slate-400">{{ signal.detail }}</p>
                                </div>
                                <span class="shrink-0 font-mono text-slate-300">{{ signal.points > 0 ? `+${signal.points}` : 'Info' }}</span>
                            </li>
                        </ul>

                        <p v-if="!report.telemetry" class="mt-5 border-t border-slate-800 pt-4 text-xs text-slate-400">
                            No paste or typing record exists for this submission, so the evidence is weaker.
                        </p>
                        <dl v-else class="mt-5 grid grid-cols-2 gap-3 border-t border-slate-800 pt-4 text-xs">
                            <div>
                                <dt class="text-slate-400">Typed</dt>
                                <dd class="text-white">{{ report.telemetry.typed_chars }} characters</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Time spent typing</dt>
                                <dd class="text-white">{{ duration(report.telemetry.active_ms / 1000) }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Outside inserts</dt>
                                <dd class="text-white">{{ report.telemetry.external_count }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Left the page</dt>
                                <dd class="text-white">
                                    {{ report.telemetry.away_count }} times, {{ duration(report.telemetry.away_ms / 1000) }}
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <form class="rounded-2xl border border-slate-800 bg-slate-900/60 p-5" @submit.prevent="saveReview">
                        <h2 class="text-sm font-semibold text-white">Your review</h2>
                        <p v-if="report.reviewer_name" class="mt-1 text-xs text-slate-400">
                            Last reviewed by {{ report.reviewer_name }} on {{ report.reviewed_at }}
                        </p>

                        <label class="mt-4 block text-xs text-slate-300">
                            Decision
                            <select
                                v-model="reviewForm.review_status"
                                class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white"
                            >
                                <option value="unreviewed">Unreviewed</option>
                                <option value="cleared">Cleared</option>
                                <option value="flagged">Flagged for oral verification</option>
                                <option value="confirmed">Confirmed AI use</option>
                            </select>
                        </label>

                        <label class="mt-3 block text-xs text-slate-300">
                            Notes
                            <textarea
                                v-model="reviewForm.reviewer_notes"
                                rows="3"
                                maxlength="2000"
                                class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 p-3 text-xs text-slate-200 focus:border-indigo-500 focus:outline-none"
                            />
                        </label>
                        <p v-if="reviewForm.errors.reviewer_notes" class="mt-1 text-xs text-rose-300">{{ reviewForm.errors.reviewer_notes }}</p>

                        <button
                            type="submit"
                            :disabled="reviewForm.processing"
                            class="mt-3 inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-500 disabled:opacity-50"
                        >
                            <Save class="h-3.5 w-3.5" />
                            Save Review
                        </button>
                    </form>
                </div>

                <div class="min-w-0 space-y-6 lg:col-span-7">
                    <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900/60">
                        <div class="border-b border-slate-800 px-4 py-3">
                            <h2 class="text-sm font-semibold text-white">Submitted code</h2>
                            <p v-if="externalLines.size > 0" class="text-xs text-slate-400">
                                Highlighted lines match text inserted from outside the editor.
                            </p>
                        </div>
                        <div class="max-h-[62vh] overflow-auto bg-slate-950 py-2 font-mono text-xs">
                            <div
                                v-for="(line, idx) in lines"
                                :key="idx"
                                class="flex w-max min-w-full border-l-2 px-3 leading-5"
                                :class="externalLines.has(idx + 1) ? 'border-amber-400 bg-amber-500/20' : 'border-transparent'"
                            >
                                <span class="w-9 shrink-0 select-none pr-3 text-right text-slate-600">{{ idx + 1 }}</span>
                                <span class="whitespace-pre text-slate-200">{{ line || ' ' }}</span>
                            </div>
                        </div>
                    </section>

                    <section
                        v-if="report.telemetry && report.telemetry.external_inserts.length > 0"
                        class="rounded-2xl border border-slate-800 bg-slate-900/60 p-5"
                    >
                        <h2 class="text-sm font-semibold text-white">Text inserted from outside</h2>
                        <details
                            v-for="(insert, idx) in report.telemetry.external_inserts"
                            :key="idx"
                            class="mt-3 text-xs text-slate-300"
                        >
                            <summary class="cursor-pointer">
                                {{ insert.chars }} characters, {{ duration(insert.seconds_before_submit) }} before submitting<template
                                    v-if="insert.seconds_after_return !== null"
                                >, {{ duration(insert.seconds_after_return) }} after returning to the page</template>
                            </summary>
                            <pre class="mt-2 max-h-72 overflow-auto rounded-lg border border-slate-800 bg-slate-950 p-3 font-mono text-slate-200">{{ insert.text }}</pre>
                        </details>
                    </section>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, CheckCircle2, Flag, Save, ShieldAlert } from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';

interface MatchedFragment {
    a_start_line: number;
    a_end_line: number;
    b_start_line: number;
    b_end_line: number;
    token_count: number;
}

interface SubDetail {
    id: number;
    nim: string | null;
    name: string;
    language: string;
    verdict: string;
    score: number;
    submitted_at: string;
    source_code: string;
}

const props = defineProps<{
    session: { id: number; title: string };
    pair: {
        id: number;
        run_id: number;
        problem_title: string;
        engine: string;
        similarity_percent: number;
        longest_fragment: number;
        total_overlap: number;
        matched_fragments: MatchedFragment[];
        review_status: 'unreviewed' | 'cleared' | 'flagged' | 'confirmed';
        reviewer_notes: string;
        reviewer_name: string | null;
        reviewed_at: string | null;
        submission_a: SubDetail;
        submission_b: SubDetail;
    };
}>();

const activeFragmentIdx = ref<number | null>(null);

const linesA = computed(() => props.pair.submission_a.source_code.replace(/\r\n/g, '\n').split('\n'));
const linesB = computed(() => props.pair.submission_b.source_code.replace(/\r\n/g, '\n').split('\n'));

const palette = [
    'bg-rose-500/20 border-l-2 border-rose-400',
    'bg-amber-500/20 border-l-2 border-amber-400',
    'bg-fuchsia-500/20 border-l-2 border-fuchsia-400',
    'bg-sky-500/20 border-l-2 border-sky-400',
    'bg-emerald-500/20 border-l-2 border-emerald-400',
];

function lineHighlightClass(side: 'a' | 'b', lineNumber: number): string {
    const frags = props.pair.matched_fragments;
    for (let i = 0; i < frags.length; i++) {
        const f = frags[i];
        const start = side === 'a' ? f.a_start_line : f.b_start_line;
        const end = side === 'a' ? f.a_end_line : f.b_end_line;
        if (lineNumber >= start && lineNumber <= end) {
            if (activeFragmentIdx.value !== null && activeFragmentIdx.value !== i) {
                return 'bg-slate-800/40';
            }
            return palette[i % palette.length];
        }
    }
    return '';
}

const reviewForm = useForm({
    review_status: props.pair.review_status,
    reviewer_notes: props.pair.reviewer_notes,
});

function saveReview(status?: 'cleared' | 'flagged' | 'confirmed'): void {
    if (status) {
        reviewForm.review_status = status;
    }
    reviewForm.patch(route('staff.sessions.plagiarism.review', [props.session.id, props.pair.id]), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head :title="`Compare #${pair.submission_a.id} vs #${pair.submission_b.id}`" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex items-center gap-3">
                    <Link
                        :href="route('staff.sessions.plagiarism.index', { session: session.id, run: pair.run_id })"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-800 bg-slate-900 text-slate-300 hover:text-white"
                    >
                        <ArrowLeft class="h-4 w-4" />
                    </Link>
                    <div>
                        <div class="flex items-center gap-2.5">
                            <h1 class="text-xl font-bold text-white">Side-by-Side Code Comparison</h1>
                            <span class="rounded-full bg-rose-500/20 px-3 py-0.5 font-mono text-sm font-bold text-rose-300">
                                {{ pair.similarity_percent }}% Similarity
                            </span>
                        </div>
                        <p class="text-xs text-slate-400">
                            {{ pair.problem_title }} · {{ pair.matched_fragments.length }} matched block(s) · Longest block: {{ pair.longest_fragment }} normalized tokens
                        </p>
                    </div>
                </div>

                <!-- Quick Review Buttons -->
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-1.5 text-xs font-semibold text-emerald-300 transition hover:bg-emerald-500/20"
                        @click="saveReview('cleared')"
                    >
                        <CheckCircle2 class="h-3.5 w-3.5" />
                        Mark Cleared
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-1.5 text-xs font-semibold text-amber-300 transition hover:bg-amber-500/20"
                        @click="saveReview('flagged')"
                    >
                        <Flag class="h-3.5 w-3.5" />
                        Flag for Viva
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-rose-600 px-3.5 py-1.5 text-xs font-semibold text-white transition hover:bg-rose-500"
                        @click="saveReview('confirmed')"
                    >
                        <ShieldAlert class="h-3.5 w-3.5" />
                        Confirm Plagiarism
                    </button>
                </div>
            </div>

            <!-- Matched Fragment Filter Pills -->
            <div v-if="pair.matched_fragments.length > 0" class="flex flex-wrap items-center gap-2">
                <span class="text-xs text-slate-400">Matched Regions:</span>
                <button
                    type="button"
                    class="rounded-full px-2.5 py-1 text-xs font-medium transition"
                    :class="activeFragmentIdx === null ? 'bg-indigo-600 text-white' : 'bg-slate-800 text-slate-300 hover:bg-slate-700'"
                    @click="activeFragmentIdx = null"
                >
                    All ({{ pair.matched_fragments.length }})
                </button>
                <button
                    v-for="(frag, idx) in pair.matched_fragments"
                    :key="idx"
                    type="button"
                    class="rounded-full px-2.5 py-1 font-mono text-[11px] transition"
                    :class="activeFragmentIdx === idx ? 'bg-rose-600 text-white' : 'bg-slate-900 text-slate-300 ring-1 ring-slate-800 hover:bg-slate-800'"
                    @click="activeFragmentIdx = activeFragmentIdx === idx ? null : idx"
                >
                    #{{ idx + 1 }}: L{{ frag.a_start_line }}–{{ frag.a_end_line }} ↔ L{{ frag.b_start_line }}–{{ frag.b_end_line }} ({{ frag.token_count }}t)
                </button>
            </div>

            <!-- Side-by-Side Highlighted Source Code -->
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <!-- Left: Submission A -->
                <div class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900/70">
                    <div class="border-b border-slate-800 bg-slate-900 px-4 py-3">
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-white">{{ pair.submission_a.name }}</span>
                            <span class="font-mono text-xs text-indigo-300">
                                {{ pair.submission_a.verdict }} · {{ pair.submission_a.score }} pts
                            </span>
                        </div>
                        <p class="mt-0.5 font-mono text-[11px] text-slate-400">
                            NIM {{ pair.submission_a.nim || '—' }} · #{{ pair.submission_a.id }} · {{ pair.submission_a.submitted_at }}
                        </p>
                    </div>
                    <div class="max-h-[62vh] overflow-auto bg-slate-950 py-2 font-mono text-xs">
                        <div
                            v-for="(line, idx) in linesA"
                            :key="idx"
                            class="flex px-3 leading-5"
                            :class="lineHighlightClass('a', idx + 1)"
                        >
                            <span class="w-9 shrink-0 select-none pr-3 text-right text-slate-600">{{ idx + 1 }}</span>
                            <span class="whitespace-pre text-slate-200">{{ line || ' ' }}</span>
                        </div>
                    </div>
                </div>

                <!-- Right: Submission B -->
                <div class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900/70">
                    <div class="border-b border-slate-800 bg-slate-900 px-4 py-3">
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-white">{{ pair.submission_b.name }}</span>
                            <span class="font-mono text-xs text-indigo-300">
                                {{ pair.submission_b.verdict }} · {{ pair.submission_b.score }} pts
                            </span>
                        </div>
                        <p class="mt-0.5 font-mono text-[11px] text-slate-400">
                            NIM {{ pair.submission_b.nim || '—' }} · #{{ pair.submission_b.id }} · {{ pair.submission_b.submitted_at }}
                        </p>
                    </div>
                    <div class="max-h-[62vh] overflow-auto bg-slate-950 py-2 font-mono text-xs">
                        <div
                            v-for="(line, idx) in linesB"
                            :key="idx"
                            class="flex px-3 leading-5"
                            :class="lineHighlightClass('b', idx + 1)"
                        >
                            <span class="w-9 shrink-0 select-none pr-3 text-right text-slate-600">{{ idx + 1 }}</span>
                            <span class="whitespace-pre text-slate-200">{{ line || ' ' }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Reviewer Notes Form -->
            <form
                class="rounded-2xl border border-slate-800 bg-slate-900/60 p-5"
                @submit.prevent="saveReview()"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-semibold text-white">Academic Integrity Review Notes</h2>
                        <p v-if="pair.reviewer_name" class="text-xs text-slate-400">
                            Last reviewed by {{ pair.reviewer_name }} on {{ pair.reviewed_at }} (Status: <strong class="capitalize text-white">{{ pair.review_status }}</strong>)
                        </p>
                    </div>
                    <select
                        v-model="reviewForm.review_status"
                        class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-white"
                    >
                        <option value="unreviewed">Unreviewed</option>
                        <option value="cleared">Cleared (False Positive)</option>
                        <option value="flagged">Flagged for Oral Verification</option>
                        <option value="confirmed">Confirmed Plagiarism</option>
                    </select>
                </div>

                <textarea
                    v-model="reviewForm.reviewer_notes"
                    rows="3"
                    placeholder="Record findings (e.g., identical Kadane loop structure with renamed variables cur->tempSum, best->ans)..."
                    class="mt-3 w-full rounded-xl border border-slate-700 bg-slate-950 p-3 text-xs text-slate-200 focus:border-indigo-500 focus:outline-none"
                />

                <div class="mt-3 flex justify-end">
                    <button
                        type="submit"
                        :disabled="reviewForm.processing"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-500"
                    >
                        <Save class="h-3.5 w-3.5" />
                        Save Review
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>

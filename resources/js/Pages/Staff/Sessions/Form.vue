<script setup lang="ts">
import { computed, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, CalendarCheck, Save } from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';

interface ProblemChoice {
    id: number;
    slug: string;
    title: string;
    difficulty: string;
    validation_status: string;
    is_published: boolean;
    total_points: number;
}

interface EditableSession {
    id: number;
    title: string;
    description: string;
    mode: 'lab' | 'exam';
    starts_at: string;
    ends_at: string;
    grace_seconds: number;
    join_pin: string;
    allowed_ip_cidrs: string;
    feedback_policy: 'full' | 'subtask_only' | 'sample_only' | 'deferred';
    allow_custom_run: boolean;
    submission_cooldown_sec: number;
    max_submissions_per_problem: number | null;
    is_published: boolean;
    problem_ids: number[];
}

const props = defineProps<{
    classroom: {
        id: number;
        course_code: string;
        name: string;
        semester: string;
    };
    session: EditableSession | null;
    problems: ProblemChoice[];
}>();

const isEditing = computed(() => props.session !== null);

const now = new Date();
const twoHoursLater = new Date(now.getTime() + 2 * 60 * 60 * 1000);

function toLocalDatetimeInput(date: Date): string {
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

const form = useForm({
    title: props.session?.title ?? '',
    description: props.session?.description ?? '',
    mode: (props.session?.mode ?? 'lab') as 'lab' | 'exam',
    starts_at: props.session?.starts_at ?? toLocalDatetimeInput(now),
    ends_at: props.session?.ends_at ?? toLocalDatetimeInput(twoHoursLater),
    grace_seconds: props.session?.grace_seconds ?? 30,
    join_pin: props.session?.join_pin ?? '',
    allowed_ip_cidrs: props.session?.allowed_ip_cidrs ?? '',
    feedback_policy: (props.session?.feedback_policy ?? 'full') as 'full' | 'subtask_only' | 'sample_only' | 'deferred',
    allow_custom_run: props.session?.allow_custom_run ?? true,
    submission_cooldown_sec: props.session?.submission_cooldown_sec ?? 5,
    max_submissions_per_problem: props.session?.max_submissions_per_problem ?? (null as number | null),
    is_published: props.session?.is_published ?? true,
    problem_ids: [...(props.session?.problem_ids ?? [])] as number[],
});

watch(
    () => form.mode,
    (mode) => {
        if (isEditing.value) {
            return;
        }
        if (mode === 'exam') {
            form.feedback_policy = 'sample_only';
            form.allow_custom_run = true;
            form.submission_cooldown_sec = 15;
            if (!form.join_pin) {
                form.join_pin = String(Math.floor(100000 + Math.random() * 900000));
            }
        } else {
            form.feedback_policy = 'full';
            form.allow_custom_run = true;
            form.submission_cooldown_sec = 5;
        }
    }
);

function submit(): void {
    if (isEditing.value && props.session) {
        form.put(route('staff.sessions.update', props.session.id));
    } else {
        form.post(route('staff.sessions.store', props.classroom.id));
    }
}
</script>

<template>
    <Head :title="isEditing ? `Edit ${session?.title}` : 'New Lab or Exam Session'" />

    <AppLayout>
        <div class="mx-auto max-w-4xl space-y-6">
            <div class="flex items-center gap-3">
                <Link
                    :href="isEditing && session ? route('staff.sessions.show', session.id) : route('staff.classes.show', classroom.id)"
                    class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-800 bg-slate-900 text-slate-300 hover:text-white"
                >
                    <ArrowLeft class="h-4 w-4" />
                </Link>
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-white">
                        {{ isEditing ? 'Edit Lab / Exam Session' : 'Schedule Lab or Exam Session' }}
                    </h1>
                    <p class="text-xs text-slate-400">
                        {{ classroom.course_code }} · {{ classroom.name }} ({{ classroom.semester }})
                    </p>
                </div>
            </div>

            <form class="space-y-6 rounded-2xl border border-slate-800 bg-slate-900/60 p-6" @submit.prevent="submit">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <button
                        type="button"
                        class="rounded-xl border p-4 text-left transition"
                        :class="form.mode === 'lab' ? 'border-sky-500 bg-sky-500/10' : 'border-slate-800 bg-slate-950/60 hover:border-slate-700'"
                        @click="form.mode = 'lab'"
                    >
                        <p class="text-sm font-semibold text-white">Lab Practicum Mode</p>
                        <p class="mt-1 text-xs text-slate-400">Custom input runner enabled, immediate subtask feedback, short cooldown.</p>
                    </button>

                    <button
                        type="button"
                        class="rounded-xl border p-4 text-left transition"
                        :class="form.mode === 'exam' ? 'border-rose-500 bg-rose-500/10' : 'border-slate-800 bg-slate-950/60 hover:border-slate-700'"
                        @click="form.mode = 'exam'"
                    >
                        <p class="text-sm font-semibold text-white">Timed Exam Mode</p>
                        <p class="mt-1 text-xs text-slate-400">Prioritized judge queue, Join PIN attendance, Run Code enabled by default, restricted grading feedback until exam ends.</p>
                    </button>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-slate-300">Session Title *</label>
                        <input
                            v-model="form.title"
                            type="text"
                            required
                            placeholder="e.g. Week 3 Practicum: Loops & Arrays"
                            class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-indigo-500 focus:outline-none"
                        />
                        <p v-if="form.errors.title" class="mt-1 text-xs text-rose-400">{{ form.errors.title }}</p>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-slate-300">Instructions / Description (optional)</label>
                        <textarea
                            v-model="form.description"
                            rows="2"
                            placeholder="Brief notes or rules for students..."
                            class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-indigo-500 focus:outline-none"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-300">Starts At *</label>
                        <input
                            v-model="form.starts_at"
                            type="datetime-local"
                            required
                            class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-indigo-500 focus:outline-none"
                        />
                        <p v-if="form.errors.starts_at" class="mt-1 text-xs text-rose-400">{{ form.errors.starts_at }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-300">Ends At *</label>
                        <input
                            v-model="form.ends_at"
                            type="datetime-local"
                            required
                            class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-indigo-500 focus:outline-none"
                        />
                        <p v-if="form.errors.ends_at" class="mt-1 text-xs text-rose-400">{{ form.errors.ends_at }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-300">Join PIN (optional — enforces attendance check-in)</label>
                        <input
                            v-model="form.join_pin"
                            type="text"
                            placeholder="Leave empty for open entry"
                            class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-sm text-white focus:border-indigo-500 focus:outline-none"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-300">Allowed Lab IP / CIDR (optional, CSV)</label>
                        <input
                            v-model="form.allowed_ip_cidrs"
                            type="text"
                            placeholder="e.g. 10.10.0.0/16, 127.0.0.1/32"
                            class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-sm text-white focus:border-indigo-500 focus:outline-none"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-300">Feedback Visibility Policy</label>
                        <select
                            v-model="form.feedback_policy"
                            class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-indigo-500 focus:outline-none"
                        >
                            <option value="full">Full Subtask & Case Feedback</option>
                            <option value="subtask_only">Subtask Scores Only</option>
                            <option value="sample_only">Sample & Compile Errors Only (Until Exam Ends)</option>
                            <option value="deferred">Deferred (Hidden Until Exam Ends)</option>
                        </select>
                    </div>

                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-300">Cooldown (s)</label>
                            <input
                                v-model.number="form.submission_cooldown_sec"
                                type="number"
                                min="0"
                                max="300"
                                class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-2 font-mono text-sm text-white"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-300">Grace (s)</label>
                            <input
                                v-model.number="form.grace_seconds"
                                type="number"
                                min="0"
                                max="600"
                                class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-2 font-mono text-sm text-white"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-300">Max Tries</label>
                            <input
                                v-model.number="form.max_submissions_per_problem"
                                type="number"
                                min="1"
                                max="200"
                                placeholder="∞"
                                class="mt-1.5 w-full rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-2 font-mono text-sm text-white"
                            />
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-6 sm:col-span-2">
                        <label class="flex items-center gap-2 text-xs text-slate-300">
                            <input
                                v-model="form.allow_custom_run"
                                type="checkbox"
                                class="h-4 w-4 rounded border-slate-700 bg-slate-950 text-indigo-500"
                            />
                            Allow students to run custom test inputs ("Run Code")
                        </label>

                        <label v-if="isEditing" class="flex items-center gap-2 text-xs text-slate-300">
                            <input
                                v-model="form.is_published"
                                type="checkbox"
                                class="h-4 w-4 rounded border-slate-700 bg-slate-950 text-indigo-500"
                            />
                            Published (visible to enrolled students)
                        </label>
                    </div>
                </div>

                <div class="border-t border-slate-800 pt-5">
                    <h2 class="text-sm font-semibold text-white">Attached Problems from Problem Bank</h2>
                    <p class="mt-0.5 text-xs text-slate-400">Checked problems are included in this session (labeled A, B, C...).</p>

                    <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <label
                            v-for="p in problems"
                            :key="p.id"
                            class="flex cursor-pointer items-center justify-between rounded-xl border border-slate-800 bg-slate-950/70 px-3.5 py-2.5 text-xs hover:border-indigo-500/40"
                        >
                            <div class="flex items-center gap-2.5">
                                <input
                                    v-model="form.problem_ids"
                                    type="checkbox"
                                    :value="p.id"
                                    class="h-4 w-4 rounded border-slate-700 bg-slate-900 text-indigo-500"
                                />
                                <div>
                                    <p class="font-medium text-white">{{ p.title }}</p>
                                    <p class="text-[11px] text-slate-400">{{ p.difficulty }} · {{ p.total_points }} pts</p>
                                </div>
                            </div>
                            <span
                                class="rounded px-1.5 py-0.5 text-[10px] font-medium"
                                :class="p.validation_status === 'valid' ? 'bg-emerald-500/15 text-emerald-300' : 'bg-slate-800 text-slate-400'"
                            >
                                {{ p.validation_status }}
                            </span>
                        </label>
                    </div>
                </div>

                <div class="flex justify-end gap-3 border-t border-slate-800 pt-4">
                    <Link
                        :href="isEditing && session ? route('staff.sessions.show', session.id) : route('staff.classes.show', classroom.id)"
                        class="rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300 hover:bg-slate-800"
                    >
                        Cancel
                    </Link>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-5 py-2 text-sm font-semibold text-white hover:bg-indigo-500 disabled:opacity-60"
                    >
                        <Save v-if="isEditing" class="h-4 w-4" />
                        <CalendarCheck v-else class="h-4 w-4" />
                        {{ form.processing ? 'Saving...' : (isEditing ? 'Save Changes' : 'Create Session') }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>

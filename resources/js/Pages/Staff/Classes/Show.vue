<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, CalendarPlus, Check, Copy, Edit3, Lock, RefreshCw, Trash2, Upload, UserPlus } from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';

interface MemberItem {
    id: number;
    nim: string | null;
    name: string;
    email: string;
}

interface SessionSummary {
    id: number;
    title: string;
    mode: string;
    mode_label: string;
    starts_at: string;
    ends_at: string;
    is_active_now: boolean;
    is_ended: boolean;
    requires_pin: boolean;
    problems_count: number;
    attendances_count: number;
    submissions_count: number;
}

const props = defineProps<{
    classroom: {
        id: number;
        course_code: string;
        course_name: string;
        semester: string;
        name: string;
        join_code: string;
        lecturer_name: string;
        students: MemberItem[];
        tas: MemberItem[];
        sessions: SessionSummary[];
    };
    availableTas: MemberItem[];
    canManageStaff: boolean;
}>();

const enrollStudentForm = useForm({
    role: 'student',
    identifier: '',
    name: '',
    nim: '',
});

function enrollStudent(): void {
    enrollStudentForm.post(route('staff.classes.members.store', props.classroom.id), {
        preserveScroll: true,
        onSuccess: () => enrollStudentForm.reset('identifier', 'name', 'nim'),
    });
}

const selectedTaEmail = ref('');
function assignTa(): void {
    if (!selectedTaEmail.value) {
        return;
    }
    router.post(
        route('staff.classes.members.store', props.classroom.id),
        { role: 'ta', identifier: selectedTaEmail.value },
        { preserveScroll: true, onSuccess: () => (selectedTaEmail.value = '') }
    );
}

const csvUploading = ref(false);
function uploadCsv(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) {
        return;
    }
    csvUploading.value = true;
    router.post(
        route('staff.classes.students.csv', props.classroom.id),
        { csv_file: file },
        {
            forceFormData: true,
            preserveScroll: true,
            onFinish: () => {
                csvUploading.value = false;
                input.value = '';
            },
        }
    );
}

function removeMember(userId: number, name: string): void {
    if (!confirm(`Remove ${name} from this class?`)) {
        return;
    }
    router.delete(route('staff.classes.members.destroy', [props.classroom.id, userId]), {
        preserveScroll: true,
    });
}

const copiedCode = ref(false);
function copyJoinCode(): void {
    navigator.clipboard?.writeText(props.classroom.join_code);
    copiedCode.value = true;
    window.setTimeout(() => (copiedCode.value = false), 1500);
}

function regenerateJoinCode(): void {
    if (!confirm('Generate a new Join Code? The old code will stop working immediately.')) {
        return;
    }
    router.post(route('staff.classes.join-code.regenerate', props.classroom.id), {}, { preserveScroll: true });
}

function deleteSession(sessionId: number, title: string): void {
    if (!confirm(`Permanently delete "${title}" and all its submissions and attendance records?`)) {
        return;
    }
    router.delete(route('staff.sessions.destroy', sessionId), { preserveScroll: true });
}
</script>

<template>
    <Head :title="`${classroom.course_code} ${classroom.name}`" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-3">
                    <Link
                        :href="route('staff.classes.index')"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-800 bg-slate-900 text-slate-300 hover:text-white"
                    >
                        <ArrowLeft class="h-4 w-4" />
                    </Link>
                    <div>
                        <h1 class="text-2xl font-bold tracking-tight text-white">
                            {{ classroom.course_code }} — {{ classroom.course_name }} ({{ classroom.name }})
                        </h1>
                        <div class="mt-1 flex flex-wrap items-center gap-2 text-xs text-slate-400">
                            <span>{{ classroom.semester }}</span>
                            <span>·</span>
                            <span>Join Code:</span>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-md border border-indigo-500/30 bg-indigo-500/10 px-2 py-0.5 font-mono font-semibold tracking-wider text-indigo-300 transition hover:bg-indigo-500/20"
                                title="Click to copy join code"
                                @click="copyJoinCode"
                            >
                                {{ classroom.join_code }}
                                <Check v-if="copiedCode" class="h-3 w-3 text-emerald-400" />
                                <Copy v-else class="h-3 w-3" />
                            </button>
                            <button
                                v-if="canManageStaff"
                                type="button"
                                class="inline-flex items-center gap-1 rounded-md border border-slate-700 bg-slate-900 px-2 py-0.5 text-[11px] text-slate-300 transition hover:bg-slate-800 hover:text-white"
                                title="Rotate join code"
                                @click="regenerateJoinCode"
                            >
                                <RefreshCw class="h-3 w-3" />
                                Rotate
                            </button>
                        </div>
                    </div>
                </div>

                <Link
                    :href="route('staff.sessions.create', classroom.id)"
                    class="inline-flex items-center gap-2 self-start rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-indigo-500"
                >
                    <CalendarPlus class="h-4 w-4" />
                    New Lab / Exam Session
                </Link>
            </div>

            <!-- Sessions -->
            <section class="rounded-2xl border border-slate-800 bg-slate-900/60 p-6">
                <h2 class="text-base font-semibold text-white">Lab Practicums & Timed Exams</h2>

                <div v-if="classroom.sessions.length === 0" class="mt-4 text-xs text-slate-500">
                    No sessions scheduled yet. Click "New Lab / Exam Session" to create one.
                </div>

                <div v-else class="mt-4 grid grid-cols-1 gap-3 md:grid-cols-2">
                    <div
                        v-for="s in classroom.sessions"
                        :key="s.id"
                        class="flex flex-col justify-between rounded-xl border border-slate-800 bg-slate-950/70 p-4 transition hover:border-indigo-500/40"
                    >
                        <Link :href="route('staff.sessions.show', s.id)" class="block">
                            <div class="flex items-center justify-between gap-2">
                                <span
                                    class="rounded px-2 py-0.5 text-[11px] font-semibold"
                                    :class="s.mode === 'exam' ? 'bg-rose-500/20 text-rose-300' : 'bg-sky-500/20 text-sky-300'"
                                >
                                    {{ s.mode_label }}
                                </span>
                                <div class="flex items-center gap-1.5">
                                    <Lock v-if="s.requires_pin" class="h-3.5 w-3.5 text-amber-400" />
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[11px] font-medium"
                                        :class="s.is_active_now ? 'bg-emerald-500/20 text-emerald-300' : (s.is_ended ? 'bg-slate-800 text-slate-400' : 'bg-indigo-500/20 text-indigo-300')"
                                    >
                                        {{ s.is_active_now ? 'Live' : (s.is_ended ? 'Ended' : 'Upcoming') }}
                                    </span>
                                </div>
                            </div>

                            <h3 class="mt-2 font-semibold text-white">{{ s.title }}</h3>
                            <p class="mt-1 font-mono text-[11px] text-slate-400">
                                {{ s.starts_at }} → {{ s.ends_at }}
                            </p>
                            <p class="mt-2 text-xs text-slate-400">
                                {{ s.problems_count }} problems · {{ s.attendances_count }} checked in · {{ s.submissions_count }} submissions
                            </p>
                        </Link>

                        <div
                            v-if="canManageStaff"
                            class="mt-3 flex items-center justify-end gap-2 border-t border-slate-800/80 pt-3 text-xs"
                        >
                            <Link
                                :href="route('staff.sessions.edit', s.id)"
                                class="inline-flex items-center gap-1 rounded-md border border-slate-700 bg-slate-900 px-2.5 py-1 text-slate-200 transition hover:bg-slate-800"
                            >
                                <Edit3 class="h-3 w-3" />
                                Edit
                            </Link>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 rounded-md border border-rose-500/30 bg-rose-500/10 px-2.5 py-1 text-rose-300 transition hover:bg-rose-500/20"
                                @click="deleteSession(s.id, s.title)"
                            >
                                <Trash2 class="h-3 w-3" />
                                Delete
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Roster & TAs -->
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
                <section class="rounded-2xl border border-slate-800 bg-slate-900/60 p-6 lg:col-span-8">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 class="text-base font-semibold text-white">Enrolled Students ({{ classroom.students.length }})</h2>
                            <p class="text-xs text-slate-400">CSV format: <code class="text-slate-300">nim,name,email[,password]</code></p>
                        </div>

                        <label class="inline-flex cursor-pointer items-center gap-1.5 self-start rounded-lg bg-slate-800 px-3 py-2 text-xs font-medium text-white transition hover:bg-indigo-600">
                            <Upload class="h-3.5 w-3.5" />
                            {{ csvUploading ? 'Importing...' : 'Import Students CSV' }}
                            <input type="file" accept=".csv,.txt" class="hidden" :disabled="csvUploading" @change="uploadCsv" />
                        </label>
                    </div>

                    <form class="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-12" @submit.prevent="enrollStudent">
                        <input
                            v-model="enrollStudentForm.identifier"
                            type="text"
                            required
                            placeholder="Existing NIM or Email"
                            class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-white focus:border-indigo-500 focus:outline-none sm:col-span-4"
                        />
                        <input
                            v-model="enrollStudentForm.name"
                            type="text"
                            placeholder="Full Name (if new)"
                            class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-white focus:border-indigo-500 focus:outline-none sm:col-span-3"
                        />
                        <input
                            v-model="enrollStudentForm.nim"
                            type="text"
                            placeholder="NIM (if new)"
                            class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 font-mono text-xs text-white focus:border-indigo-500 focus:outline-none sm:col-span-2"
                        />
                        <button
                            type="submit"
                            class="inline-flex items-center justify-center gap-1 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500 sm:col-span-3"
                        >
                            <UserPlus class="h-3.5 w-3.5" />
                            Enroll
                        </button>
                    </form>

                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-800 text-xs">
                            <thead class="text-left text-slate-500">
                                <tr>
                                    <th class="py-2 pr-4">NIM</th>
                                    <th class="py-2 pr-4">Name</th>
                                    <th class="py-2 pr-4">Email</th>
                                    <th class="py-2 text-right">Remove</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/60 text-slate-300">
                                <tr v-for="student in classroom.students" :key="student.id">
                                    <td class="py-2.5 pr-4 font-mono text-indigo-300">{{ student.nim || '—' }}</td>
                                    <td class="py-2.5 pr-4 font-medium text-white">{{ student.name }}</td>
                                    <td class="py-2.5 pr-4 text-slate-400">{{ student.email }}</td>
                                    <td class="py-2.5 text-right">
                                        <button
                                            type="button"
                                            class="text-rose-400 hover:text-rose-300"
                                            @click="removeMember(student.id, student.name)"
                                        >
                                            <Trash2 class="inline h-3.5 w-3.5" />
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="rounded-2xl border border-slate-800 bg-slate-900/60 p-6 lg:col-span-4">
                    <h2 class="text-base font-semibold text-white">Teaching Assistants ({{ classroom.tas.length }})</h2>

                    <div v-if="canManageStaff" class="mt-4 flex gap-2">
                        <select
                            v-model="selectedTaEmail"
                            class="flex-1 rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-white focus:border-indigo-500 focus:outline-none"
                        >
                            <option value="">Select TA...</option>
                            <option v-for="ta in availableTas" :key="ta.id" :value="ta.email">
                                {{ ta.name }} ({{ ta.nim || ta.email }})
                            </option>
                        </select>
                        <button
                            type="button"
                            class="rounded-lg bg-slate-800 px-3 py-1.5 text-xs font-medium text-white hover:bg-indigo-600"
                            @click="assignTa"
                        >
                            Assign
                        </button>
                    </div>

                    <ul class="mt-4 space-y-2">
                        <li
                            v-for="ta in classroom.tas"
                            :key="ta.id"
                            class="flex items-center justify-between rounded-lg border border-slate-800 bg-slate-950/70 px-3 py-2 text-xs"
                        >
                            <div>
                                <p class="font-medium text-white">{{ ta.name }}</p>
                                <p class="text-slate-400">{{ ta.email }}</p>
                            </div>
                            <button
                                v-if="canManageStaff"
                                type="button"
                                class="text-rose-400 hover:text-rose-300"
                                @click="removeMember(ta.id, ta.name)"
                            >
                                <Trash2 class="h-3.5 w-3.5" />
                            </button>
                        </li>
                    </ul>
                </section>
            </div>
        </div>
    </AppLayout>
</template>

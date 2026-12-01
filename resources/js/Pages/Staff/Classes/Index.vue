<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { CalendarClock, GraduationCap, Plus, Users } from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';

interface ClassroomCard {
    id: number;
    course_code: string;
    course_name: string;
    semester: string;
    name: string;
    join_code: string;
    lecturer_name: string;
    students_count: number;
    tas_count: number;
    sessions_count: number;
    is_active: boolean;
}

defineProps<{
    classrooms: ClassroomCard[];
    canCreateClass: boolean;
}>();

const showCreate = ref(false);
const form = useForm({
    course_code: '',
    course_name: '',
    semester: '2026/2027-Ganjil',
    name: '',
});

function createClass(): void {
    form.post(route('staff.classes.store'), {
        onSuccess: () => {
            form.reset('course_code', 'course_name', 'name');
            showCreate.value = false;
        },
    });
}
</script>

<template>
    <Head title="Classes" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-white">Classes & Courses</h1>
                    <p class="mt-1 text-sm text-slate-400">
                        Manage enrolled student rosters, Teaching Assistants, lab practicums, and timed exams.
                    </p>
                </div>

                <button
                    v-if="canCreateClass"
                    type="button"
                    class="inline-flex items-center gap-2 self-start rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-indigo-500"
                    @click="showCreate = !showCreate"
                >
                    <Plus class="h-4 w-4" />
                    New Class
                </button>
            </div>

            <form
                v-if="showCreate && canCreateClass"
                class="rounded-2xl border border-indigo-500/30 bg-slate-900/80 p-6"
                @submit.prevent="createClass"
            >
                <h2 class="text-sm font-semibold text-white">Create Course Class</h2>
                <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <label class="block text-xs text-slate-400">Course Code *</label>
                        <input
                            v-model="form.course_code"
                            type="text"
                            required
                            placeholder="IF101"
                            class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 font-mono text-sm text-white focus:border-indigo-500 focus:outline-none"
                        />
                    </div>
                    <div>
                        <label class="block text-xs text-slate-400">Course Name *</label>
                        <input
                            v-model="form.course_name"
                            type="text"
                            required
                            placeholder="Algorithms & Programming"
                            class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-indigo-500 focus:outline-none"
                        />
                    </div>
                    <div>
                        <label class="block text-xs text-slate-400">Semester *</label>
                        <input
                            v-model="form.semester"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-indigo-500 focus:outline-none"
                        />
                    </div>
                    <div>
                        <label class="block text-xs text-slate-400">Class Name *</label>
                        <input
                            v-model="form.name"
                            type="text"
                            required
                            placeholder="IF-A"
                            class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-indigo-500 focus:outline-none"
                        />
                    </div>
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-lg px-3 py-2 text-xs text-slate-400 hover:text-white"
                        @click="showCreate = false"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-500"
                    >
                        Create Class
                    </button>
                </div>
            </form>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                <Link
                    v-for="cls in classrooms"
                    :key="cls.id"
                    :href="route('staff.classes.show', cls.id)"
                    class="group rounded-2xl border border-slate-800 bg-slate-900/60 p-6 transition hover:border-indigo-500/40 hover:bg-slate-900"
                >
                    <div class="flex items-center justify-between">
                        <span class="rounded bg-indigo-500/15 px-2.5 py-0.5 font-mono text-xs font-semibold text-indigo-300">
                            {{ cls.course_code }} · {{ cls.name }}
                        </span>
                        <span class="text-xs text-slate-500">{{ cls.semester }}</span>
                    </div>

                    <h2 class="mt-3 text-base font-semibold text-white group-hover:text-indigo-300">
                        {{ cls.course_name }}
                    </h2>
                    <p class="mt-1 text-xs text-slate-400">Lecturer: {{ cls.lecturer_name }}</p>

                    <div class="mt-5 flex items-center gap-4 border-t border-slate-800 pt-4 text-xs text-slate-400">
                        <span class="inline-flex items-center gap-1">
                            <GraduationCap class="h-3.5 w-3.5 text-emerald-400" />
                            {{ cls.students_count }} students
                        </span>
                        <span class="inline-flex items-center gap-1">
                            <Users class="h-3.5 w-3.5 text-amber-400" />
                            {{ cls.tas_count }} TAs
                        </span>
                        <span class="inline-flex items-center gap-1">
                            <CalendarClock class="h-3.5 w-3.5 text-sky-400" />
                            {{ cls.sessions_count }} sessions
                        </span>
                    </div>
                </Link>
            </div>
        </div>
    </AppLayout>
</template>

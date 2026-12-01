<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { KeyRound, Lock } from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps<{
    session: {
        id: number;
        title: string;
        mode_label: string;
        course_label: string;
        ends_at: string;
    };
}>();

const form = useForm({
    pin: '',
});

function submit(): void {
    form.post(route('student.sessions.checkin.store', props.session.id));
}
</script>

<template>
    <Head :title="`Check In — ${session.title}`" />

    <AppLayout>
        <div class="mx-auto max-w-md py-12">
            <div class="rounded-2xl border border-slate-800 bg-slate-900/70 p-8 shadow-2xl">
                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-amber-500/15 text-amber-300 ring-1 ring-amber-500/30">
                    <Lock class="h-6 w-6" />
                </div>

                <h1 class="mt-4 text-center text-xl font-bold text-white">{{ session.title }}</h1>
                <p class="mt-1 text-center text-xs text-slate-400">
                    {{ session.course_label }} · {{ session.mode_label }}
                </p>

                <form class="mt-6 space-y-4" @submit.prevent="submit">
                    <div>
                        <label for="pin" class="block text-xs font-medium text-slate-300">
                            Enter Lab / Exam Join PIN
                        </label>
                        <input
                            id="pin"
                            v-model="form.pin"
                            type="text"
                            required
                            autofocus
                            placeholder="e.g. 202601"
                            class="mt-1.5 block w-full rounded-lg border border-slate-700 bg-slate-950 px-4 py-3 text-center font-mono text-lg tracking-widest text-white focus:border-indigo-500 focus:outline-none"
                        />
                        <p v-if="form.errors.pin" class="mt-1.5 text-xs text-rose-400">{{ form.errors.pin }}</p>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="flex w-full items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-indigo-500"
                    >
                        <KeyRound class="h-4 w-4" />
                        {{ form.processing ? 'Verifying...' : 'Check In & Enter Session' }}
                    </button>
                </form>

                <p class="mt-4 text-center text-[11px] text-slate-500">
                    Checking in records your lab attendance and timestamp. Ends {{ session.ends_at }}.
                </p>
            </div>
        </div>
    </AppLayout>
</template>

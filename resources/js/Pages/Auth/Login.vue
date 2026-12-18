<script setup lang="ts">
import { computed } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { Lock, ShieldCheck, Terminal } from 'lucide-vue-next';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import type { SharedPageProps } from '@/types';

withDefaults(
    defineProps<{
        ssoEnabled?: boolean;
        allowLocalLogin?: boolean;
    }>(),
    {
        ssoEnabled: false,
        allowLocalLogin: true,
    }
);

const page = usePage<SharedPageProps>();
const flashError = computed(() => page.props.flash?.error);
const flashSuccess = computed(() => page.props.flash?.success);

const form = useForm({
    identifier: '',
    password: '',
    remember: false,
});

function submit(): void {
    form.post(route('login.store'), {
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <Head title="Sign In" />

    <div class="relative flex min-h-screen flex-col justify-center bg-slate-950 px-4 py-12 sm:px-6 lg:px-8">
        <div class="absolute top-4 right-4 sm:top-6 sm:right-6">
            <ThemeToggle show-label />
        </div>

        <div class="sm:mx-auto sm:w-full sm:max-w-md">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-indigo-600/20 text-indigo-400 ring-1 ring-indigo-500/40">
                <Terminal class="h-6 w-6" />
            </div>
            <h1 class="mt-4 text-center text-2xl font-bold tracking-tight text-white">
                AMOJ Online Judge
            </h1>
            <p class="mt-1.5 text-center text-sm text-slate-400">
                Informatics Engineering Lab Practicum & Exam Platform
            </p>
        </div>

        <div class="mt-8 sm:mx-auto sm:w-full sm:max-w-md">
            <div class="rounded-2xl border border-slate-800 bg-slate-900/70 p-6 shadow-2xl shadow-black/40 sm:p-8">
                <div
                    v-if="flashError"
                    class="mb-5 rounded-lg border border-rose-500/30 bg-rose-500/10 px-3.5 py-2.5 text-xs text-rose-200"
                >
                    {{ flashError }}
                </div>

                <div
                    v-if="flashSuccess"
                    class="mb-5 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3.5 py-2.5 text-xs text-emerald-200"
                >
                    {{ flashSuccess }}
                </div>

                <div v-if="ssoEnabled" class="space-y-4">
                    <a
                        :href="route('sso.redirect')"
                        class="flex w-full items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-indigo-500"
                    >
                        <ShieldCheck class="h-4 w-4" />
                        Sign in with Poltera SSO
                    </a>

                    <div v-if="allowLocalLogin" class="relative py-2">
                        <div class="absolute inset-0 flex items-center">
                            <div class="w-full border-t border-slate-800" />
                        </div>
                        <div class="relative flex justify-center text-xs">
                            <span class="bg-slate-900 px-3 text-slate-500">or use local account</span>
                        </div>
                    </div>
                </div>

                <form v-if="allowLocalLogin" class="space-y-5" @submit.prevent="submit">
                    <div>
                        <label for="identifier" class="block text-sm font-medium text-slate-200">
                            Email or Student ID (NIM / NRP)
                        </label>
                        <input
                            id="identifier"
                            v-model="form.identifier"
                            type="text"
                            autocomplete="username"
                            required
                            placeholder="e.g. 25010101 or lecturer@amoj.local"
                            class="mt-1.5 block w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-base text-white placeholder-slate-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 focus:outline-none sm:text-sm"
                        />
                        <p v-if="form.errors.identifier" class="mt-1.5 text-xs text-rose-400">
                            {{ form.errors.identifier }}
                        </p>
                    </div>

                    <div>
                        <label for="password" class="block text-sm font-medium text-slate-200">
                            Password
                        </label>
                        <input
                            id="password"
                            v-model="form.password"
                            type="password"
                            autocomplete="current-password"
                            required
                            class="mt-1.5 block w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-base text-white placeholder-slate-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 focus:outline-none sm:text-sm"
                        />
                        <p v-if="form.errors.password" class="mt-1.5 text-xs text-rose-400">
                            {{ form.errors.password }}
                        </p>
                    </div>

                    <div class="flex items-center justify-between">
                        <label class="flex items-center gap-2 text-sm text-slate-300">
                            <input
                                v-model="form.remember"
                                type="checkbox"
                                class="h-4 w-4 rounded border-slate-700 bg-slate-950 text-indigo-500 focus:ring-indigo-500/40"
                            />
                            Remember this device
                        </label>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="flex w-full items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold text-white transition disabled:cursor-not-allowed disabled:opacity-60"
                        :class="ssoEnabled ? 'border border-slate-700 bg-slate-800 hover:bg-slate-700' : 'bg-indigo-600 hover:bg-indigo-500'"
                    >
                        <Lock class="h-4 w-4" />
                        {{ form.processing ? 'Signing in...' : 'Sign in' }}
                    </button>
                </form>
            </div>

            <p class="mt-6 text-center text-xs text-slate-500">
                Accounts are managed via Poltera SSO or your course lecturer.
            </p>
        </div>
    </div>
</template>

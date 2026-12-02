<script setup lang="ts">
import { reactive } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { CheckCircle2, Code2, Save } from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { LanguageItem } from '@/types';

const props = defineProps<{
    languages: LanguageItem[];
}>();

const drafts = reactive<Record<number, { is_active: boolean; compiler_flags: string }>>(
    Object.fromEntries(
        props.languages.map((lang) => [
            lang.id,
            {
                is_active: Boolean(lang.is_active),
                compiler_flags: lang.compiler_flags ?? '',
            },
        ])
    )
);

const saving = reactive<Record<number, boolean>>({});

function saveLanguage(langId: number): void {
    saving[langId] = true;
    router.patch(
        route('admin.languages.update', langId),
        {
            is_active: drafts[langId].is_active,
            compiler_flags: drafts[langId].compiler_flags || null,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                saving[langId] = false;
            },
        }
    );
}
</script>

<template>
    <Head title="Language Registry" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-white">Language Registry</h1>
                <p class="mt-1 text-sm text-slate-400">
                    Control which Judge0 CE languages and compiler flags are available for lab practicums and exams.
                </p>
            </div>

            <div class="overflow-x-auto rounded-2xl border border-slate-800 bg-slate-900/60">
                <table class="min-w-full divide-y divide-slate-800">
                    <thead class="bg-slate-900/90 text-left text-xs font-semibold uppercase tracking-wider text-slate-400">
                        <tr>
                            <th class="px-5 py-3.5">Language</th>
                            <th class="px-5 py-3.5">Judge0 ID</th>
                            <th class="px-5 py-3.5">Compiler Flags</th>
                            <th class="px-5 py-3.5">Enabled</th>
                            <th class="px-5 py-3.5 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80 text-sm">
                        <tr v-for="lang in languages" :key="lang.id" class="hover:bg-slate-900/80">
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-2.5">
                                    <Code2 class="h-4 w-4 text-indigo-400" />
                                    <div>
                                        <p class="font-medium text-white">{{ lang.name }}</p>
                                        <p class="font-mono text-xs text-slate-500">.{{ lang.file_extension }} · {{ lang.slug }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-4 font-mono text-xs text-slate-300">
                                #{{ lang.judge0_id }}
                            </td>
                            <td class="px-5 py-4">
                                <input
                                    v-model="drafts[lang.id].compiler_flags"
                                    type="text"
                                    placeholder="None"
                                    class="w-full max-w-xs rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 font-mono text-xs text-slate-200 focus:border-indigo-500 focus:outline-none"
                                />
                            </td>
                            <td class="px-5 py-4">
                                <label class="inline-flex cursor-pointer items-center gap-2">
                                    <input
                                        v-model="drafts[lang.id].is_active"
                                        type="checkbox"
                                        class="h-4 w-4 rounded border-slate-700 bg-slate-950 text-indigo-500 focus:ring-indigo-500/40"
                                    />
                                    <span
                                        class="text-xs font-medium"
                                        :class="drafts[lang.id].is_active ? 'text-emerald-400' : 'text-slate-500'"
                                    >
                                        {{ drafts[lang.id].is_active ? 'Active' : 'Disabled' }}
                                    </span>
                                </label>
                            </td>
                            <td class="px-5 py-4 text-right">
                                <button
                                    type="button"
                                    :disabled="saving[lang.id]"
                                    class="inline-flex items-center gap-1.5 rounded-lg bg-slate-800 px-3 py-1.5 text-xs font-medium text-white transition hover:bg-indigo-600 disabled:opacity-50"
                                    @click="saveLanguage(lang.id)"
                                >
                                    <Save v-if="!saving[lang.id]" class="h-3.5 w-3.5" />
                                    <CheckCircle2 v-else class="h-3.5 w-3.5 animate-pulse" />
                                    Save
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>

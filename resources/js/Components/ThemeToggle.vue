<script setup lang="ts">
import { Moon, Sun } from 'lucide-vue-next';
import { useTheme } from '@/composables/useTheme';

withDefaults(
    defineProps<{
        compact?: boolean;
        showLabel?: boolean;
    }>(),
    {
        compact: false,
        showLabel: false,
    }
);

const { isDark, toggleTheme } = useTheme();
</script>

<template>
    <button
        type="button"
        data-testid="theme-toggle"
        :aria-label="isDark ? 'Switch to light mode' : 'Switch to dark mode'"
        :title="isDark ? 'Switch to light mode' : 'Switch to dark mode'"
        class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-slate-700 bg-slate-900 text-slate-300 transition hover:border-slate-600 hover:bg-slate-800 hover:text-white"
        :class="compact ? 'p-1.5 text-xs' : 'px-2.5 py-1.5 text-xs font-medium'"
        @click="toggleTheme"
    >
        <Sun v-if="isDark" class="h-3.5 w-3.5 text-amber-400" />
        <Moon v-else class="h-3.5 w-3.5 text-indigo-400" />
        <span v-if="showLabel">{{ isDark ? 'Light' : 'Dark' }}</span>
    </button>
</template>

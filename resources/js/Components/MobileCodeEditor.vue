<script setup lang="ts">
import { nextTick, ref } from 'vue';
import { useTheme } from '@/composables/useTheme';

const props = defineProps<{
    modelValue: string;
}>();

const { isDark } = useTheme();

const emit = defineEmits<{
    (e: 'update:modelValue', value: string): void;
}>();

const textareaRef = ref<HTMLTextAreaElement | null>(null);

const quickSymbols = [
    { label: 'Tab', insert: '    ', cursorOffset: 0 },
    { label: '{ }', insert: '{}', cursorOffset: -1 },
    { label: '( )', insert: '()', cursorOffset: -1 },
    { label: '[ ]', insert: '[]', cursorOffset: -1 },
    { label: ';', insert: ';', cursorOffset: 0 },
    { label: '<<', insert: ' << ', cursorOffset: 0 },
    { label: '>>', insert: ' >> ', cursorOffset: 0 },
    { label: '<', insert: '<', cursorOffset: 0 },
    { label: '>', insert: '>', cursorOffset: 0 },
    { label: '" "', insert: '""', cursorOffset: -1 },
    { label: "' '", insert: "''", cursorOffset: -1 },
    { label: '=', insert: ' = ', cursorOffset: 0 },
    { label: '&&', insert: ' && ', cursorOffset: 0 },
    { label: '||', insert: ' || ', cursorOffset: 0 },
    { label: '\\n', insert: '\\n', cursorOffset: 0 },
];

function onInput(event: Event): void {
    emit('update:modelValue', (event.target as HTMLTextAreaElement).value);
}

function insertText(snippet: string, cursorOffset = 0): void {
    const el = textareaRef.value;
    if (!el) {
        emit('update:modelValue', props.modelValue + snippet);
        return;
    }

    const start = el.selectionStart ?? props.modelValue.length;
    const end = el.selectionEnd ?? props.modelValue.length;
    const nextValue = props.modelValue.slice(0, start) + snippet + props.modelValue.slice(end);
    const nextCursor = Math.max(0, start + snippet.length + cursorOffset);

    emit('update:modelValue', nextValue);

    nextTick(() => {
        el.focus();
        el.setSelectionRange(nextCursor, nextCursor);
    });
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Tab') {
        event.preventDefault();
        insertText('    ');
        return;
    }

    if (event.key === 'Enter') {
        const el = textareaRef.value;
        if (!el) return;
        const start = el.selectionStart ?? 0;
        const lineStart = props.modelValue.lastIndexOf('\n', start - 1) + 1;
        const currentLine = props.modelValue.slice(lineStart, start);
        const indentMatch = currentLine.match(/^\s+/);
        let indent = indentMatch ? indentMatch[0] : '';
        if (currentLine.trimEnd().endsWith('{')) {
            indent += '    ';
        }
        if (indent.length > 0) {
            event.preventDefault();
            insertText('\n' + indent);
        }
    }
}
</script>

<template>
    <div class="flex h-full min-h-0 flex-col" :class="isDark ? 'bg-[#1e1e1e]' : 'bg-white'">
        <!-- Touch-Friendly C/C++ Symbol Toolbar -->
        <div class="flex shrink-0 items-center gap-1.5 overflow-x-auto border-b border-slate-800 bg-slate-900 px-2.5 py-2">
            <button
                v-for="sym in quickSymbols"
                :key="sym.label"
                type="button"
                class="shrink-0 rounded-md border border-slate-700 bg-slate-800 px-2.5 py-1.5 font-mono text-xs font-semibold text-slate-100 active:bg-indigo-600"
                @mousedown.prevent
                @click="insertText(sym.insert, sym.cursorOffset)"
            >
                {{ sym.label }}
            </button>
        </div>

        <!-- Native Mobile-Safe Monospace Editor (no virtual-keyboard glitches, 16px prevents iOS zoom) -->
        <textarea
            ref="textareaRef"
            :value="modelValue"
            spellcheck="false"
            autocomplete="off"
            autocapitalize="off"
            autocorrect="off"
            class="min-h-0 w-full flex-1 resize-none p-3.5 font-mono text-[15px] leading-6 focus:outline-none"
            :class="isDark ? 'bg-[#1e1e1e] text-slate-100' : 'bg-white text-slate-900'"
            @input="onInput"
            @keydown="onKeydown"
        />
    </div>
</template>

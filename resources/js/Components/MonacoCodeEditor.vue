<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import * as monaco from 'monaco-editor';
import { useTheme } from '@/composables/useTheme';
import type { EditorEdit } from '@/types';

const props = withDefaults(
    defineProps<{
        modelValue: string;
        language?: string;
        readOnly?: boolean;
        fontSize?: number;
    }>(),
    {
        language: 'cpp',
        readOnly: false,
        fontSize: 14,
    }
);

const emit = defineEmits<{
    (e: 'update:modelValue', value: string): void;
    (e: 'edit', edit: EditorEdit): void;
}>();

const containerRef = ref<HTMLElement | null>(null);
const { isDark } = useTheme();
let editor: monaco.editor.IStandaloneCodeEditor | null = null;
let ignoreExternalUpdate = false;

function normalizeLanguage(lang: string): string {
    if (lang === 'c' || lang === 'cpp') {
        return 'cpp';
    }
    return lang || 'cpp';
}

onMounted(() => {
    if (!containerRef.value) {
        return;
    }

    editor = monaco.editor.create(containerRef.value, {
        value: props.modelValue,
        language: normalizeLanguage(props.language),
        theme: isDark.value ? 'vs-dark' : 'vs',
        readOnly: props.readOnly,
        fontSize: props.fontSize,
        fontFamily: "'JetBrains Mono', 'Fira Code', Consolas, monospace",
        minimap: { enabled: false },
        automaticLayout: true,
        scrollBeyondLastLine: false,
        tabSize: 4,
        insertSpaces: true,
        padding: { top: 12, bottom: 12 },
        lineNumbersMinChars: 3,
        smoothScrolling: true,
    });

    let previousValue = editor.getValue();
    editor.onDidChangeModelContent((event) => {
        if (!editor) {
            return;
        }
        // isFlush means setValue() replaced the whole document, i.e. the page did it
        if (!event.isFlush) {
            for (const change of event.changes) {
                emit('edit', {
                    inserted: change.text,
                    removedLength: change.rangeLength,
                    before: previousValue,
                    isHistory: event.isUndoing || event.isRedoing,
                });
            }
        }
        previousValue = editor.getValue();
        ignoreExternalUpdate = true;
        emit('update:modelValue', editor.getValue());
        ignoreExternalUpdate = false;
    });
});

watch(
    () => props.modelValue,
    (next) => {
        if (ignoreExternalUpdate || !editor) {
            return;
        }
        if (editor.getValue() !== next) {
            editor.setValue(next);
        }
    }
);

watch(
    () => props.language,
    (next) => {
        if (!editor) {
            return;
        }
        const model = editor.getModel();
        if (model) {
            monaco.editor.setModelLanguage(model, normalizeLanguage(next));
        }
    }
);

watch(
    () => props.fontSize,
    (next) => {
        editor?.updateOptions({ fontSize: next });
    }
);

watch(isDark, (dark) => {
    monaco.editor.setTheme(dark ? 'vs-dark' : 'vs');
});

onBeforeUnmount(() => {
    editor?.dispose();
    editor = null;
});
</script>

<template>
    <div ref="containerRef" class="h-full w-full" />
</template>

<script setup lang="ts">
import { computed } from 'vue';
import MarkdownIt from 'markdown-it';
import katex from 'katex';
import DOMPurify from 'dompurify';

const props = defineProps<{
    content: string | null | undefined;
}>();

const md = new MarkdownIt({
    html: false,
    linkify: true,
    breaks: false,
});

function renderMathSafely(tex: string, displayMode: boolean): string {
    try {
        return katex.renderToString(tex.trim(), {
            displayMode,
            throwOnError: false,
            strict: 'ignore',
        });
    } catch {
        return tex;
    }
}

const renderedHtml = computed(() => {
    const raw = (props.content ?? '').trim();
    if (!raw) {
        return '';
    }

    const placeholders: string[] = [];

    const stash = (rendered: string): string => {
        const idx = placeholders.length;
        placeholders.push(rendered);
        return `@@AMOJ_MATH_${idx}@@`;
    };

    // Protect fenced code blocks so $ inside C/C++ or shell examples is untouched
    const codeBlocks: string[] = [];
    let working = raw.replace(/```[\s\S]*?```|`[^`\n]+`/g, (match) => {
        const idx = codeBlocks.length;
        codeBlocks.push(match);
        return `@@AMOJ_CODE_${idx}@@`;
    });

    // Display math $$...$$
    working = working.replace(/\$\$([\s\S]+?)\$\$/g, (_, tex: string) =>
        stash(renderMathSafely(tex, true))
    );

    // Inline math $...$ (non-greedy, single line, not escaped)
    working = working.replace(/(?<!\\)\$([^$\n]+?)(?<!\\)\$/g, (_, tex: string) =>
        stash(renderMathSafely(tex, false))
    );

    // Restore code blocks before Markdown parsing
    working = working.replace(/@@AMOJ_CODE_(\d+)@@/g, (_, idx: string) => codeBlocks[Number(idx)] ?? '');

    let html = md.render(working);

    // Re-inject KaTeX HTML placeholders
    html = html.replace(/@@AMOJ_MATH_(\d+)@@/g, (_, idx: string) => placeholders[Number(idx)] ?? '');

    return DOMPurify.sanitize(html, {
        ADD_TAGS: ['math', 'semantics', 'mrow', 'mi', 'mn', 'mo', 'msup', 'msub', 'mfrac', 'msqrt', 'annotation'],
        ADD_ATTR: ['aria-hidden', 'style', 'class', 'xmlns', 'encoding'],
    });
});
</script>

<template>
    <div class="prose-amoj" v-html="renderedHtml" />
</template>

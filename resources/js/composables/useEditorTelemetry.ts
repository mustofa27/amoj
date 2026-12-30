import { onBeforeUnmount, onMounted } from 'vue';
import type { EditorEdit } from '@/types';

/**
 * Records how code gets into the student editor, for staff review of possible AI use.
 * Only this editor and time away from the page are observed: no other sites, apps or clipboard reads.
 */

interface ExternalInsert {
    at: number;
    chars: number;
    text: string;
    seconds_after_return: number | null;
}

interface TelemetryState {
    v: 1;
    loaded_chars: number;
    typed_chars: number;
    internal_chars: number;
    external_chars: number;
    external_count: number;
    active_ms: number;
    away_count: number;
    away_ms: number;
    external_inserts: ExternalInsert[];
}

const BULK_CHARS = 40;
const MAX_INSERTS = 20;
const MAX_INSERT_CHARS = 6000;
const MIN_AWAY_MS = 3000;
const MAX_TYPING_GAP_MS = 2000;

function squash(text: string): string {
    return text.replace(/\s+/g, '');
}

function emptyState(): TelemetryState {
    return {
        v: 1,
        loaded_chars: 0,
        typed_chars: 0,
        internal_chars: 0,
        external_chars: 0,
        external_count: 0,
        active_ms: 0,
        away_count: 0,
        away_ms: 0,
        external_inserts: [],
    };
}

export function useEditorTelemetry(storageKey: () => string, enabled: boolean) {
    let state = emptyState();
    let restored = false;
    let lastEditAt = 0;
    let awaySince: number | null = null;
    let returnedAt: number | null = null;
    let saveTimer: number | null = null;
    // Earlier versions of the student's own code, so cut-and-paste and undo are not taken for outside text.
    let ownVersions: string[] = [];

    function save(): void {
        if (saveTimer) {
            window.clearTimeout(saveTimer);
            saveTimer = null;
        }
        if (!enabled) {
            return;
        }
        try {
            window.localStorage.setItem(storageKey(), JSON.stringify(state));
        } catch {
            // Ignore storage quota or private browsing errors
        }
    }

    function scheduleSave(): void {
        saveTimer ??= window.setTimeout(save, 350);
    }

    function rememberOwn(code: string): void {
        const squashed = squash(code);
        if (squashed && ownVersions[ownVersions.length - 1] !== squashed) {
            ownVersions = [...ownVersions.slice(-9), squashed];
        }
    }

    /** Call once the editor's starting code is known. */
    function start(code: string, fromDraft: boolean): void {
        if (!enabled) {
            return;
        }
        try {
            const saved = JSON.parse(window.localStorage.getItem(storageKey()) ?? 'null');
            if (saved?.v === 1 && Array.isArray(saved.external_inserts)) {
                state = { ...emptyState(), ...saved };
                restored = true;
            }
        } catch {
            // Unreadable activity: start again
        }
        if (!restored || !fromDraft) {
            noteLoaded(code);
        }
    }

    /** Code the IDE itself put in the editor (starter template, reset, language switch). */
    function noteLoaded(code: string, replaced = ''): void {
        rememberOwn(replaced);
        state.loaded_chars += code.length;
        scheduleSave();
    }

    function recordEdit(edit: EditorEdit): void {
        if (!enabled) {
            return;
        }
        const now = Date.now();
        const inserted = squash(edit.inserted);

        if (inserted.length < BULK_CHARS) {
            state.typed_chars += inserted.length;
            state.active_ms += Math.min(now - lastEditAt, MAX_TYPING_GAP_MS);
        } else if (
            edit.isHistory ||
            squash(edit.before).includes(inserted) ||
            ownVersions.some((version) => version.includes(inserted))
        ) {
            state.internal_chars += inserted.length;
        } else {
            state.external_chars += inserted.length;
            state.external_count++;
            state.external_inserts.push({
                at: now,
                chars: inserted.length,
                text: edit.inserted.slice(0, MAX_INSERT_CHARS),
                seconds_after_return: returnedAt === null ? null : Math.round((now - returnedAt) / 1000),
            });
            if (state.external_inserts.length > MAX_INSERTS) {
                const smallest = state.external_inserts.reduce((min, item) => (item.chars < min.chars ? item : min));
                state.external_inserts = state.external_inserts.filter((item) => item !== smallest);
            }
        }

        if (edit.removedLength >= BULK_CHARS / 2) {
            rememberOwn(edit.before);
        }
        lastEditAt = now;
        scheduleSave();
    }

    function updatePresence(): void {
        const away = document.visibilityState === 'hidden' || !document.hasFocus();
        if (away) {
            awaySince ??= Date.now();
            return;
        }
        if (awaySince !== null) {
            const duration = Date.now() - awaySince;
            awaySince = null;
            if (duration >= MIN_AWAY_MS) {
                state.away_count++;
                state.away_ms += duration;
                returnedAt = Date.now();
                scheduleSave();
            }
        }
    }

    function payload(): Record<string, unknown> | undefined {
        if (!enabled) {
            return undefined;
        }
        const now = Date.now();
        return {
            ...state,
            external_inserts: state.external_inserts.map(({ at, ...insert }) => ({
                ...insert,
                seconds_before_submit: Math.max(0, Math.round((now - at) / 1000)),
            })),
        };
    }

    if (enabled) {
        onMounted(() => {
            window.addEventListener('blur', updatePresence);
            window.addEventListener('focus', updatePresence);
            window.addEventListener('beforeunload', save);
            document.addEventListener('visibilitychange', updatePresence);
        });
        onBeforeUnmount(() => {
            save();
            window.removeEventListener('blur', updatePresence);
            window.removeEventListener('focus', updatePresence);
            window.removeEventListener('beforeunload', save);
            document.removeEventListener('visibilitychange', updatePresence);
        });
    }

    return { start, noteLoaded, recordEdit, payload };
}

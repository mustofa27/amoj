import { computed, ref } from 'vue';

export type ThemeMode = 'dark' | 'light';

const STORAGE_KEY = 'amoj:theme';

function readInitialTheme(): ThemeMode {
    if (typeof document !== 'undefined') {
        const attr = document.documentElement.dataset.theme;
        if (attr === 'light' || attr === 'dark') {
            return attr;
        }
    }

    if (typeof window !== 'undefined') {
        try {
            const saved = window.localStorage.getItem(STORAGE_KEY);
            if (saved === 'light' || saved === 'dark') {
                return saved;
            }
        } catch {
            // Ignore storage errors
        }
    }

    return 'dark';
}

const theme = ref<ThemeMode>(readInitialTheme());

function applyTheme(next: ThemeMode): void {
    theme.value = next;

    if (typeof document !== 'undefined') {
        const root = document.documentElement;
        root.dataset.theme = next;
        root.classList.toggle('dark', next === 'dark');
        root.classList.toggle('light', next === 'light');
        root.style.colorScheme = next;
    }

    if (typeof window !== 'undefined') {
        try {
            window.localStorage.setItem(STORAGE_KEY, next);
        } catch {
            // Ignore storage quota or private browsing errors
        }
    }
}

if (typeof window !== 'undefined') {
    applyTheme(theme.value);

    window.addEventListener('storage', (event: StorageEvent) => {
        if (event.key === STORAGE_KEY && (event.newValue === 'light' || event.newValue === 'dark')) {
            applyTheme(event.newValue);
        }
    });
}

export function useTheme() {
    const isDark = computed(() => theme.value === 'dark');

    function setTheme(next: ThemeMode): void {
        applyTheme(next);
    }

    function toggleTheme(): void {
        applyTheme(theme.value === 'dark' ? 'light' : 'dark');
    }

    return {
        theme,
        isDark,
        setTheme,
        toggleTheme,
    };
}

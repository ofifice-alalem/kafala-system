import { ACCENT_PRESETS, applyAccentPreset, type AccentPreset } from '@/Components/Mirage';

export const THEME_STORAGE_KEY = 'kafala_theme';
export const VISUAL_THEME_STORAGE_KEY = 'kafala_visual_theme';
export const ACCENT_STORAGE_KEY = 'kafala_accent';
const THEME_CHANGE_EVENT = 'kafala:theme-change';

export type ThemeMode = 'light' | 'dark';
export type VisualTheme = 'modern' | 'legacy';

export function readStoredTheme(): ThemeMode | null {
    if (typeof window === 'undefined') {
        return null;
    }

    try {
        const value = window.localStorage.getItem(THEME_STORAGE_KEY);
        if (value === 'dark' || value === 'light') {
            return value;
        }
    } catch {
        return null;
    }

    return null;
}

export function getInitialDark(): boolean {
    const stored = readStoredTheme();
    if (stored !== null) {
        return stored === 'dark';
    }

    if (typeof document !== 'undefined') {
        return document.documentElement.classList.contains('dark');
    }

    return false;
}

export function getInitialVisualTheme(): VisualTheme {
    if (typeof window !== 'undefined') {
        try {
            const value = window.localStorage.getItem(VISUAL_THEME_STORAGE_KEY);
            if (value === 'modern' || value === 'legacy') {
                return value;
            }
        } catch {
            // Fall through to DOM attribute / default
        }
    }

    if (typeof document !== 'undefined') {
        const attr = document.documentElement.getAttribute('data-visual-theme');
        if (attr === 'modern' || attr === 'legacy') {
            return attr;
        }
    }

    return 'modern';
}

export function applyVisualTheme(theme: VisualTheme): void {
    if (typeof document !== 'undefined') {
        document.documentElement.setAttribute('data-visual-theme', theme);
    }

    if (typeof window !== 'undefined') {
        try {
            window.localStorage.setItem(VISUAL_THEME_STORAGE_KEY, theme);
        } catch {
            // Ignore storage errors
        }
    }
}

export function getInitialAccentId(): string {
    if (typeof window !== 'undefined') {
        try {
            const value = window.localStorage.getItem(ACCENT_STORAGE_KEY);
            if (value && ACCENT_PRESETS.some((p) => p.id === value)) {
                return value;
            }
        } catch {
            // Ignore storage errors
        }
    }

    return ACCENT_PRESETS[0].id;
}

export function findAccentPreset(id: string): AccentPreset {
    return ACCENT_PRESETS.find((p) => p.id === id) ?? ACCENT_PRESETS[0];
}

export function applyAccentById(id: string, isDark: boolean): void {
    if (typeof document !== 'undefined') {
        applyAccentPreset(findAccentPreset(id), isDark);
    }

    if (typeof window !== 'undefined') {
        try {
            window.localStorage.setItem(ACCENT_STORAGE_KEY, findAccentPreset(id).id);
        } catch {
            // Ignore storage errors
        }
    }
}

export function applyTheme(isDark: boolean): void {
    if (typeof document !== 'undefined') {
        document.documentElement.classList.toggle('dark', isDark);
        applyAccentPreset(findAccentPreset(getInitialAccentId()), isDark);
    }

    if (typeof window !== 'undefined') {
        try {
            window.localStorage.setItem(THEME_STORAGE_KEY, isDark ? 'dark' : 'light');
        } catch {
            // Ignore storage errors (private browsing / restricted environments).
        }
        window.dispatchEvent(new CustomEvent<{ isDark: boolean }>(THEME_CHANGE_EVENT, { detail: { isDark } }));
    }
}

export function onThemeChange(listener: (isDark: boolean) => void): () => void {
    if (typeof window === 'undefined') {
        return () => {};
    }

    const handler = (event: Event) => {
        const customEvent = event as CustomEvent<{ isDark: boolean }>;
        if (typeof customEvent.detail?.isDark === 'boolean') {
            listener(customEvent.detail.isDark);
        }
    };

    window.addEventListener(THEME_CHANGE_EVENT, handler);

    return () => window.removeEventListener(THEME_CHANGE_EVENT, handler);
}

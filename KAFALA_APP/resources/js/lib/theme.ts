export const THEME_STORAGE_KEY = 'kafala_theme';

export type ThemeMode = 'light' | 'dark';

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

export function applyTheme(isDark: boolean): void {
    if (typeof document !== 'undefined') {
        document.documentElement.classList.toggle('dark', isDark);
    }

    if (typeof window !== 'undefined') {
        try {
            window.localStorage.setItem(THEME_STORAGE_KEY, isDark ? 'dark' : 'light');
        } catch {
            // Ignore storage errors (private browsing / restricted environments).
        }
    }
}

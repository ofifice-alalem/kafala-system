import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import SettingsIndex from './Index';
import {
    ACCENT_STORAGE_KEY,
    THEME_STORAGE_KEY,
    VISUAL_THEME_STORAGE_KEY,
} from '@/lib/theme';

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    usePage: () => ({
        props: {
            auth: {
                user: {
                    id: 1,
                    name: 'مدير النظام',
                    email: 'admin@kafala.local',
                    username: 'admin',
                    role: { code: 'system_admin', name: 'مدير النظام' },
                    permissions: ['*'],
                },
            },
            flash: {},
        },
    }),
    useForm: () => ({
        data: { value: '', code: '', symbol: '', description: '', name: '', is_active: true },
        setData: vi.fn(),
        clearErrors: vi.fn(),
        transform: vi.fn(),
        post: vi.fn(),
        patch: vi.fn(),
        processing: false,
        errors: {},
    }),
    router: {
        visit: vi.fn(),
        post: vi.fn(),
    },
}));

describe('Settings Appearance tab', () => {
    beforeEach(() => {
        window.localStorage.clear();
        document.documentElement.classList.remove('dark');
        document.documentElement.setAttribute('data-visual-theme', 'modern');
    });

    it('switches and persists light/dark mode, modern/legacy visual theme, and accent preset', async () => {
        const user = userEvent.setup();
        render(
            <SettingsIndex
                settings={[{ id: 1, key: 'receipt_prefix', value: 'REC', description: 'بادئة' }]}
                paymentMethods={[{ id: 1, name: 'نقداً', is_active: true }]}
            />,
        );

        await user.click(screen.getByRole('tab', { name: 'المظهر' }));

        // Light/Dark mode
        await user.click(screen.getByRole('button', { name: 'Dark Obsidian' }));
        expect(document.documentElement.classList.contains('dark')).toBe(true);
        expect(window.localStorage.getItem(THEME_STORAGE_KEY)).toBe('dark');

        await user.click(screen.getByRole('button', { name: 'Light Editorial' }));
        expect(document.documentElement.classList.contains('dark')).toBe(false);
        expect(window.localStorage.getItem(THEME_STORAGE_KEY)).toBe('light');

        // Visual theme (modern <-> legacy)
        await user.click(screen.getByRole('button', { name: /Legacy/ }));
        expect(document.documentElement.getAttribute('data-visual-theme')).toBe('legacy');
        expect(window.localStorage.getItem(VISUAL_THEME_STORAGE_KEY)).toBe('legacy');

        await user.click(screen.getByRole('button', { name: /Modern/ }));
        expect(document.documentElement.getAttribute('data-visual-theme')).toBe('modern');
        expect(window.localStorage.getItem(VISUAL_THEME_STORAGE_KEY)).toBe('modern');

        // Accent preset selection & persistence
        await user.click(screen.getByRole('button', { name: 'زمردي' }));
        expect(window.localStorage.getItem(ACCENT_STORAGE_KEY)).toBe('emerald');
        expect(document.documentElement.style.getPropertyValue('--primary')).toBe('160 84% 30%');
    });
});

import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import { AppShell } from './AppShell';
import { THEME_STORAGE_KEY } from '@/lib/theme';
import type { SharedPageProps } from '@/types';

const mockVisit = vi.fn();
const mockPost = vi.fn();
const mockPrefetch = vi.fn();
let mockProps: SharedPageProps;

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: mockProps }),
    router: {
        visit: (...args: unknown[]) => mockVisit(...args),
        post: (...args: unknown[]) => mockPost(...args),
        prefetch: (...args: unknown[]) => mockPrefetch(...args),
    },
}));

describe('AppShell MIRAGE Shell', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        window.localStorage.clear();
        document.documentElement.classList.remove('dark');
        mockProps = {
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
        };
    });

    it('shows admin navigation items only for system_admin and navigates via router.visit', async () => {
        const user = userEvent.setup();
        const { unmount } = render(
            <AppShell title="لوحة التحكم">
                <div>محتوى</div>
            </AppShell>,
        );

        expect(screen.getByRole('button', { name: 'المستخدمون' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'الأسر' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'الأيتام' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'الأدوار والصلاحيات' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'الإعدادات' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'سجل المراجعة' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'الأسر والأيتام' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'الإدارة' })).toBeInTheDocument();

        // Collapse admin group and ensure its items hide
        await user.click(screen.getByRole('button', { name: 'الإدارة' }));
        expect(screen.queryByRole('button', { name: 'المستخدمون' })).not.toBeInTheDocument();
        await user.click(screen.getByRole('button', { name: 'الإدارة' }));
        expect(screen.getByRole('button', { name: 'المستخدمون' })).toBeInTheDocument();

        await user.click(screen.getByRole('button', { name: 'المستخدمون' }));
        expect(mockVisit).toHaveBeenCalledWith('/users');
        unmount();

        mockProps.auth.user = {
            ...mockProps.auth.user!,
            role: { code: 'cashier', name: 'أمين الصندوق' },
            permissions: ['view', 'create', 'print'],
        };

        const { unmount: unmountCashier } = render(
            <AppShell title="لوحة التحكم">
                <div>محتوى</div>
            </AppShell>,
        );

        expect(screen.getByRole('button', { name: 'لوحة التحكم' })).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'الأسر' })).not.toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'الأيتام' })).not.toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'المستخدمون' })).not.toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'سجل المراجعة' })).not.toBeInTheDocument();
        unmountCashier();

        mockProps.auth.user = {
            ...mockProps.auth.user!,
            role: { code: 'orphan_registrar', name: 'مسجل الأيتام' },
            permissions: ['families.view', 'orphans.view'],
        };

        render(
            <AppShell title="لوحة التحكم">
                <div>محتوى</div>
            </AppShell>,
        );

        expect(screen.getByRole('button', { name: 'الأسر' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'الأيتام' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'الأسر والأيتام' })).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'الإدارة' })).not.toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'المستخدمون' })).not.toBeInTheDocument();
    });

    it('renders account menu via Avatar + DropdownMenu and posts logout', async () => {
        const user = userEvent.setup();
        render(
            <AppShell title="لوحة التحكم">
                <div>محتوى</div>
            </AppShell>,
        );

        await user.click(screen.getByRole('button', { name: 'قائمة الحساب' }));
        expect(screen.getAllByText('مدير النظام')).toHaveLength(2);

        await user.click(screen.getByRole('menuitem', { name: 'تسجيل الخروج' }));
        expect(mockPost).toHaveBeenCalledWith('/logout');
    });

    it('persists theme in kafala_theme and safely falls back to light on invalid values', async () => {
        const user = userEvent.setup();
        window.localStorage.setItem(THEME_STORAGE_KEY, 'invalid-mode');

        render(
            <AppShell title="لوحة التحكم">
                <div>محتوى</div>
            </AppShell>,
        );

        expect(document.documentElement.classList.contains('dark')).toBe(false);

        await user.click(screen.getByRole('button', { name: 'الوضع الداكن' }));
        expect(document.documentElement.classList.contains('dark')).toBe(true);
        expect(window.localStorage.getItem(THEME_STORAGE_KEY)).toBe('dark');

        await user.click(screen.getByRole('button', { name: 'الوضع الفاتح' }));
        expect(document.documentElement.classList.contains('dark')).toBe(false);
        expect(window.localStorage.getItem(THEME_STORAGE_KEY)).toBe('light');
    });

    it('maps flash.error to destructive toast, auto-dismisses, resets signature, and cleans timers', () => {
        vi.useFakeTimers();

        try {
            mockProps.flash = { error: 'تعذّر حفظ البيانات' };
            const { rerender, unmount } = render(
                <AppShell title="لوحة التحكم">
                    <div>محتوى</div>
                </AppShell>,
            );

            const errorToast = screen.getByText('تعذّر حفظ البيانات').closest('div.border-2');
            expect(errorToast).not.toBeNull();
            expect(errorToast?.className).toContain('border-status-error/55');

            // Auto-dismiss after duration
            act(() => {
                vi.advanceTimersByTime(3600);
            });
            expect(screen.queryByText('تعذّر حفظ البيانات')).not.toBeInTheDocument();

            // Clear flash then send identical message again (signature reset check)
            mockProps.flash = {};
            rerender(
                <AppShell title="لوحة التحكم">
                    <div>محتوى</div>
                </AppShell>,
            );

            mockProps.flash = { error: 'تعذّر حفظ البيانات' };
            rerender(
                <AppShell title="لوحة التحكم">
                    <div>محتوى</div>
                </AppShell>,
            );
            expect(screen.getByText('تعذّر حفظ البيانات')).toBeInTheDocument();

            // Manual dismiss + unmount timer cleanup should leave zero pending timers
            const closeBtn = screen.getByRole('button', { name: 'إغلاق' });
            act(() => {
                closeBtn.click();
            });
            expect(screen.queryByText('تعذّر حفظ البيانات')).not.toBeInTheDocument();

            mockProps.flash = { success: 'تم الحفظ' };
            rerender(
                <AppShell title="لوحة التحكم">
                    <div>محتوى</div>
                </AppShell>,
            );
            unmount();
            expect(vi.getTimerCount()).toBe(0);
        } finally {
            vi.useRealTimers();
        }
    });
});

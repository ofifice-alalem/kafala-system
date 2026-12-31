import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import AlertsIndex from './Index';

let mockPermissions = ['alerts.view'];
const mockVisit = vi.fn();

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    usePage: () => ({
        props: {
            auth: {
                user: {
                    id: 1,
                    name: 'Test User',
                    email: 'test@example.com',
                    username: 'tester',
                    role: 'custom',
                    permissions: mockPermissions,
                },
            },
            flash: {},
        },
    }),
    router: {
        get: vi.fn(),
        post: vi.fn(),
        patch: vi.fn(),
        visit: (...args: unknown[]) => mockVisit(...args),
    },
}));

describe('Alerts Index page', () => {
    beforeEach(() => {
        mockVisit.mockClear();
    });
    const sampleAlert = {
        id: 1,
        alert_type: 'age_transition' as const,
        orphan_id: 10,
        orphan: { id: 10, orphan_code: 'ORP-0010', full_name: 'يوسف سالم' },
        sponsorship_id: 5,
        sponsor_name: 'مؤسسة الخير',
        title: 'اقتراب انتقال فئة عمرية: يوسف سالم',
        message: 'سينتقل اليتيم بتاريخ 2026-08-01.',
        due_date: '2026-08-01',
        status: 'open' as const,
        created_at: '2026-05-01T00:00:00Z',
    };

    it('hides generate and action buttons for view-only users', () => {
        mockPermissions = ['alerts.view'];

        render(
            <AlertsIndex
                alerts={{ data: [sampleAlert], current_page: 1, last_page: 1, total: 1 }}
                filters={{ status: '', alert_type: '' }}
            />,
        );

        expect(screen.getByText('اقتراب انتقال فئة عمرية: يوسف سالم')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'فحص وتوليد التنبيهات' })).not.toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'اطّلاع' })).not.toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'معالجة' })).not.toBeInTheDocument();
    });

    it('shows generate and lifecycle buttons when user has alerts.manage', () => {
        mockPermissions = ['alerts.view', 'alerts.manage'];

        render(
            <AlertsIndex
                alerts={{ data: [sampleAlert], current_page: 1, last_page: 1, total: 1 }}
                filters={{ status: '', alert_type: '' }}
            />,
        );

        expect(screen.getByRole('button', { name: 'فحص وتوليد التنبيهات' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'اطّلاع' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'معالجة' })).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'يوسف سالم' })).not.toBeInTheDocument();
    });

    it('renders clickable orphan link when user has orphans.view', async () => {
        mockPermissions = ['alerts.view', 'orphans.view'];
        const user = userEvent.setup();

        render(
            <AlertsIndex
                alerts={{ data: [sampleAlert], current_page: 1, last_page: 1, total: 1 }}
                filters={{ status: '', alert_type: '' }}
            />,
        );

        await user.click(screen.getByRole('button', { name: 'يوسف سالم' }));
        expect(mockVisit).toHaveBeenCalledWith('/orphans/10');
    });
});

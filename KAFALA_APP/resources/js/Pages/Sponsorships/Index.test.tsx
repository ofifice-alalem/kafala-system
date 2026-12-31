import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import SponsorshipsIndex from './Index';

let mockPermissions = ['sponsorships.view'];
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
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        errors: {},
        processing: false,
        setData: vi.fn(),
        transform: vi.fn(),
        reset: vi.fn(),
        post: vi.fn(),
    }),
    router: {
        get: vi.fn(),
        post: vi.fn(),
        visit: (...args: unknown[]) => mockVisit(...args),
    },
}));

describe('Sponsorships Index page', () => {
    beforeEach(() => {
        mockVisit.mockClear();
    });
    it('hides create and lifecycle action buttons for view-only users', () => {
        mockPermissions = ['sponsorships.view'];

        render(
            <SponsorshipsIndex
                sponsorships={{
                    data: [
                        {
                            id: 1,
                            orphan_id: 10,
                            orphan: { id: 10, orphan_code: 'ORP-0010', full_name: 'محمد علي' },
                            sponsor_id: 20,
                            sponsor: { id: 20, sponsor_code: 'SPN-0020', full_name: 'مؤسسة الخير' },
                            age_bracket_id: 1,
                            age_bracket_name: '6-12',
                            sponsorship_rate_id: 1,
                            rate_total: '150.00',
                            sponsorship_type: 'private',
                            duration_label: null,
                            start_date: '2026-01-01',
                            end_date: null,
                            status: 'active',
                            end_reason: null,
                            overlap_override_by: null,
                            override_approver_name: null,
                            notes: null,
                        },
                    ],
                    current_page: 1,
                    last_page: 1,
                    total: 1,
                }}
                options={{ orphans: [], sponsors: [], ageBrackets: [], approvedRates: [] }}
                filters={{ search: '', status: '', sponsorship_type: '' }}
            />,
        );

        expect(screen.getByText('محمد علي')).toBeInTheDocument();
        expect(screen.getByText('مؤسسة الخير')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'عقد كفالة جديد' })).not.toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'إيقاف' })).not.toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'إنهاء' })).not.toBeInTheDocument();
    });

    it('shows lifecycle action buttons for users with sponsorships.update', () => {
        mockPermissions = ['sponsorships.view', 'sponsorships.create', 'sponsorships.update'];

        render(
            <SponsorshipsIndex
                sponsorships={{
                    data: [
                        {
                            id: 2,
                            orphan_id: 10,
                            orphan: { id: 10, orphan_code: 'ORP-0010', full_name: 'سارة علي' },
                            sponsor_id: 20,
                            sponsor: { id: 20, sponsor_code: 'SPN-0020', full_name: 'أحمد' },
                            age_bracket_id: 1,
                            age_bracket_name: '6-12',
                            sponsorship_rate_id: 1,
                            rate_total: '165.00',
                            sponsorship_type: 'general',
                            duration_label: null,
                            start_date: '2026-01-01',
                            end_date: null,
                            status: 'paused',
                            end_reason: null,
                            overlap_override_by: null,
                            override_approver_name: null,
                            notes: null,
                        },
                    ],
                    current_page: 1,
                    last_page: 1,
                    total: 1,
                }}
                options={{ orphans: [], sponsors: [], ageBrackets: [], approvedRates: [] }}
                filters={{ search: '', status: '', sponsorship_type: '' }}
            />,
        );

        expect(screen.getByRole('button', { name: 'عقد كفالة جديد' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'استئناف' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'إنهاء' })).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'سارة علي' })).not.toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'أحمد' })).not.toBeInTheDocument();
    });

    it('renders clickable cross-entity links only when user has orphans.view and sponsors.view', async () => {
        mockPermissions = ['sponsorships.view', 'orphans.view', 'sponsors.view'];
        const user = userEvent.setup();

        render(
            <SponsorshipsIndex
                sponsorships={{
                    data: [
                        {
                            id: 3,
                            orphan_id: 10,
                            orphan: { id: 10, orphan_code: 'ORP-0010', full_name: 'سارة علي' },
                            sponsor_id: 20,
                            sponsor: { id: 20, sponsor_code: 'SPN-0020', full_name: 'أحمد' },
                            age_bracket_id: 1,
                            age_bracket_name: '6-12',
                            sponsorship_rate_id: 1,
                            rate_total: '165.00',
                            sponsorship_type: 'general',
                            duration_label: null,
                            start_date: '2026-01-01',
                            end_date: null,
                            status: 'active',
                            end_reason: null,
                            overlap_override_by: null,
                            override_approver_name: null,
                            notes: null,
                        },
                    ],
                    current_page: 1,
                    last_page: 1,
                    total: 1,
                }}
                options={{ orphans: [], sponsors: [], ageBrackets: [], approvedRates: [] }}
                filters={{ search: '', status: '', sponsorship_type: '' }}
            />,
        );

        await user.click(screen.getByRole('button', { name: 'سارة علي' }));
        expect(mockVisit).toHaveBeenCalledWith('/orphans/10');
        await user.click(screen.getByRole('button', { name: 'أحمد' }));
        expect(mockVisit).toHaveBeenCalledWith('/sponsors/20');
    });
});

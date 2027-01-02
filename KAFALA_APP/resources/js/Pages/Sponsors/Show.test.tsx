import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import SponsorsShow from './Show';
import type { SponsorDetail } from '@/types/sponsors';

let mockPermissions = ['sponsors.view', 'sponsorships.view', 'orphans.view'];
const mockVisit = vi.fn();

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    usePage: () => ({
        props: {
            auth: {
                user: {
                    id: 1,
                    name: 'منسق',
                    email: 'coord@kafala.local',
                    username: 'coord',
                    role: { code: 'custom', name: 'مخصص' },
                    permissions: mockPermissions,
                },
            },
            flash: {},
        },
    }),
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        setData: vi.fn(),
        transform: vi.fn(),
        reset: vi.fn(),
        clearErrors: vi.fn(),
        post: vi.fn(),
        patch: vi.fn(),
        processing: false,
        errors: {},
    }),
    router: {
        visit: (...args: unknown[]) => mockVisit(...args),
        post: vi.fn(),
        patch: vi.fn(),
    },
}));

const baseSponsor: SponsorDetail = {
    id: 20,
    sponsor_code: 'SPN-0020',
    full_name: 'مؤسسة الخير',
    sponsor_type: 'organization',
    national_id: null,
    phone: '0910000000',
    secondary_phone: null,
    email: null,
    address: null,
    status: 'active',
    notes: null,
    sponsorships: [
        {
            id: 1,
            orphan_id: 10,
            orphan_code: 'ORP-0010',
            orphan_name: 'يوسف سالم',
            orphan_age: 10,
            age_bracket_name: '6-12',
            rate_total: '150.00',
            sponsorship_type: 'private',
            duration_label: null,
            start_date: '2026-01-01',
            end_date: null,
            start_billing_year: 2026,
            start_billing_month: 1,
            status: 'active',
            end_reason: null,
            notes: 'ملاحظة العقد',
        },
    ],
};

describe('Sponsors Show page', () => {
    beforeEach(() => {
        mockPermissions = ['sponsors.view', 'sponsorships.view', 'orphans.view'];
        mockVisit.mockClear();
    });

    it('renders stem timeline by default, switches to line timeline, shows Phase 03 notice, and links orphan when authorized', async () => {
        const user = userEvent.setup();
        render(<SponsorsShow sponsor={baseSponsor} canViewSponsorships={true} />);

        expect(screen.getByRole('tab', { name: /الخط الزمني للكفالات/ })).toBeInTheDocument();
        expect(screen.getByText(/سيُفعَّل في المرحلة 03/)).toBeInTheDocument();

        // Switch to horizontal line view
        await user.click(screen.getByRole('button', { name: 'عرض أفقي' }));
        expect(screen.getByRole('button', { name: 'عرض أفقي' })).toBeInTheDocument();

        // Switch to history tab and assert table cells & orphan link
        await user.click(screen.getByRole('tab', { name: /السجل التاريخي للكفالات/ }));
        expect(screen.getByText('150.00')).toBeInTheDocument();
        expect(screen.getByText('6-12')).toBeInTheDocument();
        expect(screen.getByText('ملاحظة العقد')).toBeInTheDocument();

        // Orphan link navigates when orphans.view is granted
        await user.click(screen.getByRole('button', { name: 'يوسف سالم' }));
        expect(mockVisit).toHaveBeenCalledWith('/orphans/10');
    });

    it('renders orphan name as plain text without orphans.view', () => {
        mockPermissions = ['sponsors.view', 'sponsorships.view'];
        render(<SponsorsShow sponsor={baseSponsor} canViewSponsorships={true} />);

        expect(screen.queryByRole('button', { name: 'يوسف سالم' })).not.toBeInTheDocument();
        expect(screen.getAllByText('يوسف سالم').length).toBeGreaterThan(0);
    });

    it('hides sponsorship timeline and history entirely when canViewSponsorships is false', () => {
        mockPermissions = ['sponsors.view'];
        render(
            <SponsorsShow
                sponsor={{ ...baseSponsor, sponsorships: [] }}
                canViewSponsorships={false}
            />,
        );

        expect(screen.queryByText(/الخط الزمني للكفالات/)).not.toBeInTheDocument();
        expect(screen.queryByText(/السجل التاريخي الكامل للكفالات/)).not.toBeInTheDocument();
    });
});

import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import SponsorshipRatesIndex from './Index';

let mockUser = {
    id: 1,
    name: 'Creator User',
    email: 'creator@example.com',
    username: 'creator',
    role: 'custom',
    permissions: ['rates.view', 'rates.manage', 'rates.approve'],
};

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    usePage: () => ({
        props: {
            auth: { user: mockUser },
            flash: {},
        },
    }),
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        errors: {},
        processing: false,
        setData: vi.fn(),
        transform: vi.fn(),
        clearErrors: vi.fn(),
        post: vi.fn(),
        patch: vi.fn(),
    }),
    router: {
        get: vi.fn(),
        post: vi.fn(),
        visit: vi.fn(),
    },
}));

describe('SponsorshipRates Index page', () => {
    const sampleRates = [
        {
            id: 1,
            age_bracket_id: 10,
            age_bracket: { id: 10, name: '0-6 سنوات', min_age_years: 0, max_age_years: 6, gender_scope: 'all' as const },
            total_amount: '165.00',
            orphan_share: '145.00',
            association_share: '20.00',
            effective_from: '2026-06-01',
            effective_to: null,
            created_by: 1,
            creator_name: 'Creator User',
            last_modified_by: 1,
            last_modifier_name: 'Creator User',
            approved_by: null,
            approver_name: null,
            approved_at: null,
            is_approved: false,
            notes: null,
        },
        {
            id: 2,
            age_bracket_id: 10,
            age_bracket: { id: 10, name: '0-6 سنوات', min_age_years: 0, max_age_years: 6, gender_scope: 'all' as const },
            total_amount: '140.00',
            orphan_share: '120.00',
            association_share: '20.00',
            effective_from: '2026-01-01',
            effective_to: null,
            created_by: 2,
            creator_name: 'Other User',
            last_modified_by: 2,
            last_modifier_name: 'Other User',
            approved_by: null,
            approver_name: null,
            approved_at: null,
            is_approved: false,
            notes: null,
        },
    ];

    it('hides approve button for creator/last modifier (B8) and shows it for another user rate', () => {
        render(
            <SponsorshipRatesIndex
                rates={{ data: sampleRates, current_page: 1, last_page: 1, total: 2 }}
                ageBrackets={[{ id: 10, name: '0-6 سنوات', min_age_years: 0, max_age_years: 6, is_active: true }]}
                filters={{ age_bracket_id: '', approval_status: '' }}
            />,
        );

        expect(screen.getByText('165.00')).toBeInTheDocument();
        expect(screen.getByText('140.00')).toBeInTheDocument();

        // Exactly ONE "اعتماد" button should render (only for rate #2 created by user 2, NOT rate #1 created by user 1)
        const approveButtons = screen.getAllByRole('button', { name: 'اعتماد' });
        expect(approveButtons).toHaveLength(1);
    });
});

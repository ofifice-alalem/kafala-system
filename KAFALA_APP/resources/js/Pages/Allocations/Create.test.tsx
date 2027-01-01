import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import AllocationsCreate from './Create';

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    usePage: () => ({
        props: {
            auth: {
                user: {
                    id: 1,
                    name: 'محصل',
                    email: 'col@kafala.local',
                    username: 'col',
                    role: { code: 'custom', name: 'محصل' },
                    permissions: ['allocations.view', 'allocations.create', 'sponsor_accounts.view'],
                },
            },
            flash: {},
        },
    }),
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        setData: vi.fn(),
        transform: vi.fn(),
        post: vi.fn(),
        processing: false,
        errors: {},
    }),
    router: { visit: vi.fn() },
}));

describe('Allocations Create page', () => {
    it('renders the allocation builder without crashing when sponsors have no active sponsorships', () => {
        render(
            <AllocationsCreate
                sponsors={[
                    {
                        id: 1,
                        sponsor_code: 'SPN-0001',
                        full_name: 'مؤسسة البر',
                        status: 'active',
                        balance: {
                            ledger_balance: '500.00',
                            pending_reserved: '0.00',
                            available_to_spend: '500.00',
                        },
                        active_sponsorships: [],
                    },
                ]}
                selectedSponsorId={1}
                canViewSponsorAccount={true}
                canFetchEligibleMonths={false}
            />,
        );

        expect(screen.getAllByText('إنشاء تخصيص جديد').length).toBeGreaterThan(0);
        expect(screen.getByText('لا توجد كفالات نشطة لهذا الكفيل')).toBeInTheDocument();
        expect(screen.getAllByText('500.00').length).toBeGreaterThan(0);
    });
});

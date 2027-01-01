import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import DisbursementsShow from './Show';

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    usePage: () => ({
        props: {
            auth: {
                user: {
                    id: 1,
                    name: 'موظف الصرف',
                    email: 'cashier@kafala.local',
                    username: 'cashier',
                    role: { code: 'cashier', name: 'موظف الصرف' },
                    permissions: ['disbursements.view', 'disbursements.print', 'disbursements.reverse'],
                },
            },
            flash: {},
        },
    }),
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        setData: vi.fn(),
        post: vi.fn(),
        reset: vi.fn(),
        processing: false,
        errors: {},
    }),
    router: { visit: vi.fn(), post: vi.fn() },
}));

const sampleDisbursement = {
    id: 21,
    disbursement_number: 'DSB-2027-000021',
    orphan_id: 5,
    orphan: { id: 5, orphan_code: 'ORP-0005', full_name: 'يوسف علي' },
    guardian: { id: 2, full_name: 'فاطمة الأم', relationship: 'mother', is_current: true },
    payment_method_name: 'نقداً',
    disbursement_date: '2027-01-01',
    total_amount: '290.00',
    status: 'posted' as const,
    reversed_disbursement_id: null,
    reversed_disbursement_number: null,
    reversal_reason: null,
    exception_note: null,
    created_by_name: 'موظف الصرف',
    notes: 'صرف شهرين',
    items: [
        { id: 1, receipt_item_id: 10, billing_year: 2027, billing_month: 1, amount: '145.00', is_active: true },
        { id: 2, receipt_item_id: 11, billing_year: 2027, billing_month: 2, amount: '145.00', is_active: true },
    ],
};

describe('Disbursements Show page', () => {
    it('renders disbursement details, FIFO periods, and permission-gated print/reverse actions', () => {
        const { rerender } = render(
            <DisbursementsShow
                disbursement={sampleDisbursement}
                reversalDisbursement={null}
                canPrint={true}
                canReverse={true}
            />,
        );

        expect(screen.getByText('DSB-2027-000021')).toBeInTheDocument();
        expect(screen.getByText('290.00')).toBeInTheDocument();
        expect(screen.getByText('2027-01')).toBeInTheDocument();
        expect(screen.getByText('2027-02')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'طباعة الإيصال' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'عكس الصرف' })).toBeInTheDocument();

        rerender(
            <DisbursementsShow
                disbursement={sampleDisbursement}
                reversalDisbursement={null}
                canPrint={false}
                canReverse={false}
            />,
        );

        expect(screen.queryByRole('button', { name: 'طباعة الإيصال' })).not.toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'عكس الصرف' })).not.toBeInTheDocument();
    });
});

import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import DisbursementsPrint from './Print';

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    router: { visit: vi.fn() },
}));

const baseDisbursement = {
    id: 12,
    disbursement_number: 'DSB-2027-000012',
    orphan_id: 3,
    orphan: {
        id: 3,
        orphan_code: 'ORP-0003',
        full_name: 'أحمد خالد',
    },
    guardian: {
        full_name: 'والدة اليتيم',
        relationship: 'mother',
        phone: '0910000099',
        is_current: true,
    },
    payment_method_name: 'نقداً',
    disbursement_date: '2027-01-01',
    total_amount: '290.00',
    status: 'posted' as const,
    reversed_disbursement_id: null,
    reversed_disbursement_number: null,
    reversal_disbursement_id: null,
    reversal_disbursement_number: null,
    reversal_reason: null,
    exception_note: null,
    created_by_name: 'موظف الصرف',
    notes: 'صرف شهرين',
    created_at: '2027-01-01T10:00:00Z',
    items: [
        { id: 1, billing_year: 2027, billing_month: 1, amount: '145.00', is_active: true },
        { id: 2, billing_year: 2027, billing_month: 2, amount: '145.00', is_active: true },
    ],
};

describe('Disbursements Print page', () => {
    it('renders posted disbursement receipt with numeric amounts, periods, blank signature box, and no images', () => {
        const { container } = render(<DisbursementsPrint disbursement={baseDisbursement} />);

        expect(screen.getByText('إيصال صرف مستحقات يتيم')).toBeInTheDocument();
        expect(screen.getByText('مرحَّل')).toBeInTheDocument();
        expect(screen.getByText('DSB-2027-000012')).toBeInTheDocument();
        expect(screen.getByText('أحمد خالد')).toBeInTheDocument();
        expect(screen.getByText('والدة اليتيم')).toBeInTheDocument();
        expect(screen.getByText('2027-01')).toBeInTheDocument();
        expect(screen.getByText('2027-02')).toBeInTheDocument();
        expect(screen.getByText('290.00')).toBeInTheDocument();
        expect(screen.getByText('توقيع / بصمة المستلم')).toBeInTheDocument();
        expect(screen.getByText('توقيع الموظف')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'طباعة' })).toBeInTheDocument();
        expect(container.querySelectorAll('img')).toHaveLength(0);
    });

    it('distinguishes reversed original disbursement from posted reversal record', () => {
        const { rerender } = render(
            <DisbursementsPrint
                disbursement={{
                    ...baseDisbursement,
                    status: 'reversed',
                    reversal_disbursement_id: 13,
                    reversal_disbursement_number: 'DSB-2027-000013',
                    reversal_reason: 'تصحيح قيد صرف',
                }}
            />,
        );

        expect(screen.getByText('إيصال صرف مستحقات يتيم (معكوس)')).toBeInTheDocument();
        expect(screen.getByText('معكوس')).toBeInTheDocument();
        expect(screen.getByText('DSB-2027-000013')).toBeInTheDocument();
        expect(screen.getByText('تصحيح قيد صرف')).toBeInTheDocument();

        rerender(
            <DisbursementsPrint
                disbursement={{
                    ...baseDisbursement,
                    id: 13,
                    disbursement_number: 'DSB-2027-000013',
                    status: 'posted',
                    reversed_disbursement_id: 12,
                    reversed_disbursement_number: 'DSB-2027-000012',
                    reversal_reason: 'تصحيح قيد صرف',
                }}
            />,
        );

        expect(screen.getByText('إيصال عكس صرف مستحقات يتيم')).toBeInTheDocument();
        expect(screen.getByText('قيد عكس مرحَّل')).toBeInTheDocument();
        expect(screen.getByText('DSB-2027-000012')).toBeInTheDocument();
        expect(screen.getByText('تصحيح قيد صرف')).toBeInTheDocument();
    });
});

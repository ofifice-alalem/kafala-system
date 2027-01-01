import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import ReceiptsPrint from './Print';

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    router: { visit: vi.fn() },
}));

describe('Receipts Print page', () => {
    it('renders deposit receipt details cleanly for printing', () => {
        render(
            <ReceiptsPrint
                receipt={{
                    id: 5,
                    receipt_number: 'RCP-2027-000005',
                    sponsor_id: 1,
                    sponsor: {
                        id: 1,
                        sponsor_code: 'SPN-0001',
                        full_name: 'مؤسسة البر',
                        phone: '0911111111',
                    },
                    payment_method_name: 'نقداً',
                    payment_date: '2027-01-01',
                    total_amount: '520.00',
                    status: 'posted',
                    reversed_receipt_id: null,
                    reversed_receipt_number: null,
                    reversal_reason: null,
                    created_by_name: 'موظف التحصيل',
                    notes: 'إيداع عام',
                    created_at: '2027-01-01T10:00:00Z',
                }}
            />,
        );

        expect(screen.getByText('RCP-2027-000005')).toBeInTheDocument();
        expect(screen.getByText('مؤسسة البر')).toBeInTheDocument();
        expect(screen.getByText('520.00')).toBeInTheDocument();
        expect(screen.getByText('إيصال استلام إيداع كفيل')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'طباعة' })).toBeInTheDocument();
    });
});

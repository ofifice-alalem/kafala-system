import { useState, type FormEvent } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import {
    Badge,
    Button,
    Card,
    DataTable,
    EmptyState,
    FormField,
    PageHeader,
    Pagination,
    Select,
    StatusBadge,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import type { PaginatedData } from '@/types/collections';

interface TreasuryTxRow {
    id: number;
    direction: 'in' | 'out';
    fund_bucket: 'sponsor_unallocated' | 'orphan_restricted' | 'association_general';
    transaction_type: string;
    is_internal_transfer: boolean;
    transfer_group_id: string | null;
    amount: string;
    transaction_date: string;
    billing_year: number | null;
    billing_month: number | null;
    notes: string | null;
    payment_method: { id: number; name: string } | null;
    creator: { id: number; name: string } | null;
}

interface TreasuryTransactionsProps {
    transactions: PaginatedData<TreasuryTxRow>;
    filters: {
        fund_bucket?: string;
        direction?: string;
        is_internal_transfer?: string | boolean;
    };
}

const BUCKET_NAMES: Record<TreasuryTxRow['fund_bucket'], string> = {
    sponsor_unallocated: 'كفلاء غير مخصص',
    orphan_restricted: 'أيتام مقيّد',
    association_general: 'الجمعية العام',
};

export default function TreasuryTransactionsPage({
    transactions,
    filters,
}: TreasuryTransactionsProps) {
    const [bucket, setBucket] = useState(filters.fund_bucket ?? '');
    const [direction, setDirection] = useState(filters.direction ?? '');
    const [internalFlag, setInternalFlag] = useState(
        filters.is_internal_transfer === undefined ? '' : String(Number(Boolean(filters.is_internal_transfer))),
    );

    const applyFilters = (e: FormEvent) => {
        e.preventDefault();
        router.get(
            '/treasury/transactions',
            {
                ...(bucket ? { fund_bucket: bucket } : {}),
                ...(direction ? { direction } : {}),
                ...(internalFlag !== '' ? { is_internal_transfer: internalFlag } : {}),
            },
            { preserveState: true, replace: true },
        );
    };

    const columns: Column<TreasuryTxRow>[] = [
        {
            key: 'date',
            header: 'التاريخ',
            render: (row) => <span className="font-mono text-xs">{row.transaction_date?.slice(0, 10)}</span>,
        },
        {
            key: 'bucket',
            header: 'الصندوق',
            render: (row) => BUCKET_NAMES[row.fund_bucket] ?? row.fund_bucket,
        },
        {
            key: 'type',
            header: 'نوع الحركة',
            render: (row) => (
                <div className="flex items-center gap-2">
                    <span className="font-mono text-xs">{row.transaction_type}</span>
                    {row.is_internal_transfer && <Badge>تحويل داخلي</Badge>}
                </div>
            ),
        },
        {
            key: 'direction',
            header: 'الاتجاه',
            render: (row) => (
                <StatusBadge
                    tone={row.direction === 'in' ? 'active' : 'warning'}
                    label={row.direction === 'in' ? 'داخل' : 'خارج'}
                />
            ),
        },
        {
            key: 'amount',
            header: 'المبلغ',
            render: (row) => <span className="font-mono font-semibold">{row.amount}</span>,
        },
        {
            key: 'method',
            header: 'طريقة الدفع',
            render: (row) => row.payment_method?.name ?? '—',
        },
        {
            key: 'creator',
            header: 'المستخدم',
            render: (row) => row.creator?.name ?? '—',
        },
        {
            key: 'notes',
            header: 'ملاحظات',
            render: (row) => <span className="text-muted-foreground">{row.notes || '—'}</span>,
        },
    ];

    return (
        <AppShell title="سجل حركات الخزينة" activeNavId="treasury">
            <Head title="سجل حركات الخزينة" />
            <div className="space-y-6">
                <PageHeader
                    title="سجل حركات الخزينة"
                    subtitle="دفتر قراءة فقط لجميع الحركات النقدية والتحويلات الداخلية."
                    action={
                        <Link href="/treasury">
                            <Button variant="secondary">
                                <ArrowRight className="h-4 w-4 ml-1" />
                                العودة للخزينة
                            </Button>
                        </Link>
                    }
                />

                <Card>
                    <form onSubmit={applyFilters} className="grid gap-3 md:grid-cols-4 items-end mb-4">
                        <FormField label="الصندوق">
                            <Select
                                value={bucket}
                                onChange={(e) => setBucket(e.target.value)}
                                options={[
                                    { value: '', label: 'الكل' },
                                    { value: 'sponsor_unallocated', label: 'كفلاء غير مخصص' },
                                    { value: 'orphan_restricted', label: 'أيتام مقيّد' },
                                    { value: 'association_general', label: 'الجمعية العام' },
                                ]}
                            />
                        </FormField>
                        <FormField label="الاتجاه">
                            <Select
                                value={direction}
                                onChange={(e) => setDirection(e.target.value)}
                                options={[
                                    { value: '', label: 'الكل' },
                                    { value: 'in', label: 'داخل' },
                                    { value: 'out', label: 'خارج' },
                                ]}
                            />
                        </FormField>
                        <FormField label="التصنيف">
                            <Select
                                value={internalFlag}
                                onChange={(e) => setInternalFlag(e.target.value)}
                                options={[
                                    { value: '', label: 'الكل' },
                                    { value: '0', label: 'نقد فعلي' },
                                    { value: '1', label: 'تحويل داخلي' },
                                ]}
                            />
                        </FormField>
                        <Button type="submit" variant="secondary">
                            تصفية
                        </Button>
                    </form>

                    {transactions.data.length === 0 ? (
                        <EmptyState
                            title="لا توجد حركات"
                            description="لم يتم تسجيل أي حركات مطابقة للفلاتر الحالية."
                        />
                    ) : (
                        <>
                            <DataTable
                                columns={columns}
                                data={transactions.data}
                                rowKey={(row) => String(row.id)}
                            />
                            {transactions.last_page > 1 && (
                                <div className="mt-4">
                                    <Pagination
                                        page={transactions.current_page}
                                        totalPages={transactions.last_page}
                                        totalItems={transactions.total}
                                        onPageChange={(page) =>
                                            router.get(
                                                '/treasury/transactions',
                                                { ...filters, page },
                                                { preserveState: true },
                                            )
                                        }
                                    />
                                </div>
                            )}
                        </>
                    )}
                </Card>
            </div>
        </AppShell>
    );
}

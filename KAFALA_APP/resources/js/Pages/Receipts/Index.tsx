import { useState, type FormEvent } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Eye, Plus, Printer, Search } from 'lucide-react';
import {
    Button,
    Card,
    DataTable,
    Dialog,
    EmptyState,
    FormField,
    Input,
    PageHeader,
    Pagination,
    Select,
    StatusBadge,
    Textarea,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import type { SharedPageProps } from '@/types';
import type {
    PaginatedData,
    PaymentMethodOption,
    ReceiptListItem,
    SponsorSummaryRef,
} from '@/types/collections';

interface ReceiptsIndexProps {
    receipts: PaginatedData<ReceiptListItem>;
    filters: {
        search: string;
        status: string;
        sponsor_id: number | null;
    };
    sponsors: SponsorSummaryRef[];
    paymentMethods: PaymentMethodOption[];
}

export default function ReceiptsIndex({
    receipts,
    filters,
    sponsors,
    paymentMethods,
}: ReceiptsIndexProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const permissions = auth.user?.permissions ?? [];
    const hasPerm = (p: string) => permissions.includes('*') || permissions.includes(p);

    const canCreate = hasPerm('receipts.create');
    const canPrint = hasPerm('receipts.print');

    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [createOpen, setCreateOpen] = useState(false);

    const form = useForm({
        sponsor_id: sponsors[0]?.id ? String(sponsors[0].id) : '',
        payment_method_id: paymentMethods[0]?.id ? String(paymentMethods[0].id) : '',
        payment_date: new Date().toISOString().slice(0, 10),
        total_amount: '',
        notes: '',
    });

    const applyFilters = (nextSearch: string, nextStatus: string) => {
        router.get(
            '/receipts',
            {
                ...(nextSearch ? { search: nextSearch } : {}),
                ...(nextStatus ? { status: nextStatus } : {}),
            },
            { preserveState: true, replace: true },
        );
    };

    const handleFilterSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        applyFilters(search.trim(), status);
    };

    const handleCreateSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.transform((data) => ({
            sponsor_id: Number(data.sponsor_id),
            payment_method_id: Number(data.payment_method_id),
            payment_date: data.payment_date,
            total_amount: data.total_amount.trim(),
            notes: data.notes.trim() || null,
        }));

        form.post('/receipts', {
            preserveScroll: true,
            onSuccess: () => {
                setCreateOpen(false);
                form.reset('total_amount', 'notes');
            },
        });
    };

    const columns: Column<ReceiptListItem>[] = [
        {
            key: 'number',
            header: 'رقم الإيصال',
            render: (row) => (
                <button
                    type="button"
                    onClick={() => router.visit(`/receipts/${row.id}`)}
                    className="font-numeral font-bold text-primary hover:underline cursor-pointer"
                    dir="ltr"
                >
                    {row.receipt_number}
                </button>
            ),
        },
        {
            key: 'sponsor',
            header: 'الكفيل',
            render: (row) => (
                <div className="space-y-0.5">
                    <p className="font-semibold text-foreground">{row.sponsor?.full_name ?? '—'}</p>
                    <p className="text-[11px] text-muted-foreground font-numeral" dir="ltr">
                        {row.sponsor?.sponsor_code ?? '—'}
                    </p>
                </div>
            ),
        },
        {
            key: 'date',
            header: 'تاريخ الإيداع',
            render: (row) => (
                <span className="font-numeral text-xs tabular-nums" dir="ltr">
                    {row.payment_date ?? '—'}
                </span>
            ),
        },
        {
            key: 'method',
            header: 'وسيلة الدفع',
            render: (row) => row.payment_method_name ?? '—',
        },
        {
            key: 'amount',
            header: 'المبلغ',
            render: (row) => (
                <span className="font-numeral font-bold tabular-nums" dir="ltr">
                    {row.total_amount}
                </span>
            ),
        },
        {
            key: 'status',
            header: 'الحالة',
            render: (row) => (
                <StatusBadge
                    tone={row.status === 'posted' ? 'active' : 'error'}
                    label={row.status === 'posted' ? 'مرحَّل' : 'معكوس'}
                />
            ),
        },
        {
            key: 'actions',
            header: 'إجراءات',
            render: (row) => (
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => router.visit(`/receipts/${row.id}`)}
                    >
                        <Eye className="h-3.5 w-3.5" />
                        عرض
                    </Button>
                    {canPrint && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => router.visit(`/receipts/${row.id}/print`)}
                        >
                            <Printer className="h-3.5 w-3.5" />
                            طباعة
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AppShell title="إيصالات الإيداع" activeNavId="receipts">
            <Head title="إيصالات الإيداع" />
            <PageHeader
                title="إيصالات الإيداع"
                subtitle="تسجيل إيداعات الكفلاء النقدية في حساباتهم غير المخصصة"
                breadcrumb="الرئيسية / المالية / الإيصالات"
                action={
                    canCreate ? (
                        <Button type="button" variant="primary" onClick={() => setCreateOpen(true)}>
                            <Plus className="h-4 w-4" />
                            تسجيل إيداع جديد
                        </Button>
                    ) : null
                }
            />

            <div className="space-y-4">
                <Card className="theme-card p-4">
                    <form onSubmit={handleFilterSubmit} className="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
                        <div className="md:col-span-2">
                            <FormField label="بحث">
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="رقم الإيصال أو اسم الكفيل أو رمزه..."
                                />
                            </FormField>
                        </div>
                        <FormField label="الحالة">
                            <Select
                                value={status}
                                onChange={(e) => {
                                    setStatus(e.target.value);
                                    applyFilters(search.trim(), e.target.value);
                                }}
                                options={[
                                    { value: '', label: 'جميع الحالات' },
                                    { value: 'posted', label: 'مرحَّل' },
                                    { value: 'reversed', label: 'معكوس' },
                                ]}
                            />
                        </FormField>
                        <Button type="submit" variant="secondary">
                            <Search className="h-4 w-4" />
                            تصفية
                        </Button>
                    </form>
                </Card>

                <Card className="theme-card p-4 space-y-4">
                    {receipts.data.length === 0 ? (
                        <EmptyState
                            title="لا توجد إيصالات إيداع"
                            description="ابدأ بتسجيل إيداع نقدي لأحد الكفلاء المسجلين."
                        />
                    ) : (
                        <>
                            <DataTable
                                columns={columns}
                                data={receipts.data}
                                rowKey={(row) => String(row.id)}
                            />
                            <Pagination
                                page={receipts.current_page}
                                totalPages={receipts.last_page}
                                totalItems={receipts.total}
                                onPageChange={(page) =>
                                    router.get(
                                        '/receipts',
                                        {
                                            page,
                                            ...(filters.search ? { search: filters.search } : {}),
                                            ...(filters.status ? { status: filters.status } : {}),
                                        },
                                        { preserveState: true },
                                    )
                                }
                            />
                        </>
                    )}
                </Card>
            </div>

            <Dialog
                open={createOpen}
                onClose={() => setCreateOpen(false)}
                title="تسجيل إيداع كفيل"
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>
                            إلغاء
                        </Button>
                        <Button
                            type="submit"
                            form="create-deposit-form"
                            variant="primary"
                            disabled={form.processing}
                        >
                            {form.processing ? 'جارٍ التسجيل...' : 'حفظ الإيداع'}
                        </Button>
                    </div>
                }
            >
                <form id="create-deposit-form" onSubmit={handleCreateSubmit} className="space-y-4">
                    <FormField label="الكفيل" required error={form.errors.sponsor_id}>
                        <Select
                            value={form.data.sponsor_id}
                            onChange={(e) => form.setData('sponsor_id', e.target.value)}
                            options={sponsors.map((s) => ({
                                value: String(s.id),
                                label: `${s.full_name} (${s.sponsor_code})`,
                            }))}
                        />
                    </FormField>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <FormField label="وسيلة الدفع" required error={form.errors.payment_method_id}>
                            <Select
                                value={form.data.payment_method_id}
                                onChange={(e) => form.setData('payment_method_id', e.target.value)}
                                options={paymentMethods.map((m) => ({
                                    value: String(m.id),
                                    label: m.name,
                                }))}
                            />
                        </FormField>
                        <FormField label="تاريخ الدفع" required error={form.errors.payment_date}>
                            <Input
                                type="date"
                                dir="ltr"
                                className="font-numeral"
                                value={form.data.payment_date}
                                onChange={(e) => form.setData('payment_date', e.target.value)}
                            />
                        </FormField>
                    </div>
                    <FormField label="المبلغ" required error={form.errors.total_amount}>
                        <Input
                            dir="ltr"
                            className="font-numeral tabular-nums"
                            placeholder="0.00"
                            value={form.data.total_amount}
                            onChange={(e) => form.setData('total_amount', e.target.value)}
                        />
                    </FormField>
                    <FormField label="ملاحظات" error={form.errors.notes}>
                        <Textarea
                            rows={2}
                            value={form.data.notes}
                            onChange={(e) => form.setData('notes', e.target.value)}
                        />
                    </FormField>
                </form>
            </Dialog>
        </AppShell>
    );
}

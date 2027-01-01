import { useState, type FormEvent } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { Eye, Printer, Search } from 'lucide-react';
import {
    Button,
    Card,
    DataTable,
    EmptyState,
    FormField,
    Input,
    PageHeader,
    Pagination,
    Select,
    StatusBadge,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import type { SharedPageProps } from '@/types';
import type { PaginatedData } from '@/types/collections';

interface DisbursementListItem {
    id: number;
    disbursement_number: string;
    orphan_id: number;
    orphan: {
        id: number;
        orphan_code: string;
        full_name: string;
    } | null;
    guardian: {
        id: number;
        full_name: string;
        relationship: string;
        is_current: boolean;
    } | null;
    payment_method_name: string | null;
    disbursement_date: string | null;
    total_amount: string;
    status: 'posted' | 'reversed';
    reversed_disbursement_id: number | null;
    reversed_disbursement_number: string | null;
    reversal_disbursement_id: number | null;
    reversal_disbursement_number: string | null;
    created_by_name: string | null;
}

interface DisbursementsIndexProps {
    disbursements: PaginatedData<DisbursementListItem>;
    filters: {
        search: string;
        status: string;
        orphan_id: number | null;
    };
}

function getDisbursementBadge(row: Pick<DisbursementListItem, 'status' | 'reversed_disbursement_id'>) {
    if (row.reversed_disbursement_id !== null) {
        return { tone: 'warning' as const, label: 'قيد عكس مرحَّل' };
    }
    if (row.status === 'reversed') {
        return { tone: 'error' as const, label: 'معكوس' };
    }
    return { tone: 'active' as const, label: 'مرحَّل' };
}

export default function DisbursementsIndex({
    disbursements,
    filters,
}: DisbursementsIndexProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const permissions = auth.user?.permissions ?? [];
    const hasPerm = (p: string) => permissions.includes('*') || permissions.includes(p);

    const canPrint = hasPerm('disbursements.print');
    const canViewOrphans = hasPerm('orphans.view');

    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? '');

    const applyFilters = (nextSearch: string, nextStatus: string) => {
        router.get(
            '/disbursements',
            {
                ...(nextSearch ? { search: nextSearch } : {}),
                ...(nextStatus ? { status: nextStatus } : {}),
                ...(filters.orphan_id ? { orphan_id: filters.orphan_id } : {}),
            },
            { preserveState: true, replace: true },
        );
    };

    const handleFilterSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        applyFilters(search.trim(), status);
    };

    const columns: Column<DisbursementListItem>[] = [
        {
            key: 'number',
            header: 'رقم الصرف',
            render: (row) => (
                <button
                    type="button"
                    onClick={() => router.visit(`/disbursements/${row.id}`)}
                    className="font-numeral font-bold text-primary hover:underline cursor-pointer"
                    dir="ltr"
                >
                    {row.disbursement_number}
                </button>
            ),
        },
        {
            key: 'orphan',
            header: 'اليتيم',
            render: (row) => (
                <div className="space-y-0.5">
                    {canViewOrphans && row.orphan ? (
                        <button
                            type="button"
                            onClick={() => router.visit(`/orphans/${row.orphan!.id}`)}
                            className="font-semibold text-primary hover:underline cursor-pointer text-start"
                        >
                            {row.orphan.full_name}
                        </button>
                    ) : (
                        <p className="font-semibold text-foreground">{row.orphan?.full_name ?? '—'}</p>
                    )}
                    <p className="text-[11px] text-muted-foreground font-numeral" dir="ltr">
                        {row.orphan?.orphan_code ?? '—'}
                    </p>
                </div>
            ),
        },
        {
            key: 'guardian',
            header: 'المستلم (المسؤول)',
            render: (row) => row.guardian?.full_name ?? '—',
        },
        {
            key: 'date',
            header: 'تاريخ الصرف',
            render: (row) => (
                <span className="font-numeral text-xs tabular-nums" dir="ltr">
                    {row.disbursement_date ?? '—'}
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
            render: (row) => {
                const badge = getDisbursementBadge(row);
                return <StatusBadge tone={badge.tone} label={badge.label} />;
            },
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
                        onClick={() => router.visit(`/disbursements/${row.id}`)}
                    >
                        <Eye className="h-3.5 w-3.5" />
                        عرض
                    </Button>
                    {canPrint && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => router.visit(`/disbursements/${row.id}/print`)}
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
        <AppShell title="سجل الصرف" activeNavId="disbursements">
            <Head title="سجل الصرف" />
            <PageHeader
                title="سجل الصرف"
                subtitle="عمليات صرف مستحقات الأيتام من الرصيد المقيّد المتاح"
                breadcrumb="الرئيسية / الصرف"
            />

            <div className="space-y-4">
                <Card className="theme-card p-4">
                    <form
                        onSubmit={handleFilterSubmit}
                        className="flex flex-wrap items-end gap-3"
                    >
                        <div className="flex-1 min-w-[220px]">
                            <FormField label="بحث">
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="رقم الصرف أو اسم اليتيم أو رمزه..."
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
                    {disbursements.data.length === 0 ? (
                        <EmptyState
                            title="لا توجد عمليات صرف"
                            description="يمكن تسجيل صرف جديد من صفحة ملف اليتيم ضمن تبويب المستحقات والصرف."
                        />
                    ) : (
                        <>
                            <DataTable
                                columns={columns}
                                data={disbursements.data}
                                rowKey={(row) => String(row.id)}
                            />
                            <Pagination
                                page={disbursements.current_page}
                                totalPages={disbursements.last_page}
                                totalItems={disbursements.total}
                                onPageChange={(page) =>
                                    router.get(
                                        '/disbursements',
                                        {
                                            page,
                                            ...(search.trim() ? { search: search.trim() } : {}),
                                            ...(status ? { status } : {}),
                                            ...(filters.orphan_id ? { orphan_id: filters.orphan_id } : {}),
                                        },
                                        { preserveState: true },
                                    )
                                }
                            />
                        </>
                    )}
                </Card>
            </div>
        </AppShell>
    );
}

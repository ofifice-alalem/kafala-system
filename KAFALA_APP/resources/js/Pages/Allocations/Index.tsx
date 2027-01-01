import { useState, type FormEvent } from 'react';
import { Head, router } from '@inertiajs/react';
import { Eye, Plus, Search } from 'lucide-react';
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
import type { AllocationListItem, PaginatedData } from '@/types/collections';

interface AllocationsIndexProps {
    allocations: PaginatedData<AllocationListItem>;
    filters: {
        search: string;
        status: string;
        sponsor_id: number | null;
    };
    canCreate: boolean;
}

export default function AllocationsIndex({
    allocations,
    filters,
    canCreate,
}: AllocationsIndexProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? '');

    const applyFilters = (nextSearch: string, nextStatus: string) => {
        router.get(
            '/allocations',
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

    const columns: Column<AllocationListItem>[] = [
        {
            key: 'number',
            header: 'رقم التخصيص',
            render: (row) => (
                <button
                    type="button"
                    onClick={() => router.visit(`/allocations/${row.id}`)}
                    className="font-numeral font-bold text-primary hover:underline cursor-pointer"
                    dir="ltr"
                >
                    {row.allocation_number}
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
            key: 'total',
            header: 'الإجمالي',
            render: (row) => (
                <span className="font-numeral font-bold tabular-nums" dir="ltr">
                    {row.total_amount}
                </span>
            ),
        },
        {
            key: 'orphan_share',
            header: 'حصة الأيتام',
            render: (row) => (
                <span className="font-numeral tabular-nums" dir="ltr">
                    {row.orphan_share_total}
                </span>
            ),
        },
        {
            key: 'association_share',
            header: 'حصة الجمعية',
            render: (row) => (
                <span className="font-numeral tabular-nums" dir="ltr">
                    {row.association_share_total}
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
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => router.visit(`/allocations/${row.id}`)}
                >
                    <Eye className="h-3.5 w-3.5" />
                    عرض
                </Button>
            ),
        },
    ];

    return (
        <AppShell title="تخصيصات الكفالة" activeNavId="allocations">
            <Head title="تخصيصات الكفالة" />
            <PageHeader
                title="تخصيصات الكفالة"
                subtitle="تحويلات داخلية صريحة من رصيد الكفيل غير المخصص إلى أشهر الأيتام المؤهلة"
                breadcrumb="الرئيسية / المالية / التخصيصات"
                action={
                    canCreate ? (
                        <Button
                            type="button"
                            variant="primary"
                            onClick={() => router.visit('/allocations/create')}
                        >
                            <Plus className="h-4 w-4" />
                            تخصيص جديد
                        </Button>
                    ) : null
                }
            />

            <div className="space-y-4">
                <Card className="theme-card p-4">
                    <form
                        onSubmit={handleFilterSubmit}
                        className="grid grid-cols-1 md:grid-cols-4 gap-3 items-end"
                    >
                        <div className="md:col-span-2">
                            <FormField label="بحث">
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="رقم التخصيص أو اسم الكفيل أو رمزه..."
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
                    {allocations.data.length === 0 ? (
                        <EmptyState
                            title="لا توجد تخصيصات مسجلة"
                            description="اختر كفيلاً وقم بتخصيص رصيده المتاح إلى أشهر الأيتام المؤهلة."
                        />
                    ) : (
                        <>
                            <DataTable
                                columns={columns}
                                data={allocations.data}
                                rowKey={(row) => String(row.id)}
                            />
                            <Pagination
                                page={allocations.current_page}
                                totalPages={allocations.last_page}
                                totalItems={allocations.total}
                                onPageChange={(page) =>
                                    router.get(
                                        '/allocations',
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
        </AppShell>
    );
}

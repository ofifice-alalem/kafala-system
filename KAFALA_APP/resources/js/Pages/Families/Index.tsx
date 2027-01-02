import { useState, type FormEvent } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { Eye, Plus, Search } from 'lucide-react';
import {
    Button,
    Card,
    DataTable,
    EmptyState,
    Input,
    PageHeader,
    Pagination,
    Select,
    StatusBadge,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import type { SharedPageProps } from '@/types';
import type { FamilyListItem, Paginated } from '@/types/families-orphans';

interface FamiliesIndexProps {
    families: Paginated<FamilyListItem>;
    filters: {
        search: string;
        status: string;
    };
}

export default function FamiliesIndex({ families, filters }: FamiliesIndexProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const permissions = auth.user?.permissions ?? [];
    const canCreate = permissions.includes('*') || permissions.includes('families.create');

    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? '');

    const handleSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get('/families', { search, status }, { preserveState: true, replace: true });
    };

    const columns: Column<FamilyListItem>[] = [
        { key: 'code', header: 'الرمز', render: (row) => <span className="font-numeral font-bold" dir="ltr">{row.family_code}</span> },
        { key: 'family_name', header: 'الأسرة', render: (row) => (
            <div className="space-y-0.5">
                <p className="font-bold text-foreground">{row.family_name}</p>
                {row.family_book_number && (
                    <p className="text-[11px] text-muted-foreground font-numeral" dir="ltr">{row.family_book_number}</p>
                )}
            </div>
        ) },
        { key: 'orphan_type', header: 'نوع اليتم', render: (row) => (
            row.orphan_type === 'both_parents_deceased' ? 'يتيم الأبوين' : 'يتيم الأب'
        ) },
        { key: 'phone', header: 'الهاتف', render: (row) => <span className="font-numeral" dir="ltr">{row.primary_phone ?? '—'}</span> },
        { key: 'area', header: 'المنطقة', render: (row) => row.area ?? '—' },
        { key: 'orphans_count', header: 'الأيتام', render: (row) => <span className="font-numeral">{row.orphans_count}</span> },
        { key: 'status', header: 'الحالة', render: (row) => (
            <StatusBadge
                tone={row.status === 'active' ? 'active' : 'warning'}
                label={row.status === 'active' ? 'نشطة' : 'منتهية الاستفادة'}
            />
        ) },
        { key: 'actions', header: 'إجراءات', render: (row) => (
            <Button type="button" variant="outline" size="sm" onClick={() => router.visit(`/families/${row.id}`)}>
                <Eye className="h-3.5 w-3.5" />
                عرض
            </Button>
        ) },
    ];

    return (
        <AppShell title="الأسر" activeNavId="families">
            <Head title="الأسر" />
            <PageHeader
                title="إدارة الأسر"
                subtitle="سجل الأسر والأبناء المستقلين مع البحث المتعدد."
                breadcrumb="الرئيسية / الأسر"
                action={canCreate ? (
                    <Button type="button" variant="primary" onClick={() => router.visit('/families/create')}>
                        <Plus className="h-4 w-4" />
                        أسرة جديدة
                    </Button>
                ) : undefined}
            />

            <Card className="theme-card p-5 space-y-5">
                <form onSubmit={handleSearch} className="grid grid-cols-1 sm:grid-cols-4 gap-3 items-center">
                    <div className="relative sm:col-span-2">
                        <Search className="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="بحث بالاسم، الأب المتوفى، رقم العائلة، الهاتف، المنطقة..."
                            className="ps-9"
                        />
                    </div>
                    <Select
                        value={status}
                        onChange={(e) => setStatus(e.target.value)}
                        options={[
                            { value: '', label: 'جميع الحالات' },
                            { value: 'active', label: 'نشطة' },
                            { value: 'benefit_ended', label: 'منتهية الاستفادة' },
                        ]}
                    />
                    <Button type="submit" variant="secondary">بحث</Button>
                </form>

                {families.data.length === 0 ? (
                    <EmptyState
                        title="لا توجد أسر مطابقة"
                        description="جرّب تعديل معايير البحث أو سجّل أسرة جديدة."
                    />
                ) : (
                    <>
                        <DataTable columns={columns} data={families.data} rowKey={(row) => String(row.id)} />
                        <Pagination
                            page={families.current_page}
                            totalPages={families.last_page}
                            totalItems={families.total}
                            onPageChange={(page) => router.get('/families', { search, status, page }, { preserveState: true })}
                        />
                    </>
                )}
            </Card>
        </AppShell>
    );
}

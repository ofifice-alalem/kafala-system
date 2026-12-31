import { useState, type FormEvent } from 'react';
import { Head, router } from '@inertiajs/react';
import { Eye, Filter, Search } from 'lucide-react';
import {
    Button,
    Card,
    DataTable,
    Drawer,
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
import type { OrphanListItem, Paginated } from '@/types/families-orphans';

interface OrphansIndexProps {
    orphans: Paginated<OrphanListItem>;
    filters: {
        search: string;
        benefit_status: string;
        sponsorship_status: string;
        orphan_type: string;
        gender: string;
    };
}

export default function OrphansIndex({ orphans, filters }: OrphansIndexProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [filterOpen, setFilterOpen] = useState(false);
    const [benefitStatus, setBenefitStatus] = useState(filters.benefit_status ?? '');
    const [sponsorshipStatus, setSponsorshipStatus] = useState(filters.sponsorship_status ?? '');
    const [orphanType, setOrphanType] = useState(filters.orphan_type ?? '');
    const [gender, setGender] = useState(filters.gender ?? '');

    const visitWithFilters = (overrides: Record<string, string | number> = {}) => {
        router.get(
            '/orphans',
            {
                search,
                benefit_status: benefitStatus,
                sponsorship_status: sponsorshipStatus,
                orphan_type: orphanType,
                gender,
                ...overrides,
            },
            { preserveState: true, replace: true },
        );
    };

    const handleSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        visitWithFilters({ page: 1 });
    };

    const handleResetFilters = () => {
        setBenefitStatus('');
        setSponsorshipStatus('');
        setOrphanType('');
        setGender('');
        setFilterOpen(false);
        router.get('/orphans', { search }, { preserveState: true, replace: true });
    };

    const handleApplyFilters = () => {
        setFilterOpen(false);
        visitWithFilters({ page: 1 });
    };

    const columns: Column<OrphanListItem>[] = [
        { key: 'code', header: 'الرمز', render: (row) => <span className="font-numeral font-bold" dir="ltr">{row.orphan_code}</span> },
        { key: 'full_name', header: 'الاسم', render: (row) => (
            <div className="space-y-0.5">
                <p className="font-bold text-foreground">{row.full_name}</p>
                <p className="text-[11px] text-muted-foreground">{row.family?.family_name ?? '—'}</p>
            </div>
        ) },
        { key: 'age', header: 'العمر', render: (row) => <span className="font-numeral">{row.age ?? '—'}</span> },
        { key: 'guardian', header: 'المسؤول الحالي', render: (row) => row.current_guardian?.full_name ?? '—' },
        { key: 'area', header: 'المنطقة', render: (row) => row.family?.area ?? '—' },
        { key: 'benefit', header: 'الاستفادة', render: (row) => (
            <StatusBadge
                tone={row.benefit_status === 'active' ? 'active' : row.benefit_status === 'paused' ? 'warning' : 'error'}
                label={row.benefit_status === 'active' ? 'نشط' : row.benefit_status === 'paused' ? 'موقوف' : 'منتهٍ'}
            />
        ) },
        { key: 'actions', header: 'إجراءات', render: (row) => (
            <Button type="button" variant="outline" size="sm" onClick={() => router.visit(`/orphans/${row.id}`)}>
                <Eye className="h-3.5 w-3.5" />
                الملف
            </Button>
        ) },
    ];

    return (
        <AppShell title="الأيتام" activeNavId="orphans">
            <Head title="الأيتام" />
            <PageHeader
                title="سجل الأيتام"
                subtitle="بحث شامل ببيانات اليتيم والأسرة والمسؤول الحالي."
                breadcrumb="الرئيسية / الأيتام"
                action={
                    <Button type="button" variant="outline" onClick={() => setFilterOpen(true)}>
                        <Filter className="h-4 w-4" />
                        تصفية متقدمة
                    </Button>
                }
            />

            <Card className="theme-card p-5 space-y-5">
                <form onSubmit={handleSearch} className="flex flex-wrap items-center gap-3">
                    <div className="relative flex-1 min-w-[240px] max-w-lg">
                        <Search className="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="بحث بالاسم، الرمز، الرقم الوطني، ر.م، الأب المتوفى، الأم، الهاتف، المسؤول..."
                            className="ps-9"
                        />
                    </div>
                    <Button type="submit" variant="secondary">بحث</Button>
                </form>

                {orphans.data.length === 0 ? (
                    <EmptyState
                        title="لا توجد نتائج مطابقة"
                        description="جرّب تغيير عبارة البحث أو إزالة الفلاتر."
                    />
                ) : (
                    <>
                        <DataTable columns={columns} data={orphans.data} rowKey={(row) => String(row.id)} />
                        <Pagination
                            page={orphans.current_page}
                            totalPages={orphans.last_page}
                            totalItems={orphans.total}
                            onPageChange={(page) => visitWithFilters({ page })}
                        />
                    </>
                )}
            </Card>

            <Drawer
                open={filterOpen}
                onClose={() => setFilterOpen(false)}
                title="تصفية الأيتام"
                description="حدّد معايير التصفية المطلوبة."
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={handleResetFilters}>إعادة ضبط</Button>
                        <Button type="button" variant="primary" onClick={handleApplyFilters}>تطبيق</Button>
                    </div>
                }
            >
                <div className="space-y-4">
                    <FormField label="حالة الاستفادة">
                        <Select
                            value={benefitStatus}
                            onChange={(e) => setBenefitStatus(e.target.value)}
                            options={[
                                { value: '', label: 'الكل' },
                                { value: 'active', label: 'نشط' },
                                { value: 'paused', label: 'موقوف' },
                                { value: 'terminated', label: 'منتهٍ' },
                            ]}
                        />
                    </FormField>
                    <FormField label="حالة الكفالة">
                        <Select
                            value={sponsorshipStatus}
                            onChange={(e) => setSponsorshipStatus(e.target.value)}
                            options={[
                                { value: '', label: 'الكل' },
                                { value: 'sponsored', label: 'مكفول' },
                                { value: 'unsponsored', label: 'غير مكفول' },
                                { value: 'paused', label: 'موقوف' },
                                { value: 'ended', label: 'منتهٍ' },
                            ]}
                        />
                    </FormField>
                    <FormField label="نوع اليتم">
                        <Select
                            value={orphanType}
                            onChange={(e) => setOrphanType(e.target.value)}
                            options={[
                                { value: '', label: 'الكل' },
                                { value: 'father_deceased', label: 'يتيم الأب' },
                                { value: 'both_parents_deceased', label: 'يتيم الأبوين' },
                            ]}
                        />
                    </FormField>
                    <FormField label="الجنس">
                        <Select
                            value={gender}
                            onChange={(e) => setGender(e.target.value)}
                            options={[
                                { value: '', label: 'الكل' },
                                { value: 'male', label: 'ذكر' },
                                { value: 'female', label: 'أنثى' },
                            ]}
                        />
                    </FormField>
                </div>
            </Drawer>
        </AppShell>
    );
}

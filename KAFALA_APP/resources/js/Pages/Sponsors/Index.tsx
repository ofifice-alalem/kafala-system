import { useState, type FormEvent } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Eye, Plus, Search } from 'lucide-react';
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
import { formatDecimal } from '@/lib/format';
import type { SharedPageProps } from '@/types';
import type { Paginated } from '@/types/families-orphans';
import type { SponsorListItem, SponsorStatus, SponsorType } from '@/types/sponsors';

interface SponsorsIndexProps {
    sponsors: Paginated<SponsorListItem>;
    canViewAccount?: boolean;
    filters: {
        search: string;
        sponsor_type: string;
        status: string;
        sort?: string;
    };
}

const SPONSOR_TYPE_LABELS: Record<SponsorType, string> = {
    individual: 'فرد',
    organization: 'مؤسسة',
    group: 'مجموعة',
};

export default function SponsorsIndex({
    sponsors,
    canViewAccount = false,
    filters,
}: SponsorsIndexProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const permissions = auth.user?.permissions ?? [];
    const canCreate = permissions.includes('*') || permissions.includes('sponsors.create');

    const [search, setSearch] = useState(filters.search ?? '');
    const [sponsorType, setSponsorType] = useState(filters.sponsor_type ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [sort, setSort] = useState(filters.sort ?? '');
    const [createOpen, setCreateOpen] = useState(false);

    const form = useForm({
        full_name: '',
        sponsor_type: 'individual' as SponsorType,
        national_id: '',
        phone: '',
        secondary_phone: '',
        email: '',
        address: '',
        status: 'active' as SponsorStatus,
        notes: '',
    });

    const handleSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/sponsors',
            { search, sponsor_type: sponsorType, status, sort },
            { preserveState: true, replace: true },
        );
    };

    const handleCreate = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.transform((data) => ({
            full_name: data.full_name,
            sponsor_type: data.sponsor_type,
            national_id: data.national_id || null,
            phone: data.phone || null,
            secondary_phone: data.secondary_phone || null,
            email: data.email || null,
            address: data.address || null,
            status: data.status,
            notes: data.notes || null,
        }));

        form.post('/sponsors', {
            preserveScroll: true,
            onSuccess: () => {
                setCreateOpen(false);
                form.reset();
            },
        });
    };

    const columns: Column<SponsorListItem>[] = [
        { key: 'code', header: 'الرمز', render: (row) => <span className="font-numeral font-bold" dir="ltr">{row.sponsor_code}</span> },
        {
            key: 'full_name',
            header: 'الكفيل',
            render: (row) => (
                <div className="space-y-0.5">
                    <p className="font-bold text-foreground">{row.full_name}</p>
                    {row.national_id && (
                        <p className="text-[11px] text-muted-foreground font-numeral" dir="ltr">{row.national_id}</p>
                    )}
                </div>
            ),
        },
        { key: 'sponsor_type', header: 'النوع', render: (row) => SPONSOR_TYPE_LABELS[row.sponsor_type] },
        { key: 'phone', header: 'الهاتف', render: (row) => <span className="font-numeral" dir="ltr">{row.phone ?? '—'}</span> },
        ...(canViewAccount
            ? [
                  {
                      key: 'available_to_spend',
                      header: 'الرصيد المتاح للتخصيص',
                      render: (row: SponsorListItem) => {
                          const val = row.available_to_spend ?? '0.00';
                          const hasBalance = Number(val) > 0;
                          return (
                              <span
                                  dir="ltr"
                                  className={
                                      hasBalance
                                          ? 'font-numeral font-bold text-status-warning'
                                          : 'font-numeral text-muted-foreground'
                                  }
                              >
                                  {formatDecimal(val, true)}
                              </span>
                          );
                      },
                  },
              ]
            : []),
        {
            key: 'status',
            header: 'الحالة',
            render: (row) => (
                <StatusBadge
                    tone={row.status === 'active' ? 'active' : 'warning'}
                    label={row.status === 'active' ? 'نشط' : 'غير نشط'}
                />
            ),
        },
        {
            key: 'actions',
            header: 'إجراءات',
            render: (row) => (
                <Button type="button" variant="outline" size="sm" onClick={() => router.visit(`/sponsors/${row.id}`)}>
                    <Eye className="h-3.5 w-3.5" />
                    عرض
                </Button>
            ),
        },
    ];

    return (
        <AppShell title="الكفلاء" activeNavId="sponsors">
            <Head title="الكفلاء" />
            <PageHeader
                title="إدارة الكفلاء"
                subtitle="ملفات الكفلاء المستقلة مع البحث المتعدد والتصفية."
                breadcrumb="الرئيسية / الكفلاء"
                action={
                    canCreate ? (
                        <Button type="button" variant="primary" onClick={() => setCreateOpen(true)}>
                            <Plus className="h-4 w-4" />
                            كفيل جديد
                        </Button>
                    ) : undefined
                }
            />

            <Card className="theme-card p-5 space-y-5">
                <form
                    onSubmit={handleSearch}
                    className={`grid grid-cols-1 gap-3 items-center ${
                        canViewAccount ? 'sm:grid-cols-6' : 'sm:grid-cols-5'
                    }`}
                >
                    <div className="relative sm:col-span-2">
                        <Search className="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="بحث بالاسم، الرمز، البطاقة، الهاتف، البريد..."
                            className="ps-9"
                        />
                    </div>
                    <Select
                        value={sponsorType}
                        onChange={(e) => setSponsorType(e.target.value)}
                        options={[
                            { value: '', label: 'جميع الأنواع' },
                            { value: 'individual', label: 'فرد' },
                            { value: 'organization', label: 'مؤسسة' },
                            { value: 'group', label: 'مجموعة' },
                        ]}
                    />
                    <Select
                        value={status}
                        onChange={(e) => setStatus(e.target.value)}
                        options={[
                            { value: '', label: 'جميع الحالات' },
                            { value: 'active', label: 'نشط' },
                            { value: 'inactive', label: 'غير نشط' },
                        ]}
                    />
                    {canViewAccount && (
                        <Select
                            aria-label="الترتيب"
                            value={sort}
                            onChange={(e) => setSort(e.target.value)}
                            options={[
                                { value: '', label: 'الأحدث' },
                                { value: 'balance_desc', label: 'الأعلى رصيداً' },
                                { value: 'balance_asc', label: 'الأقل رصيداً' },
                            ]}
                        />
                    )}
                    <Button type="submit" variant="secondary">بحث</Button>
                </form>

                {sponsors.data.length === 0 ? (
                    <EmptyState
                        title="لا يوجد كفلاء مطابقون"
                        description="جرّب تعديل معايير البحث أو سجّل كفيلاً جديداً."
                    />
                ) : (
                    <>
                        <DataTable columns={columns} data={sponsors.data} rowKey={(row) => String(row.id)} />
                        <Pagination
                            page={sponsors.current_page}
                            totalPages={sponsors.last_page}
                            totalItems={sponsors.total}
                            onPageChange={(page) =>
                                router.get(
                                    '/sponsors',
                                    { search, sponsor_type: sponsorType, status, sort, page },
                                    { preserveState: true },
                                )
                            }
                        />
                    </>
                )}
            </Card>

            <Dialog
                open={createOpen}
                onClose={() => setCreateOpen(false)}
                title="تسجيل كفيل جديد"
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>إلغاء</Button>
                        <Button type="submit" form="create-sponsor-form" variant="primary" disabled={form.processing}>
                            {form.processing ? 'جارٍ الحفظ...' : 'حفظ الكفيل'}
                        </Button>
                    </div>
                }
            >
                <form id="create-sponsor-form" onSubmit={handleCreate} className="space-y-4">
                    <FormField label="الاسم الكامل / الجهة" required error={form.errors.full_name}>
                        <Input value={form.data.full_name} onChange={(e) => form.setData('full_name', e.target.value)} />
                    </FormField>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <FormField label="نوع الكفيل" required error={form.errors.sponsor_type}>
                            <Select
                                value={form.data.sponsor_type}
                                onChange={(e) => form.setData('sponsor_type', e.target.value as SponsorType)}
                                options={[
                                    { value: 'individual', label: 'فرد' },
                                    { value: 'organization', label: 'مؤسسة' },
                                    { value: 'group', label: 'مجموعة' },
                                ]}
                            />
                        </FormField>
                        <FormField label="الحالة" error={form.errors.status}>
                            <Select
                                value={form.data.status}
                                onChange={(e) => form.setData('status', e.target.value as SponsorStatus)}
                                options={[
                                    { value: 'active', label: 'نشط' },
                                    { value: 'inactive', label: 'غير نشط' },
                                ]}
                            />
                        </FormField>
                        <FormField label="رقم البطاقة / الهوية" error={form.errors.national_id}>
                            <Input className="font-numeral" value={form.data.national_id} onChange={(e) => form.setData('national_id', e.target.value)} />
                        </FormField>
                        <FormField label="الهاتف الأساسي" error={form.errors.phone}>
                            <Input className="font-numeral" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} />
                        </FormField>
                        <FormField label="الهاتف البديل" error={form.errors.secondary_phone}>
                            <Input className="font-numeral" value={form.data.secondary_phone} onChange={(e) => form.setData('secondary_phone', e.target.value)} />
                        </FormField>
                        <FormField label="البريد الإلكتروني" error={form.errors.email}>
                            <Input type="email" dir="ltr" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                        </FormField>
                    </div>
                    <FormField label="العنوان" error={form.errors.address}>
                        <Input value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} />
                    </FormField>
                    <FormField label="ملاحظات" error={form.errors.notes}>
                        <Textarea value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} rows={2} />
                    </FormField>
                </form>
            </Dialog>
        </AppShell>
    );
}

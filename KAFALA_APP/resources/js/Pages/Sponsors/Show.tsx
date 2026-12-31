import { useState, type FormEvent } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ArrowRight, Pencil } from 'lucide-react';
import {
    Button,
    Card,
    DataTable,
    Dialog,
    EmptyState,
    FormField,
    Input,
    PageHeader,
    Select,
    StatusBadge,
    Textarea,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import type { SharedPageProps } from '@/types';
import type { SponsorDetail, SponsorStatus, SponsorType } from '@/types/sponsors';
import type { SponsorSponsorshipRow } from '@/types/sponsorships';

interface SponsorsShowProps {
    sponsor: SponsorDetail;
}

const SPONSOR_TYPE_LABELS: Record<SponsorType, string> = {
    individual: 'فرد',
    organization: 'مؤسسة',
    group: 'مجموعة',
};

export default function SponsorsShow({ sponsor }: SponsorsShowProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const permissions = auth.user?.permissions ?? [];
    const canUpdate = permissions.includes('*') || permissions.includes('sponsors.update');

    const [editOpen, setEditOpen] = useState(false);

    const form = useForm({
        full_name: sponsor.full_name,
        sponsor_type: sponsor.sponsor_type,
        national_id: sponsor.national_id ?? '',
        phone: sponsor.phone ?? '',
        secondary_phone: sponsor.secondary_phone ?? '',
        email: sponsor.email ?? '',
        address: sponsor.address ?? '',
        status: sponsor.status,
        notes: sponsor.notes ?? '',
    });

    const handleUpdate = (event: FormEvent<HTMLFormElement>) => {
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

        form.patch(`/sponsors/${sponsor.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditOpen(false),
        });
    };

    const sponsorshipColumns: Column<SponsorSponsorshipRow>[] = [
        { key: 'orphan', header: 'اليتيم', render: (row) => <span className="font-bold">{row.orphan_name ?? '—'}</span> },
        { key: 'rate', header: 'القيمة', render: (row) => <span className="font-numeral" dir="ltr">{row.rate_total ?? '—'}</span> },
        { key: 'period', header: 'الفترة', render: (row) => <span className="font-numeral text-xs" dir="ltr">{row.start_date ?? '—'} → {row.end_date ?? 'مفتوح'}</span> },
        {
            key: 'status',
            header: 'الحالة',
            render: (row) => (
                <StatusBadge
                    tone={row.status === 'active' ? 'active' : row.status === 'paused' ? 'warning' : 'error'}
                    label={row.status === 'active' ? 'نشطة' : row.status === 'paused' ? 'موقوفة' : 'منتهية'}
                />
            ),
        },
    ];

    return (
        <AppShell title={sponsor.full_name} activeNavId="sponsors">
            <Head title={sponsor.full_name} />
            <PageHeader
                title={sponsor.full_name}
                subtitle={`رمز الكفيل: ${sponsor.sponsor_code}`}
                breadcrumb="الرئيسية / الكفلاء / الملف"
                action={
                    <div className="flex flex-wrap gap-2">
                        <Button type="button" variant="outline" onClick={() => router.visit('/sponsors')}>
                            <ArrowRight className="h-4 w-4" />
                            العودة
                        </Button>
                        {canUpdate && (
                            <Button type="button" variant="primary" onClick={() => setEditOpen(true)}>
                                <Pencil className="h-4 w-4" />
                                تعديل البيانات
                            </Button>
                        )}
                    </div>
                }
            />

            <div className="space-y-6">
                <Card className="theme-card p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 text-sm">
                    <div>
                        <p className="text-xs text-muted-foreground">رمز الكفيل</p>
                        <p className="font-numeral font-bold mt-1" dir="ltr">{sponsor.sponsor_code}</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">النوع</p>
                        <p className="font-bold mt-1">{SPONSOR_TYPE_LABELS[sponsor.sponsor_type]}</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">رقم البطاقة / الهوية</p>
                        <p className="font-numeral mt-1" dir="ltr">{sponsor.national_id ?? '—'}</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">الحالة</p>
                        <div className="mt-1">
                            <StatusBadge
                                tone={sponsor.status === 'active' ? 'active' : 'warning'}
                                label={sponsor.status === 'active' ? 'نشط' : 'غير نشط'}
                            />
                        </div>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">الهاتف الأساسي</p>
                        <p className="font-numeral mt-1" dir="ltr">{sponsor.phone ?? '—'}</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">الهاتف البديل</p>
                        <p className="font-numeral mt-1" dir="ltr">{sponsor.secondary_phone ?? '—'}</p>
                    </div>
                    <div className="sm:col-span-2">
                        <p className="text-xs text-muted-foreground">البريد الإلكتروني</p>
                        <p className="mt-1" dir="ltr">{sponsor.email ?? '—'}</p>
                    </div>
                    <div className="sm:col-span-2 lg:col-span-4 pt-4 border-t border-border">
                        <p className="text-xs text-muted-foreground">العنوان</p>
                        <p className="mt-1">{sponsor.address ?? '—'}</p>
                    </div>
                    <div className="sm:col-span-2 lg:col-span-4">
                        <p className="text-xs text-muted-foreground">ملاحظات</p>
                        <p className="mt-1 text-foreground">{sponsor.notes ?? 'لا توجد ملاحظات'}</p>
                    </div>
                </Card>

                <Card className="theme-card p-6 space-y-4">
                    <h2 className="text-base font-bold text-foreground">عقود الكفالة ({sponsor.sponsorships.length})</h2>
                    {sponsor.sponsorships.length === 0 ? (
                        <EmptyState
                            title="لا توجد عقود كفالة مرتبطة"
                            description="أضف عقد كفالة جديداً من صفحة الكفالات."
                        />
                    ) : (
                        <DataTable columns={sponsorshipColumns} data={sponsor.sponsorships} rowKey={(row) => String(row.id)} />
                    )}
                </Card>
            </div>

            <Dialog
                open={editOpen}
                onClose={() => setEditOpen(false)}
                title="تعديل بيانات الكفيل"
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setEditOpen(false)}>إلغاء</Button>
                        <Button type="submit" form="edit-sponsor-form" variant="primary" disabled={form.processing}>
                            {form.processing ? 'جارٍ الحفظ...' : 'حفظ التعديلات'}
                        </Button>
                    </div>
                }
            >
                <form id="edit-sponsor-form" onSubmit={handleUpdate} className="space-y-4">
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

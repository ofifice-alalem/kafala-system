import { useState, type FormEvent } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Pencil, Plus, XCircle } from 'lucide-react';
import {
    Button,
    Card,
    DataTable,
    DatePicker,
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
import type { Paginated } from '@/types/families-orphans';
import type { AgeBracketOption, SponsorshipRateItem } from '@/types/rates';

interface SponsorshipRatesIndexProps {
    rates: Paginated<SponsorshipRateItem>;
    ageBrackets: AgeBracketOption[];
    filters: {
        age_bracket_id: string;
        approval_status: string;
    };
}

export default function SponsorshipRatesIndex({
    rates,
    ageBrackets,
    filters,
}: SponsorshipRatesIndexProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const permissions = auth.user?.permissions ?? [];
    const currentUserId = auth.user?.id ?? null;

    const canManage = permissions.includes('*') || permissions.includes('rates.manage');
    const canApprovePerm = permissions.includes('*') || permissions.includes('rates.approve');

    const [bracketFilter, setBracketFilter] = useState(filters.age_bracket_id ?? '');
    const [statusFilter, setStatusFilter] = useState(filters.approval_status ?? '');
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<SponsorshipRateItem | null>(null);
    const [cancellingRate, setCancellingRate] = useState<SponsorshipRateItem | null>(null);
    const cancelForm = useForm({ cancel_reason: '' });

    const form = useForm({
        age_bracket_id: ageBrackets[0] ? String(ageBrackets[0].id) : '',
        total_amount: '',
        orphan_share: '',
        association_share: '',
        effective_from: new Date().toISOString().slice(0, 10),
        notes: '',
    });

    const openCreate = () => {
        setEditing(null);
        form.setData({
            age_bracket_id: ageBrackets[0] ? String(ageBrackets[0].id) : '',
            total_amount: '',
            orphan_share: '',
            association_share: '',
            effective_from: new Date().toISOString().slice(0, 10),
            notes: '',
        });
        form.clearErrors();
        setDialogOpen(true);
    };

    const openEdit = (rate: SponsorshipRateItem) => {
        setEditing(rate);
        form.setData({
            age_bracket_id: String(rate.age_bracket_id),
            total_amount: rate.total_amount,
            orphan_share: rate.orphan_share,
            association_share: rate.association_share,
            effective_from: rate.effective_from ?? '',
            notes: rate.notes ?? '',
        });
        form.clearErrors();
        setDialogOpen(true);
    };

    const handleFilter = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/sponsorship-rates',
            { age_bracket_id: bracketFilter, approval_status: statusFilter },
            { preserveState: true, replace: true },
        );
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.transform((data) => ({
            age_bracket_id: Number(data.age_bracket_id),
            total_amount: data.total_amount,
            orphan_share: data.orphan_share,
            association_share: data.association_share,
            effective_from: data.effective_from,
            notes: data.notes || null,
        }));

        const options = {
            preserveScroll: true,
            onSuccess: () => setDialogOpen(false),
        };

        if (editing) {
            form.patch(`/sponsorship-rates/${editing.id}`, options);
        } else {
            form.post('/sponsorship-rates', options);
        }
    };

    const handleApprove = (rate: SponsorshipRateItem) => {
        router.post(`/sponsorship-rates/${rate.id}/approve`, {}, { preserveScroll: true });
    };

    const canApproveRow = (rate: SponsorshipRateItem): boolean => {
        if (!canApprovePerm || rate.is_approved || rate.is_cancelled || currentUserId === null) {
            return false;
        }
        return rate.created_by !== currentUserId && rate.last_modified_by !== currentUserId;
    };

    const canCancelRow = (rate: SponsorshipRateItem): boolean => {
        return (canApprovePerm || canManage) && !rate.is_approved && !rate.is_cancelled;
    };

    const isRateCreator = (rate: SponsorshipRateItem): boolean => {
        return currentUserId !== null && rate.created_by === currentUserId;
    };

    const handleCancelSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!cancellingRate) return;
        cancelForm.post(`/sponsorship-rates/${cancellingRate.id}/cancel`, {
            preserveScroll: true,
            onSuccess: () => {
                setCancellingRate(null);
                cancelForm.reset();
            },
        });
    };

    const columns: Column<SponsorshipRateItem>[] = [
        { key: 'bracket', header: 'الفئة العمرية', render: (row) => <span className="font-bold">{row.age_bracket?.name ?? '—'}</span> },
        { key: 'total', header: 'الإجمالي', render: (row) => <span className="font-numeral font-bold" dir="ltr">{row.total_amount}</span> },
        { key: 'orphan', header: 'حصة اليتيم', render: (row) => <span className="font-numeral" dir="ltr">{row.orphan_share}</span> },
        { key: 'assoc', header: 'حصة الجمعية', render: (row) => <span className="font-numeral" dir="ltr">{row.association_share}</span> },
        {
            key: 'effective',
            header: 'فترة السريان',
            render: (row) => (
                <span className="font-numeral text-xs" dir="ltr">
                    {row.effective_from ?? '—'} → {row.effective_to ?? 'مستمر'}
                </span>
            ),
        },
        {
            key: 'status',
            header: 'الاعتماد',
            render: (row) => {
                if (row.is_cancelled) {
                    return (
                        <div className="space-y-0.5">
                            <StatusBadge
                                tone="error"
                                label={row.superseded_by_rate_id ? 'ملغاة (مستبدلة)' : 'ملغاة'}
                            />
                            {row.cancel_reason && (
                                <p className="text-[11px] text-muted-foreground max-w-[180px] truncate" title={row.cancel_reason}>
                                    {row.cancel_reason}
                                </p>
                            )}
                        </div>
                    );
                }

                return (
                    <StatusBadge
                        tone={row.is_approved ? 'active' : 'warning'}
                        label={row.is_approved ? 'معتمدة' : 'بانتظار الاعتماد'}
                    />
                );
            },
        },
        {
            key: 'actors',
            header: 'المنشئ / المعتمِد',
            render: (row) => (
                <div className="text-xs text-muted-foreground space-y-0.5">
                    <p>المنشئ: {row.creator_name ?? '—'}</p>
                    <p>المعتمِد: {row.approver_name ?? '—'}</p>
                    {row.is_cancelled && row.cancelled_by_name && (
                        <p>الإلغاء: {row.cancelled_by_name}</p>
                    )}
                </div>
            ),
        },
        {
            key: 'actions',
            header: 'إجراءات',
            render: (row) => (
                <div className="flex flex-wrap gap-2">
                    {canManage && !row.is_approved && !row.is_cancelled && (
                        <Button type="button" variant="outline" size="sm" onClick={() => openEdit(row)}>
                            <Pencil className="h-3.5 w-3.5" />
                            تعديل
                        </Button>
                    )}
                    {canApproveRow(row) && (
                        <Button type="button" variant="primary" size="sm" onClick={() => handleApprove(row)}>
                            <CheckCircle2 className="h-3.5 w-3.5" />
                            اعتماد
                        </Button>
                    )}
                    {canCancelRow(row) && (
                        <Button
                            type="button"
                            variant="destructive"
                            size="sm"
                            onClick={() => {
                                cancelForm.reset();
                                setCancellingRate(row);
                            }}
                        >
                            <XCircle className="h-3.5 w-3.5" />
                            {isRateCreator(row) ? 'إلغاء' : 'رفض'}
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AppShell title="التسعيرات" activeNavId="sponsorship-rates">
            <Head title="التسعيرات" />
            <PageHeader
                title="تسعيرات الكفالة"
                subtitle="إدارة الإصدارات المؤرّخة وفصل حصة اليتيم عن حصة الجمعية مع اعتماد منفصل المهام."
                breadcrumb="الرئيسية / التسعيرات"
                action={
                    canManage ? (
                        <Button type="button" variant="primary" onClick={openCreate} disabled={ageBrackets.length === 0}>
                            <Plus className="h-4 w-4" />
                            إصدار تسعيرة جديدة
                        </Button>
                    ) : undefined
                }
            />

            <Card className="theme-card p-5 space-y-5">
                <form onSubmit={handleFilter} className="grid grid-cols-1 sm:grid-cols-3 gap-3 items-center">
                    <Select
                        value={bracketFilter}
                        onChange={(e) => setBracketFilter(e.target.value)}
                        options={[
                            { value: '', label: 'جميع الفئات العمرية' },
                            ...ageBrackets.map((b) => ({ value: String(b.id), label: b.name })),
                        ]}
                    />
                    <Select
                        value={statusFilter}
                        onChange={(e) => setStatusFilter(e.target.value)}
                        options={[
                            { value: '', label: 'جميع الحالات' },
                            { value: 'approved', label: 'معتمدة' },
                            { value: 'pending', label: 'بانتظار الاعتماد' },
                            { value: 'cancelled', label: 'ملغاة' },
                        ]}
                    />
                    <Button type="submit" variant="secondary">تطبيق التصفية</Button>
                </form>

                {rates.data.length === 0 ? (
                    <EmptyState
                        title="لا توجد تسعيرات مطابقة"
                        description="أضف مسودة تسعيرة جديدة ليتم اعتمادها من مستخدم آخر مخوّل."
                    />
                ) : (
                    <>
                        <DataTable columns={columns} data={rates.data} rowKey={(row) => String(row.id)} />
                        <Pagination
                            page={rates.current_page}
                            totalPages={rates.last_page}
                            totalItems={rates.total}
                            onPageChange={(page) =>
                                router.get(
                                    '/sponsorship-rates',
                                    { age_bracket_id: bracketFilter, approval_status: statusFilter, page },
                                    { preserveState: true },
                                )
                            }
                        />
                    </>
                )}
            </Card>

            <Dialog
                open={dialogOpen}
                onClose={() => setDialogOpen(false)}
                title={editing ? 'تعديل مسودة التسعيرة' : 'إنشاء مسودة تسعيرة جديدة'}
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setDialogOpen(false)}>إلغاء</Button>
                        <Button type="submit" form="rate-form" variant="primary" disabled={form.processing}>
                            {form.processing ? 'جارٍ الحفظ...' : 'حفظ المسودة'}
                        </Button>
                    </div>
                }
            >
                <form id="rate-form" onSubmit={handleSubmit} className="space-y-4">
                    <FormField label="الفئة العمرية" required error={form.errors.age_bracket_id}>
                        <Select
                            value={form.data.age_bracket_id}
                            onChange={(e) => form.setData('age_bracket_id', e.target.value)}
                            options={ageBrackets.map((b) => ({ value: String(b.id), label: b.name }))}
                        />
                    </FormField>
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <FormField label="حصة اليتيم" required error={form.errors.orphan_share}>
                            <Input type="number" step="0.01" min={0} className="font-numeral" value={form.data.orphan_share} onChange={(e) => form.setData('orphan_share', e.target.value)} />
                        </FormField>
                        <FormField label="حصة الجمعية" required error={form.errors.association_share}>
                            <Input type="number" step="0.01" min={0} className="font-numeral" value={form.data.association_share} onChange={(e) => form.setData('association_share', e.target.value)} />
                        </FormField>
                        <FormField label="الإجمالي" required error={form.errors.total_amount}>
                            <Input type="number" step="0.01" min={0} className="font-numeral" value={form.data.total_amount} onChange={(e) => form.setData('total_amount', e.target.value)} />
                        </FormField>
                    </div>
                    <FormField label="تاريخ بدء السريان" required error={form.errors.effective_from}>
                        <DatePicker
                            value={form.data.effective_from}
                            onChange={(val) => form.setData('effective_from', val)}
                            error={Boolean(form.errors.effective_from)}
                        />
                    </FormField>
                    <FormField label="ملاحظات" error={form.errors.notes}>
                        <Textarea value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} rows={2} />
                    </FormField>
                </form>
            </Dialog>

            <Dialog
                open={cancellingRate !== null}
                onClose={() => setCancellingRate(null)}
                title={
                    cancellingRate && isRateCreator(cancellingRate)
                        ? 'إلغاء مسودة التسعيرة'
                        : 'رفض مسودة التسعيرة'
                }
                description="تبقى المسودة محفوظة في السجل التاريخي بحالة ملغاة."
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setCancellingRate(null)}>
                            تراجع
                        </Button>
                        <Button
                            type="submit"
                            form="cancel-rate-form"
                            variant="destructive"
                            disabled={cancelForm.processing}
                        >
                            {cancellingRate && isRateCreator(cancellingRate)
                                ? 'تأكيد الإلغاء'
                                : 'تأكيد الرفض'}
                        </Button>
                    </div>
                }
            >
                <form id="cancel-rate-form" onSubmit={handleCancelSubmit} className="space-y-4">
                    <FormField
                        label={
                            cancellingRate && isRateCreator(cancellingRate)
                                ? 'سبب الإلغاء (اختياري)'
                                : 'سبب الرفض (اختياري)'
                        }
                        error={cancelForm.errors.cancel_reason}
                    >
                        <Textarea
                            value={cancelForm.data.cancel_reason}
                            onChange={(e) => cancelForm.setData('cancel_reason', e.target.value)}
                            rows={3}
                            placeholder={
                                cancellingRate && isRateCreator(cancellingRate)
                                    ? 'اذكر سبب الإلغاء...'
                                    : 'اذكر سبب الرفض...'
                            }
                        />
                    </FormField>
                </form>
            </Dialog>
        </AppShell>
    );
}

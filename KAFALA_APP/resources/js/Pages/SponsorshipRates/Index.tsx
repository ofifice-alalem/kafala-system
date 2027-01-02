import { useState, type FormEvent } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Pencil, Plus, Trash2 } from 'lucide-react';
import {
    Button,
    Card,
    DataTable,
    DatePicker,
    Dialog,
    EmptyState,
    FormField,
    IconButton,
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
import type {
    AgeBracketOption,
    ExpenseCategoryOption,
    SponsorshipRateItem,
} from '@/types/rates';

interface RateItemDraft {
    expense_category_id: string;
    amount: string;
}

function toCents(val: string): bigint {
    const trimmed = val.trim();
    if (!/^\d+(\.\d{1,2})?$/.test(trimmed)) return 0n;
    const [w, f = ''] = trimmed.split('.');
    return BigInt(w) * 100n + BigInt(f.padEnd(2, '0').slice(0, 2));
}

function fromCents(cents: bigint): string {
    const neg = cents < 0n;
    const abs = neg ? -cents : cents;
    const w = abs / 100n;
    const f = (abs % 100n).toString().padStart(2, '0');
    return `${neg ? '-' : ''}${w.toString()}.${f}`;
}

interface SponsorshipRatesIndexProps {
    rates: Paginated<SponsorshipRateItem>;
    ageBrackets: AgeBracketOption[];
    expenseCategories?: ExpenseCategoryOption[];
    filters: {
        age_bracket_id: string;
        approval_status: string;
    };
}

export default function SponsorshipRatesIndex({
    rates,
    ageBrackets,
    expenseCategories = [],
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
    const [draftItems, setDraftItems] = useState<RateItemDraft[]>([]);

    const form = useForm({
        age_bracket_id: ageBrackets[0] ? String(ageBrackets[0].id) : '',
        total_amount: '',
        orphan_share: '',
        association_share: '',
        effective_from: new Date().toISOString().slice(0, 10),
        notes: '',
    });

    const itemsTotalCents = draftItems.reduce((sum, item) => sum + toCents(item.amount), 0n);
    const totalCents = toCents(form.data.total_amount);
    const computedOrphanCents = totalCents - itemsTotalCents;
    const hasDraftItems = draftItems.length > 0;

    const addDraftItem = () => {
        const usedIds = new Set(draftItems.map((i) => i.expense_category_id));
        const nextCategory = expenseCategories.find((c) => !usedIds.has(String(c.id))) ?? expenseCategories[0];
        if (!nextCategory) return;
        setDraftItems((prev) => [
            ...prev,
            { expense_category_id: String(nextCategory.id), amount: '' },
        ]);
    };

    const updateDraftItem = (idx: number, patch: Partial<RateItemDraft>) => {
        setDraftItems((prev) => prev.map((row, i) => (i === idx ? { ...row, ...patch } : row)));
    };

    const removeDraftItem = (idx: number) => {
        setDraftItems((prev) => prev.filter((_, i) => i !== idx));
    };

    const openCreate = () => {
        setEditing(null);
        setDraftItems([]);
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
        setDraftItems(
            (rate.items ?? []).map((item) => ({
                expense_category_id: String(item.expense_category_id),
                amount: item.amount,
            })),
        );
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
        form.transform((data) => {
            const payload: Record<string, unknown> = {
                age_bracket_id: Number(data.age_bracket_id),
                total_amount: data.total_amount,
                effective_from: data.effective_from,
                notes: data.notes || null,
            };

            if (draftItems.length > 0) {
                payload.items = draftItems.map((item) => ({
                    expense_category_id: Number(item.expense_category_id),
                    amount: item.amount,
                }));
            } else {
                payload.orphan_share = data.orphan_share;
                payload.association_share = data.association_share;
            }

            return payload;
        });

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
        if (!canApprovePerm || rate.is_approved || currentUserId === null) {
            return false;
        }
        return rate.created_by !== currentUserId && rate.last_modified_by !== currentUserId;
    };

    const columns: Column<SponsorshipRateItem>[] = [
        { key: 'bracket', header: 'الفئة العمرية', render: (row) => <span className="font-bold">{row.age_bracket?.name ?? '—'}</span> },
        { key: 'total', header: 'الإجمالي', render: (row) => <span className="font-numeral font-bold" dir="ltr">{row.total_amount}</span> },
        { key: 'orphan', header: 'حصة اليتيم', render: (row) => <span className="font-numeral" dir="ltr">{row.orphan_share}</span> },
        {
            key: 'assoc',
            header: 'حصة الجمعية',
            render: (row) => (
                <div className="space-y-0.5">
                    <span className="font-numeral" dir="ltr">{row.association_share}</span>
                    {row.items && row.items.length > 0 && (
                        <p className="text-[11px] text-muted-foreground">
                            {row.items
                                .map((i) => `${i.category_name ?? 'بند'}: ${formatDecimal(i.amount)}`)
                                .join(' · ')}
                        </p>
                    )}
                </div>
            ),
        },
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
            render: (row) => (
                <StatusBadge
                    tone={row.is_approved ? 'active' : 'warning'}
                    label={row.is_approved ? 'معتمدة' : 'بانتظار الاعتماد'}
                />
            ),
        },
        {
            key: 'actors',
            header: 'المنشئ / المعتمِد',
            render: (row) => (
                <div className="text-xs text-muted-foreground space-y-0.5">
                    <p>المنشئ: {row.creator_name ?? '—'}</p>
                    <p>المعتمِد: {row.approver_name ?? '—'}</p>
                </div>
            ),
        },
        {
            key: 'actions',
            header: 'إجراءات',
            render: (row) => (
                <div className="flex flex-wrap gap-2">
                    {canManage && !row.is_approved && (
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
                    <FormField label="إجمالي الكفالة" required error={form.errors.total_amount}>
                        <Input
                            type="number"
                            step="0.01"
                            min={0}
                            className="font-numeral"
                            value={form.data.total_amount}
                            onChange={(e) => form.setData('total_amount', e.target.value)}
                        />
                    </FormField>

                    {expenseCategories.length > 0 && (
                        <div className="space-y-2.5 p-3 border border-border bg-secondary/20">
                            <div className="flex items-center justify-between gap-2">
                                <p className="text-xs font-bold text-foreground">
                                    بنود استقطاع الجمعية (مبالغ ثابتة)
                                </p>
                                <Button type="button" variant="outline" size="sm" onClick={addDraftItem}>
                                    <Plus className="h-3.5 w-3.5" />
                                    إضافة بند
                                </Button>
                            </div>
                            {draftItems.length === 0 ? (
                                <p className="text-[11px] text-muted-foreground">
                                    يمكنك إضافة بنود محددة (مثل إيجار أو مرتبات) ليُحسب صافي اليتيم تلقائياً، أو إدخال الحصتين يدوياً بالأسفل.
                                </p>
                            ) : (
                                <div className="space-y-2">
                                    {draftItems.map((item, idx) => (
                                        <div key={idx} className="grid grid-cols-12 gap-2 items-center">
                                            <div className="col-span-6">
                                                <Select
                                                    value={item.expense_category_id}
                                                    onChange={(e) =>
                                                        updateDraftItem(idx, { expense_category_id: e.target.value })
                                                    }
                                                    options={expenseCategories.map((c) => ({
                                                        value: String(c.id),
                                                        label: c.name,
                                                    }))}
                                                />
                                            </div>
                                            <div className="col-span-4">
                                                <Input
                                                    type="number"
                                                    step="0.01"
                                                    min={0.01}
                                                    placeholder="المبلغ"
                                                    className="font-numeral"
                                                    value={item.amount}
                                                    onChange={(e) =>
                                                        updateDraftItem(idx, { amount: e.target.value })
                                                    }
                                                />
                                            </div>
                                            <div className="col-span-2 flex justify-end">
                                                <IconButton
                                                    variant="ghost"
                                                    size="sm"
                                                    label="حذف البند"
                                                    onClick={() => removeDraftItem(idx)}
                                                >
                                                    <Trash2 className="h-4 w-4 text-status-error" />
                                                </IconButton>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    )}

                    {hasDraftItems ? (
                        <div className="grid grid-cols-2 gap-3 p-3 border border-border bg-card/50 text-sm">
                            <div>
                                <p className="text-[11px] text-muted-foreground">إجمالي استقطاع الجمعية</p>
                                <p dir="ltr" className="font-numeral font-bold text-foreground mt-0.5 text-right">
                                    {fromCents(itemsTotalCents)}
                                </p>
                            </div>
                            <div>
                                <p className="text-[11px] text-muted-foreground">صافي حصة اليتيم</p>
                                <p
                                    dir="ltr"
                                    className={`font-numeral font-bold mt-0.5 text-right ${
                                        computedOrphanCents < 0n ? 'text-status-error' : 'text-status-active'
                                    }`}
                                >
                                    {fromCents(computedOrphanCents)}
                                </p>
                            </div>
                        </div>
                    ) : (
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <FormField label="حصة اليتيم" required error={form.errors.orphan_share}>
                                <Input
                                    type="number"
                                    step="0.01"
                                    min={0}
                                    className="font-numeral"
                                    value={form.data.orphan_share}
                                    onChange={(e) => form.setData('orphan_share', e.target.value)}
                                />
                            </FormField>
                            <FormField label="حصة الجمعية" required error={form.errors.association_share}>
                                <Input
                                    type="number"
                                    step="0.01"
                                    min={0}
                                    className="font-numeral"
                                    value={form.data.association_share}
                                    onChange={(e) => form.setData('association_share', e.target.value)}
                                />
                            </FormField>
                        </div>
                    )}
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
        </AppShell>
    );
}

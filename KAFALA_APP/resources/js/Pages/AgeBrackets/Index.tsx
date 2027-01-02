import { useState, type FormEvent } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Lock, Pencil, Search } from 'lucide-react';
import { AgeBracketTrackEditor } from '@/Components/AgeBracketTrackEditor';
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
    Switch,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import { formatDecimal } from '@/lib/format';
import type { SharedPageProps } from '@/types';
import type { Paginated } from '@/types/families-orphans';
import type { AgeBracketItem } from '@/types/rates';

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

interface AgeBracketsIndexProps {
    brackets: Paginated<AgeBracketItem>;
    maleTrack?: AgeBracketItem[];
    femaleTrack?: AgeBracketItem[];
    activeDeductionTotal?: string;
    canManageRates?: boolean;
    canApproveRates?: boolean;
    filters: {
        search: string;
        gender_scope: string;
    };
}

const GENDER_LABELS: Record<'all' | 'male' | 'female', string> = {
    all: 'الجميع',
    male: 'ذكور',
    female: 'إناث',
};

export default function AgeBracketsIndex({
    brackets,
    maleTrack = [],
    femaleTrack = [],
    activeDeductionTotal = '0.00',
    canManageRates = false,
    canApproveRates = false,
    filters,
}: AgeBracketsIndexProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const permissions = auth.user?.permissions ?? [];
    const canManage = permissions.includes('*') || permissions.includes('age_brackets.manage');

    const [search, setSearch] = useState(filters.search ?? '');
    const [genderScope, setGenderScope] = useState(filters.gender_scope ?? '');
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<AgeBracketItem | null>(null);

    const form = useForm({
        name: '',
        min_age_years: '0',
        max_age_years: '',
        gender_scope: 'all' as 'all' | 'male' | 'female',
        ends_sponsorship_at_max: false,
        alert_months_before: '3',
        is_active: true,
        rate_total_amount: '',
        rate_effective_from: new Date().toISOString().slice(0, 10),
    });

    const deductionCents = toCents(activeDeductionTotal);
    const rateTotalCents = toCents(form.data.rate_total_amount);
    const computedOrphanCents = rateTotalCents - deductionCents;

    const openEdit = (item: AgeBracketItem) => {
        setEditing(item);
        form.setData({
            name: item.name,
            min_age_years: String(item.min_age_years),
            max_age_years: item.max_age_years !== null ? String(item.max_age_years) : '',
            gender_scope: item.gender_scope,
            ends_sponsorship_at_max: item.ends_sponsorship_at_max,
            alert_months_before: String(item.alert_months_before),
            is_active: item.is_active,
            rate_total_amount: '',
            rate_effective_from: new Date().toISOString().slice(0, 10),
        });
        form.clearErrors();
        setDialogOpen(true);
    };

    const handleSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get('/age-brackets', { search, gender_scope: genderScope }, { preserveState: true, replace: true });
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.transform((data) => {
            const payload: Record<string, unknown> = {
                name: data.name,
                min_age_years: Number(data.min_age_years),
                max_age_years: data.max_age_years !== '' ? Number(data.max_age_years) : null,
                gender_scope: data.gender_scope,
                ends_sponsorship_at_max: data.ends_sponsorship_at_max,
                alert_months_before: Number(data.alert_months_before),
                is_active: data.is_active,
            };

            if (canManageRates && data.rate_total_amount.trim() !== '') {
                payload.rate_total_amount = data.rate_total_amount.trim();
                payload.rate_effective_from = data.rate_effective_from;
            }

            return payload;
        });

        const options = {
            preserveScroll: true,
            onSuccess: () => setDialogOpen(false),
        };

        if (editing) {
            form.patch(`/age-brackets/${editing.id}`, options);
        } else {
            form.post('/age-brackets', options);
        }
    };

    const columns: Column<AgeBracketItem>[] = [
        {
            key: 'name',
            header: 'الفئة',
            render: (row) => (
                <div className="flex items-center gap-2">
                    <span className="font-bold text-foreground">{row.name}</span>
                    {row.is_fallback && (
                        <span className="inline-flex items-center gap-1 border border-border bg-secondary/30 px-1.5 py-0.5 text-[10px] font-semibold text-muted-foreground">
                            <Lock className="h-3 w-3" />
                            فئة عليا
                        </span>
                    )}
                </div>
            ),
        },
        {
            key: 'range',
            header: 'المدى العمري (سنة)',
            render: (row) => (
                <span className="font-numeral" dir="ltr">
                    {row.min_age_years} – {row.max_age_years ?? '∞'}
                </span>
            ),
        },
        { key: 'gender_scope', header: 'الجنس المستهدف', render: (row) => GENDER_LABELS[row.gender_scope] },
        {
            key: 'current_rate',
            header: 'السعر المعتمد الحالي',
            render: (row) => (
                <div className="flex flex-wrap items-center gap-2">
                    <span dir="ltr" className="font-numeral font-bold text-foreground">
                        {row.current_rate ? formatDecimal(row.current_rate.total_amount) : '—'}
                    </span>
                    {row.pending_rate && (
                        <StatusBadge
                            tone="warning"
                            label={`مسودة: ${formatDecimal(row.pending_rate.total_amount)}`}
                        />
                    )}
                </div>
            ),
        },
        {
            key: 'alert_months_before',
            header: 'التنبيه المسبق (أشهر)',
            render: (row) => <span className="font-numeral">{row.alert_months_before}</span>,
        },
        {
            key: 'ends_at_max',
            header: 'إنهاء عند الحد الأقصى',
            render: (row) => (
                <StatusBadge
                    tone={row.ends_sponsorship_at_max ? 'warning' : 'info'}
                    label={row.ends_sponsorship_at_max ? 'نعم' : 'لا'}
                />
            ),
        },
        {
            key: 'status',
            header: 'الحالة',
            render: (row) => (
                <StatusBadge
                    tone={row.is_active ? 'active' : 'error'}
                    label={row.is_active ? 'نشطة' : 'معطّلة'}
                />
            ),
        },
        ...(canManage
            ? [
                  {
                      key: 'actions',
                      header: 'إجراءات',
                      render: (row: AgeBracketItem) => (
                          <IconButton
                              variant="outline"
                              size="sm"
                              label={`تعديل ${row.name}`}
                              onClick={() => openEdit(row)}
                          >
                              <Pencil className="h-4 w-4" />
                          </IconButton>
                      ),
                  },
              ]
            : []),
    ];

    return (
        <AppShell title="الفئات العمرية" activeNavId="age-brackets">
            <Head title="الفئات العمرية" />
            <PageHeader
                title="الفئات العمرية وأهلية الكفالة"
                subtitle="مساران مستقلان للذكور والإناث بحدود متصلة بدون فجوات أو تداخل، تنتهي كل منهما بفئة عليا محمية."
                breadcrumb="الرئيسية / الفئات العمرية"
            />

            <div className="space-y-5">
                <AgeBracketTrackEditor
                    gender="male"
                    title="خط الذكور"
                    initialBrackets={maleTrack}
                    canManage={canManage}
                    activeDeductionTotal={activeDeductionTotal}
                    canManageRates={canManageRates}
                    canApproveRates={canApproveRates}
                    currentUserId={auth.user?.id ?? null}
                />

                <AgeBracketTrackEditor
                    gender="female"
                    title="خط الإناث"
                    initialBrackets={femaleTrack}
                    canManage={canManage}
                    activeDeductionTotal={activeDeductionTotal}
                    canManageRates={canManageRates}
                    canApproveRates={canApproveRates}
                    currentUserId={auth.user?.id ?? null}
                />

                <Card className="theme-card p-5 space-y-5">
                <form onSubmit={handleSearch} className="grid grid-cols-1 sm:grid-cols-4 gap-3 items-center">
                    <div className="relative sm:col-span-2">
                        <Search className="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="بحث باسم الفئة العمرية..."
                            className="ps-9"
                        />
                    </div>
                    <Select
                        value={genderScope}
                        onChange={(e) => setGenderScope(e.target.value)}
                        options={[
                            { value: '', label: 'جميع الفئات' },
                            { value: 'all', label: 'الجميع' },
                            { value: 'male', label: 'ذكور' },
                            { value: 'female', label: 'إناث' },
                        ]}
                    />
                    <Button type="submit" variant="secondary">بحث</Button>
                </form>

                {brackets.data.length === 0 ? (
                    <EmptyState
                        title="لا توجد فئات عمرية مضافة"
                        description="أضف الفئات العمرية المعتمدة من الجمعية للبدء في إنشاء التسعيرات."
                    />
                ) : (
                    <>
                        <DataTable columns={columns} data={brackets.data} rowKey={(row) => String(row.id)} />
                        <Pagination
                            page={brackets.current_page}
                            totalPages={brackets.last_page}
                            totalItems={brackets.total}
                            onPageChange={(page) => router.get('/age-brackets', { search, gender_scope: genderScope, page }, { preserveState: true })}
                        />
                    </>
                )}
            </Card>
            </div>

            <Dialog
                open={dialogOpen}
                onClose={() => setDialogOpen(false)}
                title={editing ? 'تعديل الفئة العمرية' : 'إنشاء فئة عمرية'}
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setDialogOpen(false)}>إلغاء</Button>
                        <Button type="submit" form="age-bracket-form" variant="primary" disabled={form.processing}>
                            {form.processing ? 'جارٍ الحفظ...' : 'حفظ'}
                        </Button>
                    </div>
                }
            >
                <form id="age-bracket-form" onSubmit={handleSubmit} className="space-y-4">
                    <FormField label="اسم الفئة" required error={form.errors.name}>
                        <Input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    </FormField>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <FormField label="العمر الأدنى (سنة)" required error={form.errors.min_age_years}>
                            <Input type="number" min={0} max={100} disabled={Boolean(editing)} className="font-numeral" value={form.data.min_age_years} onChange={(e) => form.setData('min_age_years', e.target.value)} />
                        </FormField>
                        <FormField label="العمر الأقصى (اختياري)" error={form.errors.max_age_years}>
                            <Input type="number" min={0} max={100} disabled={Boolean(editing)} className="font-numeral" value={editing?.is_fallback ? '' : form.data.max_age_years} placeholder={editing?.is_fallback ? '∞ (مفتوح)' : undefined} onChange={(e) => form.setData('max_age_years', e.target.value)} />
                        </FormField>
                        <FormField label="نطاق الجنس" required error={form.errors.gender_scope}>
                            <Select
                                disabled={Boolean(editing?.is_fallback)}
                                value={form.data.gender_scope}
                                onChange={(e) => form.setData('gender_scope', e.target.value as 'all' | 'male' | 'female')}
                                options={[
                                    { value: 'all', label: 'الجميع' },
                                    { value: 'male', label: 'ذكور' },
                                    { value: 'female', label: 'إناث' },
                                ]}
                            />
                        </FormField>
                        <FormField label="أشهر التنبيه المسبق" required error={form.errors.alert_months_before}>
                            <Input type="number" min={0} max={36} className="font-numeral" value={form.data.alert_months_before} onChange={(e) => form.setData('alert_months_before', e.target.value)} />
                        </FormField>
                    </div>
                    <FormField label="إنهاء الكفالة عند بلوغ الحد الأقصى">
                        <div className="pt-1">
                            <Switch
                                checked={form.data.ends_sponsorship_at_max}
                                onChange={(checked) => form.setData('ends_sponsorship_at_max', checked)}
                                label={form.data.ends_sponsorship_at_max ? 'نعم' : 'لا'}
                            />
                        </div>
                    </FormField>
                    <FormField label="حالة الفئة">
                        <div className="pt-1">
                            <Switch
                                disabled={Boolean(editing?.is_fallback)}
                                checked={editing?.is_fallback ? true : form.data.is_active}
                                onChange={(checked) => form.setData('is_active', checked)}
                                label={editing?.is_fallback ? 'نشطة (محمية)' : form.data.is_active ? 'نشطة' : 'معطّلة'}
                            />
                        </div>
                    </FormField>

                    {canManageRates && (
                        <div className="pt-4 border-t border-border space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="text-xs font-bold text-foreground">
                                    {editing ? 'إصدار تسعيرة جديدة (اختياري)' : 'تسعيرة الفئة (اختياري)'}
                                </p>
                                {editing?.current_rate && (
                                    <span className="text-[11px] text-muted-foreground">
                                        الحالي:{' '}
                                        <span dir="ltr" className="font-numeral font-bold text-foreground">
                                            {formatDecimal(editing.current_rate.total_amount)}
                                        </span>
                                    </span>
                                )}
                            </div>
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <FormField label="إجمالي الكفالة" error={form.errors.rate_total_amount}>
                                    <Input
                                        type="number"
                                        step="0.01"
                                        min={0.01}
                                        dir="ltr"
                                        className="font-numeral"
                                        placeholder="0.00"
                                        value={form.data.rate_total_amount}
                                        onChange={(e) => form.setData('rate_total_amount', e.target.value)}
                                    />
                                </FormField>
                                <FormField label="تاريخ بدء السريان" error={form.errors.rate_effective_from}>
                                    <DatePicker
                                        value={form.data.rate_effective_from}
                                        onChange={(val) => form.setData('rate_effective_from', val)}
                                        error={Boolean(form.errors.rate_effective_from)}
                                    />
                                </FormField>
                            </div>
                            {rateTotalCents > 0n && (
                                <div className="grid grid-cols-2 gap-3 p-3 border border-border bg-secondary/20 text-sm">
                                    <div>
                                        <p className="text-[11px] text-muted-foreground">حصة الجمعية</p>
                                        <p dir="ltr" className="font-numeral font-bold text-foreground mt-0.5 text-right">
                                            {formatDecimal(activeDeductionTotal)}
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
                            )}
                        </div>
                    )}
                </form>
            </Dialog>
        </AppShell>
    );
}

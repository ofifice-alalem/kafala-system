import { useMemo, useState, type FormEvent } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ArrowRight, Pencil } from 'lucide-react';
import {
    Alert,
    Button,
    Card,
    DataTable,
    Dialog,
    EmptyState,
    FormField,
    Input,
    PageHeader,
    Select,
    SponsorLineTimeline,
    SponsorStemTimeline,
    StatusBadge,
    Textarea,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import {
    LEGACY_FIRST_BILLING_MONTH_LABEL,
    PHASE_03_LIVE_COVERAGE_NOTICE,
    PHASE_03_TIMELINE_NOTICE,
    SPONSORSHIP_STATUS_META,
    buildLiveSponsorTimelineRows,
    buildSponsorTimelineRows,
    extractSponsorshipYears,
    formatFirstBillingMonth,
    sortSponsorshipsChronologically,
} from '@/lib/sponsorship-timeline';
import type { SharedPageProps } from '@/types';
import type {
    PaymentMethodOption,
    SponsorAccountTransactionRow,
    SponsorBalanceDispositionRow,
    SponsorBalanceSummary,
    SponsorReceiptSummaryRow,
    SponsorshipCoverageTimeline,
} from '@/types/collections';
import type { SponsorDetail, SponsorStatus, SponsorType } from '@/types/sponsors';
import type { SponsorSponsorshipRow } from '@/types/sponsorships';
import { SponsorAccountPanel } from './SponsorAccountPanel';

interface SponsorsShowProps {
    sponsor: SponsorDetail;
    canViewSponsorships: boolean;
    canViewCoverageTimeline?: boolean;
    coverageTimelines?: SponsorshipCoverageTimeline[];
    canViewSponsorAccount?: boolean;
    account?: SponsorBalanceSummary | null;
    transactions?: SponsorAccountTransactionRow[];
    dispositions?: SponsorBalanceDispositionRow[];
    canViewReceipts?: boolean;
    receipts?: SponsorReceiptSummaryRow[];
    paymentMethods?: PaymentMethodOption[];
}

const SPONSOR_TYPE_LABELS: Record<SponsorType, string> = {
    individual: 'فرد',
    organization: 'مؤسسة',
    group: 'مجموعة',
};

export default function SponsorsShow({
    sponsor,
    canViewSponsorships,
    canViewCoverageTimeline = false,
    coverageTimelines = [],
    canViewSponsorAccount = false,
    account = null,
    transactions = [],
    dispositions = [],
    canViewReceipts = false,
    receipts = [],
    paymentMethods = [],
}: SponsorsShowProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const permissions = auth.user?.permissions ?? [];
    const hasPerm = (p: string) => permissions.includes('*') || permissions.includes(p);
    const canUpdate = hasPerm('sponsors.update');
    const canViewOrphans = hasPerm('orphans.view');
    const canCreateReceipt = hasPerm('receipts.create');
    const canCreateAllocation = hasPerm('allocations.create');
    const canDisposePending = hasPerm('sponsor_accounts.dispose_pending');
    const canRefund = hasPerm('sponsor_accounts.refund');
    const canDonate = hasPerm('sponsor_accounts.donate');
    const canPrintReceipt = hasPerm('receipts.print');

    const [editOpen, setEditOpen] = useState(false);
    const [timelineVariant, setTimelineVariant] = useState<'stem' | 'line'>('stem');

    const sortedSponsorships = useMemo(
        () => sortSponsorshipsChronologically(sponsor.sponsorships ?? []),
        [sponsor.sponsorships],
    );

    const availableYears = useMemo(
        () => extractSponsorshipYears(sortedSponsorships),
        [sortedSponsorships],
    );

    const [selectedYear, setSelectedYear] = useState<string>(() => availableYears[0] ?? String(new Date().getFullYear()));
    const effectiveYear = availableYears.includes(selectedYear) ? selectedYear : availableYears[0];

    const timelineRows = useMemo(
        () =>
            canViewCoverageTimeline
                ? buildLiveSponsorTimelineRows(sortedSponsorships, effectiveYear, coverageTimelines)
                : buildSponsorTimelineRows(sortedSponsorships, effectiveYear),
        [canViewCoverageTimeline, sortedSponsorships, effectiveYear, coverageTimelines],
    );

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
        {
            key: 'orphan',
            header: 'اليتيم',
            render: (row) => (
                <div className="space-y-0.5">
                    {canViewOrphans ? (
                        <button
                            type="button"
                            onClick={() => router.visit(`/orphans/${row.orphan_id}`)}
                            className="font-bold text-primary hover:underline cursor-pointer text-start"
                        >
                            {row.orphan_name ?? '—'}
                        </button>
                    ) : (
                        <span className="font-bold text-foreground">{row.orphan_name ?? '—'}</span>
                    )}
                    <p className="text-[11px] text-muted-foreground font-numeral" dir="ltr">
                        {row.orphan_code ?? '—'}
                    </p>
                </div>
            ),
        },
        { key: 'bracket', header: 'الفئة العمرية', render: (row) => row.age_bracket_name ?? '—' },
        { key: 'type', header: 'النوع', render: (row) => (row.sponsorship_type === 'private' ? 'خاصة' : 'عامة') },
        { key: 'rate', header: 'قيمة العقد', render: (row) => <span className="font-numeral font-semibold" dir="ltr">{row.rate_total ?? '—'}</span> },
        {
            key: 'period',
            header: 'فترة العقد',
            render: (row) => (
                <span className="font-numeral text-xs" dir="ltr">
                    {row.start_date ?? '—'} → {row.end_date ?? 'مفتوح'}
                </span>
            ),
        },
        {
            key: 'first_billing_month',
            header: 'أول شهر فوترة',
            render: (row) => {
                if (row.start_billing_year === null || row.start_billing_month === null) {
                    return <StatusBadge tone="warning" label={LEGACY_FIRST_BILLING_MONTH_LABEL} />;
                }

                return (
                    <span className="font-numeral text-xs font-semibold" dir="ltr">
                        {formatFirstBillingMonth(row.start_billing_year, row.start_billing_month)}
                    </span>
                );
            },
        },
        {
            key: 'status',
            header: 'الحالة',
            render: (row) => {
                const meta = SPONSORSHIP_STATUS_META[row.status];
                return <StatusBadge tone={meta.tone} label={meta.label} />;
            },
        },
        {
            key: 'details',
            header: 'السبب / ملاحظات',
            render: (row) => (
                <div className="max-w-xs space-y-0.5 text-xs text-muted-foreground">
                    {row.end_reason && <p className="text-foreground">{row.end_reason}</p>}
                    {row.notes && <p>{row.notes}</p>}
                    {!row.end_reason && !row.notes && '—'}
                </div>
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

                {canViewSponsorAccount && account && (
                    <SponsorAccountPanel
                        sponsorId={sponsor.id}
                        account={account}
                        transactions={transactions}
                        dispositions={dispositions}
                        receipts={receipts}
                        paymentMethods={paymentMethods}
                        canViewReceipts={canViewReceipts}
                        canCreateReceipt={canCreateReceipt}
                        canCreateAllocation={canCreateAllocation}
                        canDisposePending={canDisposePending}
                        canRefund={canRefund}
                        canDonate={canDonate}
                        canPrintReceipt={canPrintReceipt}
                    />
                )}

                {canViewSponsorships && (
                    <div className="space-y-4">
                        <Card className="theme-card p-6 space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h2 className="text-base font-bold text-foreground">
                                    الخط الزمني للكفالات ({timelineRows.length})
                                </h2>
                                <div className="flex flex-wrap items-center gap-2">
                                    <div className="w-28">
                                        <Select
                                            aria-label="سنة العرض"
                                            value={effectiveYear}
                                            onChange={(e) => setSelectedYear(e.target.value)}
                                            options={availableYears.map((y) => ({ value: y, label: y }))}
                                        />
                                    </div>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={timelineVariant === 'stem' ? 'primary' : 'outline'}
                                        onClick={() => setTimelineVariant('stem')}
                                    >
                                        عرض رأسي
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={timelineVariant === 'line' ? 'primary' : 'outline'}
                                        onClick={() => setTimelineVariant('line')}
                                    >
                                        عرض أفقي
                                    </Button>
                                </div>
                            </div>

                            <Alert
                                variant="info"
                                title={
                                    canViewCoverageTimeline
                                        ? 'التغطية الشهرية الفعلية'
                                        : 'هيكل العقود فقط — المرحلة 02'
                                }
                            >
                                {canViewCoverageTimeline
                                    ? PHASE_03_LIVE_COVERAGE_NOTICE
                                    : PHASE_03_TIMELINE_NOTICE}
                            </Alert>

                            {timelineRows.length === 0 ? (
                                <EmptyState
                                    title="لا توجد عقود كفالة في هذه السنة"
                                    description="اختر سنة أخرى أو أضف عقد كفالة جديداً من صفحة الكفالات."
                                />
                            ) : timelineVariant === 'stem' ? (
                                <SponsorStemTimeline
                                    sponsorName={sponsor.full_name}
                                    year={effectiveYear}
                                    rows={timelineRows}
                                />
                            ) : (
                                <SponsorLineTimeline
                                    sponsorName={sponsor.full_name}
                                    year={effectiveYear}
                                    rows={timelineRows}
                                />
                            )}
                        </Card>

                        <Card className="theme-card p-6 space-y-4">
                            <h2 className="text-base font-bold text-foreground">
                                السجل التاريخي الكامل للكفالات ({sortedSponsorships.length})
                            </h2>
                            {sortedSponsorships.length === 0 ? (
                                <EmptyState
                                    title="لا توجد عقود كفالة مرتبطة"
                                    description="أضف عقد كفالة جديداً من صفحة الكفالات."
                                />
                            ) : (
                                <DataTable
                                    columns={sponsorshipColumns}
                                    data={sortedSponsorships}
                                    rowKey={(row) => String(row.id)}
                                />
                            )}
                        </Card>
                    </div>
                )}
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

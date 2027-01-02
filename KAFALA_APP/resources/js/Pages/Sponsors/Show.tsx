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
    InfoCard,
    Input,
    Select,
    StatusBadge,
    Tabs,
    Textarea,
    type Column,
} from '@/Components/Mirage';
import {
    OrphanCoverageTimeline,
    type OrphanCoverageMonthNode,
} from '@/Components/OrphanCoverageTimeline';
import { AppShell } from '@/Layouts/AppShell';
import { formatDecimal } from '@/lib/format';
import {
    LEGACY_FIRST_BILLING_MONTH_LABEL,
    PHASE_03_LIVE_COVERAGE_NOTICE,
    PHASE_03_TIMELINE_NOTICE,
    SPONSORSHIP_STATUS_META,
    extractSponsorshipYears,
    filterSponsorshipsByYear,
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
    const [activeSponsorshipTab, setActiveSponsorshipTab] = useState<string>('timeline');

    const sortedSponsorships = useMemo(
        () => sortSponsorshipsChronologically(sponsor.sponsorships ?? []),
        [sponsor.sponsorships],
    );
    const activeSponsorshipsCount = useMemo(
        () => sortedSponsorships.filter((s) => s.status === 'active').length,
        [sortedSponsorships],
    );

    const availableYears = useMemo(
        () => extractSponsorshipYears(sortedSponsorships),
        [sortedSponsorships],
    );

    const [selectedYear, setSelectedYear] = useState<string>(() => availableYears[0] ?? String(new Date().getFullYear()));
    const effectiveYear = availableYears.includes(selectedYear) ? selectedYear : availableYears[0];

    const timelineSponsorships = useMemo(
        () => filterSponsorshipsByYear(sortedSponsorships, effectiveYear),
        [sortedSponsorships, effectiveYear],
    );

    const buildOrphanNodes = (sponsorshipId: number): OrphanCoverageMonthNode[] => {
        const months = Array.from({ length: 12 }, (_, idx) => idx + 1);
        if (!canViewCoverageTimeline) {
            return months.map((month) => ({ month, status: 'upcoming' as const }));
        }

        const timeline = coverageTimelines.find((t) => t.sponsorship_id === sponsorshipId);
        if (!timeline) {
            return months.map((month) => ({ month, status: 'upcoming' as const }));
        }

        const yearNum = Number(effectiveYear);
        const currentPeriod = timeline.current_business_month ?? '';
        const coveredByMonth = new Map(
            timeline.covered_months
                .filter((c) => c.billing_year === yearNum)
                .map((c) => [c.billing_month, c]),
        );
        const uncoveredByMonth = new Map(
            timeline.uncovered_months
                .filter((u) => u.billing_year === yearNum)
                .map((u) => [u.billing_month, u]),
        );

        return months.map((month) => {
            const covered = coveredByMonth.get(month);
            if (covered) {
                if (covered.state === 'shortfall') {
                    return {
                        month,
                        status: 'partial' as const,
                        paidAmount: formatDecimal(covered.total_amount),
                        missingAmount: covered.remaining ? formatDecimal(covered.remaining) : null,
                    };
                }
                return {
                    month,
                    status: 'paid' as const,
                    paidAmount: formatDecimal(covered.total_amount),
                };
            }

            const uncovered = uncoveredByMonth.get(month);
            if (uncovered && currentPeriod !== '' && uncovered.period <= currentPeriod) {
                return {
                    month,
                    status: 'missed' as const,
                    missingAmount: uncovered.total_amount ? formatDecimal(uncovered.total_amount) : null,
                };
            }

            return { month, status: 'upcoming' as const };
        });
    };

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
            <header className="flex flex-wrap items-end justify-between gap-4 pb-6 border-b border-border mb-6">
                <div className="space-y-1.5">
                    <p className="text-xs text-muted-foreground">
                        الرئيسية / الكفلاء / <span className="font-numeral" dir="ltr">{sponsor.sponsor_code}</span>
                    </p>
                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-bold text-foreground tracking-tight">
                            {sponsor.full_name}
                        </h1>
                        <span
                            dir="ltr"
                            className="font-numeral text-xs font-semibold tracking-wider text-muted-foreground border border-border bg-secondary/40 px-2.5 py-1 rounded-[var(--radius-badge)]"
                        >
                            {sponsor.sponsor_code}
                        </span>
                    </div>
                </div>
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
            </header>

            <div className="space-y-6">
                <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-stretch">
                    {/* Right (RTL first): Open hairline KPI grid, 2 per row, equal height */}
                    <div className="lg:col-span-6 grid grid-cols-2 grid-rows-3 border-t border-border/70 lg:border-t-0">
                        <div className="p-5 border-b border-border/70 flex flex-col justify-center gap-2">
                            <p className="text-xs font-medium text-muted-foreground">الحالة</p>
                            <p className="text-xl font-bold text-foreground">
                                {sponsor.status === 'active' ? 'نشط' : 'غير نشط'}
                            </p>
                        </div>
                        <div className="p-5 border-b border-r border-border/70 flex flex-col justify-center gap-2">
                            <p className="text-xs font-medium text-muted-foreground">رصيد الدفتر</p>
                            <p dir="ltr" className="font-numeral text-3xl leading-none text-foreground text-right">
                                {canViewSponsorAccount && account ? account.ledger_balance : '—'}
                            </p>
                        </div>
                        <div className="p-5 border-b border-border/70 flex flex-col justify-center gap-2">
                            <p className="text-xs font-medium text-muted-foreground">الرصيد المتاح</p>
                            <p dir="ltr" className="font-numeral text-3xl leading-none text-foreground text-right">
                                {canViewSponsorAccount && account ? account.available_to_spend : '—'}
                            </p>
                        </div>
                        <div className="p-5 border-b border-r border-border/70 flex flex-col justify-center gap-2">
                            <p className="text-xs font-medium text-muted-foreground">الكفالات النشطة</p>
                            <p dir="ltr" className="font-numeral text-3xl leading-none text-foreground text-right">
                                {activeSponsorshipsCount}
                            </p>
                        </div>
                        <div className="p-5 flex flex-col justify-center gap-2">
                            <p className="text-xs font-medium text-muted-foreground">المحجوز المعلّق</p>
                            <p dir="ltr" className="font-numeral text-2xl leading-none text-foreground text-right">
                                {canViewSponsorAccount && account ? account.pending_reserved : '—'}
                            </p>
                        </div>
                        <div className="p-5 border-r border-border/70 flex flex-col justify-center gap-2">
                            <p className="text-xs font-medium text-muted-foreground">إجمالي الكفالات</p>
                            <p dir="ltr" className="font-numeral text-2xl leading-none text-foreground text-right">
                                {sortedSponsorships.length}
                            </p>
                        </div>
                    </div>

                    {/* Left (RTL second): InfoCard */}
                    <div className="lg:col-span-6 flex">
                        <InfoCard
                            className="w-full h-full flex flex-col justify-center"
                            title="بيانات الكفيل والتواصل"
                            items={[
                                { label: 'النوع', value: SPONSOR_TYPE_LABELS[sponsor.sponsor_type] },
                                {
                                    label: 'رقم البطاقة / الهوية',
                                    value: <span className="font-numeral" dir="ltr">{sponsor.national_id ?? '—'}</span>,
                                },
                                {
                                    label: 'الهاتف الأساسي',
                                    value: <span className="font-numeral" dir="ltr">{sponsor.phone ?? '—'}</span>,
                                },
                                {
                                    label: 'الهاتف البديل',
                                    value: <span className="font-numeral" dir="ltr">{sponsor.secondary_phone ?? '—'}</span>,
                                },
                                {
                                    label: 'البريد الإلكتروني',
                                    value: <span dir="ltr">{sponsor.email ?? '—'}</span>,
                                },
                                { label: 'العنوان', value: sponsor.address ?? '—' },
                            ]}
                        />
                    </div>
                </div>

                {sponsor.notes && (
                    <Card className="theme-card p-5 space-y-1.5">
                        <p className="text-xs font-bold text-muted-foreground">ملاحظات</p>
                        <p className="text-sm text-foreground whitespace-pre-line">{sponsor.notes}</p>
                    </Card>
                )}

                {canViewSponsorAccount && account && (
                    <SponsorAccountPanel
                        sponsorId={sponsor.id}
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
                    <Tabs
                        activeId={activeSponsorshipTab}
                        onChange={setActiveSponsorshipTab}
                        items={[
                            {
                                id: 'timeline',
                                label: 'الخط الزمني للكفالات',
                                count: timelineSponsorships.length,
                                content: (
                                    <Card className="theme-card p-6 space-y-4">
                                        <div className="flex flex-wrap items-center justify-between gap-3">
                                            <h2 className="text-base font-bold text-foreground">
                                                الخط الزمني للكفالات ({timelineSponsorships.length})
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

                                        {timelineSponsorships.length === 0 ? (
                                            <EmptyState
                                                title="لا توجد عقود كفالة في هذه السنة"
                                                description="اختر سنة أخرى أو أضف عقد كفالة جديداً من صفحة الكفالات."
                                            />
                                        ) : (
                                            <div className="space-y-4">
                                                {timelineSponsorships.map((row) => {
                                                    const agePart =
                                                        row.orphan_age !== null ? `${row.orphan_age} سنة` : 'العمر غير متوفر';
                                                    const statusLabel =
                                                        SPONSORSHIP_STATUS_META[row.status]?.label ?? row.status;
                                                    return (
                                                        <OrphanCoverageTimeline
                                                            key={row.id}
                                                            sponsorName={row.orphan_name ?? '—'}
                                                            orphanName={row.orphan_code ?? '—'}
                                                            subtitle={`${agePart} · ${statusLabel}`}
                                                            year={effectiveYear}
                                                            variant={timelineVariant}
                                                            months={buildOrphanNodes(row.id)}
                                                        />
                                                    );
                                                })}
                                            </div>
                                        )}
                                    </Card>
                                ),
                            },
                            {
                                id: 'history',
                                label: 'السجل التاريخي للكفالات',
                                count: sortedSponsorships.length,
                                content: (
                                    <Card className="theme-card p-6 space-y-4">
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
                                ),
                            },
                        ]}
                    />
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

import { useCallback, useEffect, useMemo, useRef, useState, type FormEvent, type PointerEvent } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { ArrowRight, Check, CheckCircle2, ChevronLeft, ChevronRight, Minus, PlusCircle } from 'lucide-react';
import {
    Alert,
    Button,
    Card,
    Dialog,
    EmptyState,
    FormField,
    Input,
    PageHeader,
    Select,
    SponsorStemTimeline,
    StatusBadge,
    Textarea,
    type MonthlyTimelineItem,
    type OrphanTimelineRow,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import type {
    AllocationSponsorOption,
    AnnualMonthCoverage,
    EligibleMonthsResponse,
} from '@/types/collections';

interface AllocationsCreateProps {
    sponsors: AllocationSponsorOption[];
    selectedSponsorId: number | null;
    canViewSponsorAccount: boolean;
    canFetchEligibleMonths: boolean;
}

interface SelectedItemKey {
    sponsorship_id: number;
    billing_year: number;
    billing_month: number;
    period: string;
    total_amount: string;
    orphan_name: string;
}

const ARABIC_MONTHS = [
    'يناير',
    'فبراير',
    'مارس',
    'أبريل',
    'مايو',
    'يونيو',
    'يوليو',
    'أغسطس',
    'سبتمبر',
    'أكتوبر',
    'نوفمبر',
    'ديسمبر',
];

function toCents(amount: string): bigint {
    const match = /^(\d+)(?:\.(\d{1,2}))?$/.exec(amount.trim());
    if (!match) return 0n;
    const whole = BigInt(match[1]);
    const frac = BigInt((match[2] ?? '').padEnd(2, '0'));
    return whole * 100n + frac;
}

function formatCents(cents: bigint): string {
    const whole = cents / 100n;
    const frac = (cents % 100n).toString().padStart(2, '0');
    return `${whole.toString()}.${frac}`;
}

interface DraggableTimelineRailProps {
    sponsorshipId: number;
    sponsorName: string;
    orphanName: string;
    orphanCode: string;
    year: number;
    lastCoveredMonth: string | null;
    annualMonths: AnnualMonthCoverage[];
    selectedMap: Record<string, SelectedItemKey>;
    remainingAvailableCents: bigint | null;
    onToggleMonth: (sponsorshipId: number, orphanName: string, month: AnnualMonthCoverage) => void;
    onOpenTopUp: (orphanName: string, month: AnnualMonthCoverage) => void;
}

function DraggableTimelineRail({
    sponsorshipId,
    sponsorName,
    orphanName,
    orphanCode,
    year,
    lastCoveredMonth,
    annualMonths,
    selectedMap,
    remainingAvailableCents,
    onToggleMonth,
    onOpenTopUp,
}: DraggableTimelineRailProps) {
    const scrollRef = useRef<HTMLDivElement | null>(null);
    const dragState = useRef<{ active: boolean; startX: number; scrollLeft: number; moved: boolean }>({
        active: false,
        startX: 0,
        scrollLeft: 0,
        moved: false,
    });

    const timelineItems: MonthlyTimelineItem[] = useMemo(
        () =>
            annualMonths.map((month) => {
                const key = `${sponsorshipId}:${month.period}`;
                const isSelected = Boolean(selectedMap[key]);
                if (month.state === 'covered') {
                    return { month: month.billing_month, amount: month.paid_amount, status: 'paid' as const };
                }
                if (month.state === 'shortfall') {
                    return {
                        month: month.billing_month,
                        amount: month.paid_amount,
                        remaining: month.remaining,
                        status: 'partial' as const,
                    };
                }
                if (month.state === 'eligible') {
                    return {
                        month: month.billing_month,
                        amount: month.required_amount ?? '—',
                        status: isSelected ? ('paid' as const) : ('upcoming' as const),
                    };
                }
                return { month: month.billing_month, amount: '—', status: 'upcoming' as const };
            }),
        [annualMonths, sponsorshipId, selectedMap],
    );

    const stemRows: OrphanTimelineRow[] = useMemo(
        () => [
            {
                id: String(sponsorshipId),
                orphanName,
                age: `${orphanCode} · آخر شهر مغطى: ${lastCoveredMonth ?? 'لا يوجد'}`,
                months: timelineItems,
            },
        ],
        [sponsorshipId, orphanName, orphanCode, lastCoveredMonth, timelineItems],
    );

    const scrollByStep = (delta: number) => {
        scrollRef.current?.scrollBy({ left: delta, behavior: 'smooth' });
    };

    const handlePointerDown = (e: PointerEvent<HTMLDivElement>) => {
        if (!scrollRef.current) return;
        // Do not hijack button clicks directly.
        if ((e.target as HTMLElement).closest('button')) return;
        dragState.current = {
            active: true,
            startX: e.clientX,
            scrollLeft: scrollRef.current.scrollLeft,
            moved: false,
        };
    };

    const handlePointerMove = (e: PointerEvent<HTMLDivElement>) => {
        if (!dragState.current.active || !scrollRef.current) return;
        const dx = e.clientX - dragState.current.startX;
        if (Math.abs(dx) > 4) {
            dragState.current.moved = true;
        }
        scrollRef.current.scrollLeft = dragState.current.scrollLeft - dx;
    };

    const endDrag = () => {
        dragState.current.active = false;
    };

    return (
        <div className="space-y-3">
            {/* Official MIRAGE SponsorStemTimeline variant */}
            <SponsorStemTimeline
                sponsorName={sponsorName}
                year={String(year)}
                rows={stemRows}
            />

            {/* Interactive horizontal drag-and-arrow rail aligned with MIRAGE timeline geometry */}
            <div className="theme-card overflow-hidden">
                <div className="px-4 py-2.5 border-b border-border flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                    <span>اسحب أفقياً أو استخدم الأسهم للتمرير بين الأشهر — اضغط على أي شهر مؤهل لتحديده</span>
                    <div className="flex items-center gap-1.5">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            aria-label="تمرير للخلف"
                            onClick={() => scrollByStep(260)}
                        >
                            <ChevronRight className="h-3.5 w-3.5" />
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            aria-label="تمرير للأمام"
                            onClick={() => scrollByStep(-260)}
                        >
                            <ChevronLeft className="h-3.5 w-3.5" />
                        </Button>
                    </div>
                </div>

                <div
                    ref={scrollRef}
                    onPointerDown={handlePointerDown}
                    onPointerMove={handlePointerMove}
                    onPointerUp={endDrag}
                    onPointerLeave={endDrag}
                    className="overflow-x-auto cursor-grab active:cursor-grabbing select-none"
                >
                    <div className="grid grid-cols-12 min-w-[1080px] divide-x divide-x-reverse divide-border">
                        {annualMonths.map((month) => {
                            const key = `${sponsorshipId}:${month.period}`;
                            const checked = Boolean(selectedMap[key]);
                            const monthName = ARABIC_MONTHS[month.billing_month - 1] ?? '';

                            return (
                                <div
                                    key={key}
                                    className={`p-3 flex flex-col items-center justify-between gap-2 text-center transition-colors ${
                                        month.state === 'covered'
                                            ? 'bg-status-active/[0.04]'
                                            : month.state === 'shortfall'
                                              ? 'bg-status-warning/[0.06]'
                                              : checked
                                                ? 'bg-primary/[0.08] ring-1 ring-inset ring-primary'
                                                : 'hover:bg-secondary/40'
                                    }`}
                                >
                                    <div className="space-y-0.5">
                                        <p className="text-xs font-bold text-foreground">{monthName}</p>
                                        <p className="font-numeral text-[11px] text-muted-foreground" dir="ltr">
                                            {month.period}
                                        </p>
                                    </div>

                                    {month.state === 'covered' && (
                                        <div className="space-y-1">
                                            <span className="inline-flex items-center justify-center text-status-active">
                                                <Check className="h-4 w-4 stroke-[2.5]" />
                                            </span>
                                            <p className="font-numeral text-xs font-bold text-foreground tabular-nums" dir="ltr">
                                                {month.paid_amount}
                                            </p>
                                            <StatusBadge
                                                tone="active"
                                                label={month.is_future ? 'مدفوع' : 'مغطى'}
                                            />
                                            {toCents(month.surplus) > 0n && (
                                                <p className="text-[10px] text-status-active font-numeral" dir="ltr">
                                                    +{month.surplus} صدقة
                                                </p>
                                            )}
                                        </div>
                                    )}

                                    {month.state === 'shortfall' && (
                                        <div className="space-y-1">
                                            <span className="inline-flex items-center justify-center text-status-warning">
                                                <Minus className="h-4 w-4 stroke-[2.5]" />
                                            </span>
                                            <p className="font-numeral text-[11px] text-foreground tabular-nums" dir="ltr">
                                                {month.paid_amount} / {month.required_amount}
                                            </p>
                                            <p className="text-[10px] text-status-warning font-semibold tabular-nums" dir="ltr">
                                                -{month.remaining}
                                            </p>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() => onOpenTopUp(orphanName, month)}
                                            >
                                                <PlusCircle className="h-3 w-3" />
                                                تكميل
                                            </Button>
                                        </div>
                                    )}

                                    {month.state === 'eligible' && (() => {
                                        const requiredCents = toCents(month.required_amount ?? '0.00');
                                        const insufficient =
                                            !checked &&
                                            remainingAvailableCents !== null &&
                                            requiredCents > remainingAvailableCents;

                                        return (
                                            <button
                                                type="button"
                                                disabled={insufficient}
                                                onClick={() => onToggleMonth(sponsorshipId, orphanName, month)}
                                                className={`w-full flex flex-col items-center gap-1 ${
                                                    insufficient
                                                        ? 'opacity-45 cursor-not-allowed'
                                                        : 'cursor-pointer'
                                                }`}
                                            >
                                                <span
                                                    className={`inline-flex h-5 w-5 items-center justify-center rounded-full border ${
                                                        checked
                                                            ? 'border-primary bg-primary text-primary-foreground'
                                                            : 'border-border text-muted-foreground'
                                                    }`}
                                                >
                                                    {checked ? <Check className="h-3 w-3" /> : null}
                                                </span>
                                                <span className="font-numeral text-xs font-bold text-foreground tabular-nums" dir="ltr">
                                                    {month.required_amount}
                                                </span>
                                                <StatusBadge
                                                    tone={checked ? 'active' : insufficient ? 'error' : 'info'}
                                                    label={
                                                        checked
                                                            ? 'مختار'
                                                            : insufficient
                                                              ? 'الرصيد لا يكفي'
                                                              : month.is_future
                                                                ? 'مستقبلي'
                                                                : 'مؤهل'
                                                    }
                                                />
                                            </button>
                                        );
                                    })()}

                                    {month.state === 'unavailable' && (
                                        <div className="space-y-1">
                                            <span className="inline-flex items-center justify-center text-muted-foreground/50">
                                                <Minus className="h-4 w-4" />
                                            </span>
                                            <p className="text-[10px] text-muted-foreground">غير متاح</p>
                                        </div>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                </div>
            </div>
        </div>
    );
}

export default function AllocationsCreate({
    sponsors,
    selectedSponsorId,
    canViewSponsorAccount,
    canFetchEligibleMonths,
}: AllocationsCreateProps) {
    const initialSponsorId = useMemo(() => {
        if (selectedSponsorId && sponsors.some((s) => s.id === selectedSponsorId)) {
            return String(selectedSponsorId);
        }
        return sponsors[0]?.id ? String(sponsors[0].id) : '';
    }, [selectedSponsorId, sponsors]);

    const [sponsorId, setSponsorId] = useState(initialSponsorId);
    const [selectedYear, setSelectedYear] = useState<number>(() => new Date().getFullYear());
    const [eligibleBySponsorship, setEligibleBySponsorship] = useState<
        Record<number, EligibleMonthsResponse>
    >({});
    const [loadingIds, setLoadingIds] = useState<Record<number, boolean>>({});
    const [loadError, setLoadError] = useState<string | null>(null);
    const [selectedMap, setSelectedMap] = useState<Record<string, SelectedItemKey>>({});
    const [topUpTarget, setTopUpTarget] = useState<{
        orphanName: string;
        month: AnnualMonthCoverage;
    } | null>(null);

    const currentSponsor = useMemo(
        () => sponsors.find((s) => String(s.id) === sponsorId) ?? null,
        [sponsors, sponsorId],
    );

    const form = useForm({
        sponsor_id: initialSponsorId ? Number(initialSponsorId) : 0,
        items: [] as Array<{
            sponsorship_id: number;
            billing_year: number;
            billing_month: number;
        }>,
        notes: '',
    });

    const topUpForm = useForm({
        base_item_id: 0,
        amount: '',
        notes: '',
    });

    const fetchYearData = useCallback(async () => {
        setLoadError(null);
        setEligibleBySponsorship({});

        if (!currentSponsor || !canFetchEligibleMonths) {
            return;
        }

        for (const sp of currentSponsor.active_sponsorships) {
            setLoadingIds((prev) => ({ ...prev, [sp.id]: true }));
            try {
                const response = await fetch(
                    `/sponsorships/${sp.id}/eligible-months?year=${selectedYear}`,
                    { headers: { Accept: 'application/json' } },
                );
                if (!response.ok) {
                    throw new Error('تعذّر تحميل بيانات التغطية.');
                }
                const json = (await response.json()) as EligibleMonthsResponse;
                setEligibleBySponsorship((prev) => ({ ...prev, [sp.id]: json }));
            } catch {
                setLoadError('تعذّر تحميل بعض بيانات الأشهر لهذه الكفالة.');
            } finally {
                setLoadingIds((prev) => ({ ...prev, [sp.id]: false }));
            }
        }
    }, [currentSponsor, canFetchEligibleMonths, selectedYear]);

    useEffect(() => {
        setSelectedMap({});
    }, [currentSponsor]);

    useEffect(() => {
        void fetchYearData();
    }, [fetchYearData]);

    const selectedItems = useMemo(() => Object.values(selectedMap), [selectedMap]);
    const selectedTotalCents = useMemo(
        () => selectedItems.reduce((sum, item) => sum + toCents(item.total_amount), 0n),
        [selectedItems],
    );
    const estimatedTotal = useMemo(() => formatCents(selectedTotalCents), [selectedTotalCents]);
    const remainingAvailableCents = useMemo(() => {
        if (!canViewSponsorAccount || !currentSponsor?.balance) {
            return null;
        }
        return toCents(currentSponsor.balance.available_to_spend) - selectedTotalCents;
    }, [canViewSponsorAccount, currentSponsor, selectedTotalCents]);
    const remainingAvailableFormatted = useMemo(
        () =>
            remainingAvailableCents !== null
                ? formatCents(remainingAvailableCents < 0n ? 0n : remainingAvailableCents)
                : null,
        [remainingAvailableCents],
    );

    const toggleMonth = (
        sponsorshipId: number,
        orphanName: string,
        month: AnnualMonthCoverage,
    ) => {
        if (month.state !== 'eligible' || !month.required_amount) {
            return;
        }
        const key = `${sponsorshipId}:${month.period}`;
        setSelectedMap((prev) => {
            const next = { ...prev };
            if (next[key]) {
                delete next[key];
                return next;
            }
            // Prevent selecting if sponsor's remaining available balance cannot cover this month.
            if (remainingAvailableCents !== null && toCents(month.required_amount!) > remainingAvailableCents) {
                return prev;
            }
            next[key] = {
                sponsorship_id: sponsorshipId,
                billing_year: month.billing_year,
                billing_month: month.billing_month,
                period: month.period,
                total_amount: month.required_amount!,
                orphan_name: orphanName,
            };
            return next;
        });
    };

    const openTopUpDialog = (orphanName: string, month: AnnualMonthCoverage) => {
        if (!month.base_item_id) return;
        topUpForm.clearErrors();
        topUpForm.setData({
            base_item_id: month.base_item_id,
            amount: month.remaining,
            notes: '',
        });
        setTopUpTarget({ orphanName, month });
    };

    const handleTopUpSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!topUpTarget) return;

        topUpForm.post('/allocations/top-up', {
            preserveScroll: true,
            onSuccess: () => {
                setTopUpTarget(null);
                topUpForm.reset();
                void fetchYearData();
            },
        });
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!currentSponsor || selectedItems.length === 0) return;

        form.transform((data) => ({
            sponsor_id: currentSponsor.id,
            items: selectedItems.map((item) => ({
                sponsorship_id: item.sponsorship_id,
                billing_year: item.billing_year,
                billing_month: item.billing_month,
            })),
            notes: data.notes.trim() || null,
        }));

        form.post('/allocations', {
            preserveScroll: true,
            onSuccess: () => {
                setSelectedMap({});
                void fetchYearData();
            },
        });
    };

    return (
        <AppShell title="إنشاء تخصيص جديد" activeNavId="allocations">
            <Head title="إنشاء تخصيص جديد" />
            <PageHeader
                title="إنشاء تخصيص جديد"
                subtitle="اختر الكفيل ثم حدد الأشهر المؤهلة (الحالية أو السابقة أو المستقبلية) عبر الخط الزمني السنوي"
                breadcrumb="الرئيسية / التخصيصات / جديد"
                action={
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => router.visit('/allocations')}
                    >
                        <ArrowRight className="h-4 w-4" />
                        العودة
                    </Button>
                }
            />

            <form onSubmit={handleSubmit} className="space-y-6">
                <Card className="theme-card p-6 space-y-4">
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 items-start">
                        <FormField label="الكفيل" required error={form.errors.sponsor_id}>
                            <Select
                                value={sponsorId}
                                onChange={(e) => setSponsorId(e.target.value)}
                                options={sponsors.map((s) => ({
                                    value: String(s.id),
                                    label: `${s.full_name} (${s.sponsor_code})`,
                                }))}
                            />
                        </FormField>

                        {canViewSponsorAccount && currentSponsor?.balance && (
                            <div className="grid grid-cols-3 gap-3 text-sm rounded-[var(--radius-control)] border border-border p-3">
                                <div>
                                    <p className="text-xs text-muted-foreground">رصيد الدفتر</p>
                                    <p className="font-numeral font-bold tabular-nums mt-0.5" dir="ltr">
                                        {currentSponsor.balance.ledger_balance}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">محجوز معلق</p>
                                    <p className="font-numeral font-bold tabular-nums mt-0.5" dir="ltr">
                                        {currentSponsor.balance.pending_reserved}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">المتاح بعد التحديد</p>
                                    <p className="font-numeral font-bold text-primary tabular-nums mt-0.5" dir="ltr">
                                        {remainingAvailableFormatted ?? currentSponsor.balance.available_to_spend}
                                    </p>
                                    {selectedTotalCents > 0n && (
                                        <p className="text-[10px] text-muted-foreground font-numeral tabular-nums" dir="ltr">
                                            الأصلي: {currentSponsor.balance.available_to_spend}
                                        </p>
                                    )}
                                </div>
                            </div>
                        )}
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
                        <span className="text-sm font-semibold text-foreground">
                            سنة الخط الزمني
                        </span>
                        <div className="flex items-center gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                aria-label="السنة السابقة"
                                onClick={() => setSelectedYear((y) => y - 1)}
                            >
                                <ChevronRight className="h-4 w-4" />
                            </Button>
                            <span
                                className="font-numeral text-base font-bold tabular-nums min-w-[4rem] text-center"
                                dir="ltr"
                            >
                                {selectedYear}
                            </span>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                aria-label="السنة التالية"
                                onClick={() => setSelectedYear((y) => y + 1)}
                            >
                                <ChevronLeft className="h-4 w-4" />
                            </Button>
                        </div>
                    </div>

                    {!canFetchEligibleMonths && (
                        <Alert variant="warning" title="صلاحية عرض الأشهر غير متاحة">
                            عرض الأشهر المؤهلة يتطلب صلاحية استعراض التخصيصات.
                        </Alert>
                    )}

                    {loadError && (
                        <Alert variant="destructive" title="تعذّر تحميل الأشهر">
                            {loadError}
                        </Alert>
                    )}
                </Card>

                {!currentSponsor || currentSponsor.active_sponsorships.length === 0 ? (
                    <Card className="theme-card p-6">
                        <EmptyState
                            title="لا توجد كفالات نشطة لهذا الكفيل"
                            description="لا يمكن التخصيص إلا لعقود الكفالة النشطة التابعة لنفس الكفيل."
                        />
                    </Card>
                ) : (
                    <div className="space-y-4">
                        {currentSponsor.active_sponsorships.map((sp) => {
                            const eligible = eligibleBySponsorship[sp.id];
                            const isLoading = Boolean(loadingIds[sp.id]);
                            const annualMonths = eligible?.annual_months ?? [];

                            if (isLoading) {
                                return (
                                    <Card key={sp.id} className="theme-card p-5">
                                        <p className="text-sm text-muted-foreground">
                                            جارٍ تحميل الخط الزمني السنوي لـ {sp.orphan_name ?? '—'}...
                                        </p>
                                    </Card>
                                );
                            }

                            if (annualMonths.length === 0) {
                                return (
                                    <Card key={sp.id} className="theme-card p-5">
                                        <p className="text-sm text-muted-foreground">
                                            لا تتوفر بيانات أشهر لـ {sp.orphan_name ?? '—'} في هذه السنة.
                                        </p>
                                    </Card>
                                );
                            }

                            return (
                                <DraggableTimelineRail
                                    key={sp.id}
                                    sponsorshipId={sp.id}
                                    sponsorName={currentSponsor.full_name}
                                    orphanName={sp.orphan_name ?? '—'}
                                    orphanCode={sp.orphan_code ?? '—'}
                                    year={selectedYear}
                                    lastCoveredMonth={eligible?.last_covered_month ?? null}
                                    annualMonths={annualMonths}
                                    selectedMap={selectedMap}
                                    remainingAvailableCents={remainingAvailableCents}
                                    onToggleMonth={toggleMonth}
                                    onOpenTopUp={openTopUpDialog}
                                />
                            );
                        })}
                    </div>
                )}

                <Card className="theme-card p-6 space-y-4">
                    <FormField label="ملاحظات التخصيص" error={form.errors.notes}>
                        <Textarea
                            rows={2}
                            value={form.data.notes}
                            onChange={(e) => form.setData('notes', e.target.value)}
                            placeholder="ملاحظات اختيارية..."
                        />
                    </FormField>

                    {form.errors.items && (
                        <Alert variant="destructive" title="تعذّر تنفيذ التخصيص">
                            {form.errors.items}
                        </Alert>
                    )}

                    <div className="flex flex-wrap items-center justify-between gap-4 border-t border-border pt-4">
                        <div className="text-sm space-y-1">
                            <p className="text-muted-foreground">
                                عدد الأشهر المختارة:{' '}
                                <span className="font-numeral font-bold text-foreground tabular-nums">
                                    {selectedItems.length}
                                </span>
                            </p>
                            <p className="text-muted-foreground">
                                الإجمالي التقديري (يُعتمد من الخادم):{' '}
                                <span
                                    className="font-numeral text-lg font-bold text-primary tabular-nums"
                                    dir="ltr"
                                >
                                    {estimatedTotal}
                                </span>
                            </p>
                        </div>

                        <Button
                            type="submit"
                            variant="primary"
                            disabled={selectedItems.length === 0 || form.processing}
                        >
                            <CheckCircle2 className="h-4 w-4" />
                            {form.processing ? 'جارٍ تنفيذ التخصيص...' : 'تأكيد التخصيص'}
                        </Button>
                    </div>
                </Card>
            </form>

            <Dialog
                open={topUpTarget !== null}
                onClose={() => setTopUpTarget(null)}
                title="تكميل فرق التسعيرة"
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setTopUpTarget(null)}>
                            إلغاء
                        </Button>
                        <Button
                            type="submit"
                            form="top-up-allocation-form"
                            variant="primary"
                            disabled={topUpForm.processing}
                        >
                            {topUpForm.processing ? 'جارٍ التكميل...' : 'تأكيد الدفعة التكميلية'}
                        </Button>
                    </div>
                }
            >
                <form id="top-up-allocation-form" onSubmit={handleTopUpSubmit} className="space-y-4">
                    <Alert variant="info" title="مؤشر تشغيلي — ليس ديناً">
                        اليتيم: {topUpTarget?.orphanName} · الشهر:{' '}
                        <span className="font-numeral font-semibold" dir="ltr">
                            {topUpTarget?.month.period}
                        </span>
                        <br />
                        الفرق المتبقي للتغطية الكاملة:{' '}
                        <span className="font-numeral font-bold tabular-nums" dir="ltr">
                            {topUpTarget?.month.remaining}
                        </span>
                    </Alert>
                    <FormField
                        label="مبلغ التكميل"
                        required
                        error={topUpForm.errors.amount ?? topUpForm.errors.base_item_id}
                    >
                        <Input
                            dir="ltr"
                            className="font-numeral tabular-nums"
                            placeholder="0.00"
                            value={topUpForm.data.amount}
                            onChange={(e) => topUpForm.setData('amount', e.target.value)}
                        />
                    </FormField>
                    <FormField label="ملاحظات" error={topUpForm.errors.notes}>
                        <Textarea
                            rows={2}
                            value={topUpForm.data.notes}
                            onChange={(e) => topUpForm.setData('notes', e.target.value)}
                        />
                    </FormField>
                </form>
            </Dialog>
        </AppShell>
    );
}

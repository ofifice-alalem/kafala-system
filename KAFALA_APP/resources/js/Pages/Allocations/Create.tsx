import { useCallback, useEffect, useMemo, useRef, useState, type FormEvent, type PointerEvent } from 'react';
import { Head, router } from '@inertiajs/react';
import { ArrowRight, Check, CheckCircle2, ChevronLeft, ChevronRight, Minus, PlusCircle } from 'lucide-react';
import {
    Alert,
    Button,
    Card,
    EmptyState,
    FormField,
    PageHeader,
    Select,
    Textarea,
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

interface SelectedItem {
    kind: 'base' | 'top_up';
    sponsorship_id: number;
    base_item_id: number | null;
    billing_year: number;
    billing_month: number;
    period: string;
    amount: string;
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

function csrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

interface SingleOrphanTimelineProps {
    sponsorshipId: number;
    orphanName: string;
    orphanCode: string;
    lastCoveredMonth: string | null;
    annualMonths: AnnualMonthCoverage[];
    selectedMap: Record<string, SelectedItem>;
    remainingAvailableCents: bigint | null;
    onToggleMonth: (sponsorshipId: number, orphanName: string, month: AnnualMonthCoverage) => void;
    onToggleTopUp: (sponsorshipId: number, orphanName: string, month: AnnualMonthCoverage) => void;
}

function SingleOrphanTimeline({
    sponsorshipId,
    orphanName,
    orphanCode,
    lastCoveredMonth,
    annualMonths,
    selectedMap,
    remainingAvailableCents,
    onToggleMonth,
    onToggleTopUp,
}: SingleOrphanTimelineProps) {
    const scrollRef = useRef<HTMLDivElement | null>(null);
    const dragState = useRef<{ active: boolean; startX: number; scrollLeft: number }>({
        active: false,
        startX: 0,
        scrollLeft: 0,
    });

    const scrollByStep = (delta: number) => {
        scrollRef.current?.scrollBy({ left: delta, behavior: 'smooth' });
    };

    const handlePointerDown = (e: PointerEvent<HTMLDivElement>) => {
        if (!scrollRef.current || (e.target as HTMLElement).closest('button')) return;
        dragState.current = {
            active: true,
            startX: e.clientX,
            scrollLeft: scrollRef.current.scrollLeft,
        };
    };

    const handlePointerMove = (e: PointerEvent<HTMLDivElement>) => {
        if (!dragState.current.active || !scrollRef.current) return;
        scrollRef.current.scrollLeft =
            dragState.current.scrollLeft - (e.clientX - dragState.current.startX);
    };

    const endDrag = () => {
        dragState.current.active = false;
    };

    return (
        <section className="theme-card overflow-hidden">
            <div className="px-5 py-3.5 border-b border-border flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-3">
                    <div>
                        <h2 className="text-base font-bold text-foreground">{orphanName}</h2>
                        <p className="text-xs text-muted-foreground font-numeral" dir="ltr">
                            {orphanCode}
                        </p>
                    </div>
                    <span className="text-xs text-muted-foreground border border-border px-2.5 py-1 rounded-[var(--radius-control)]">
                        آخر شهر مغطى:{' '}
                        <span className="font-numeral font-semibold text-foreground" dir="ltr">
                            {lastCoveredMonth ?? 'لا يوجد'}
                        </span>
                    </span>
                </div>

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
                className="overflow-x-auto cursor-grab active:cursor-grabbing select-none px-6 py-7"
            >
                <div className="relative grid grid-cols-12 items-start min-w-[920px]">
                    {/* Straight connecting line centered precisely behind the circular nodes (MIRAGE SponsorLineTimeline aesthetic) */}
                    <span
                        aria-hidden="true"
                        className="absolute right-[4.16%] left-[4.16%] top-[40px] h-[2px] bg-border z-0"
                    />

                    {annualMonths.map((month) => {
                        const key = `${sponsorshipId}:${month.period}`;
                        const isSelected = Boolean(selectedMap[key]);
                        const monthName = ARABIC_MONTHS[month.billing_month - 1] ?? '';

                        const isCovered = month.state === 'covered';
                        const isShortfall = month.state === 'shortfall';
                        const isEligible = month.state === 'eligible';

                        const neededCents = isShortfall
                            ? toCents(month.remaining)
                            : isEligible
                              ? toCents(month.required_amount ?? '0.00')
                              : 0n;
                        const insufficient =
                            (isShortfall || isEligible) &&
                            !isSelected &&
                            remainingAvailableCents !== null &&
                            neededCents > remainingAvailableCents;

                        const interactive = (isEligible || isShortfall) && !insufficient;

                        const circleClasses = isCovered
                            ? 'border-status-active text-status-active'
                            : isSelected
                              ? 'border-primary bg-primary text-primary-foreground'
                              : isShortfall
                                ? 'border-status-warning text-status-warning'
                                : isEligible
                                  ? insufficient
                                      ? 'border-border text-muted-foreground/40'
                                      : 'border-border text-muted-foreground hover:border-primary hover:text-primary'
                                  : 'border-border/60 text-muted-foreground/40';

                        const tintClasses = isCovered
                            ? 'bg-status-active/10'
                            : isShortfall && !isSelected
                              ? 'bg-status-warning/10'
                              : '';

                        const handleClick = () => {
                            if (isEligible) {
                                onToggleMonth(sponsorshipId, orphanName, month);
                            } else if (isShortfall) {
                                onToggleTopUp(sponsorshipId, orphanName, month);
                            }
                        };

                        return (
                            <div
                                key={key}
                                className="relative z-10 flex flex-col items-center gap-2.5 text-center"
                            >
                                <span className="text-[11px] font-semibold text-muted-foreground">
                                    {monthName}
                                </span>

                                <button
                                    type="button"
                                    disabled={!interactive}
                                    onClick={handleClick}
                                    title={
                                        isCovered
                                            ? `${month.period} — مدفوع ${month.paid_amount}`
                                            : isShortfall
                                              ? `${month.period} — فرق ${month.remaining}`
                                              : isEligible
                                                ? `${month.period} — ${month.required_amount}`
                                                : `${month.period} — غير متاح`
                                    }
                                    className={`relative h-9 w-9 rounded-full border-2 bg-background overflow-hidden flex items-center justify-center transition-transform ${
                                        interactive ? 'hover:scale-110 cursor-pointer' : 'cursor-not-allowed'
                                    } ${insufficient ? 'opacity-45' : ''} ${circleClasses}`}
                                >
                                    {tintClasses && (
                                        <span aria-hidden="true" className={`absolute inset-0 ${tintClasses}`} />
                                    )}
                                    <span className="relative z-10 flex items-center justify-center">
                                        {isCovered || isSelected ? (
                                            <Check className="h-4 w-4 stroke-[2.5]" />
                                        ) : isShortfall ? (
                                            <PlusCircle className="h-4 w-4 stroke-[2.2]" />
                                        ) : isEligible ? (
                                            <span className="font-numeral text-[11px] font-bold">
                                                {String(month.billing_month).padStart(2, '0')}
                                            </span>
                                        ) : (
                                            <Minus className="h-3.5 w-3.5" />
                                        )}
                                    </span>
                                </button>

                                <div className="space-y-0.5 leading-tight">
                                    <p
                                        dir="ltr"
                                        className={`font-numeral text-[11px] font-semibold tabular-nums ${
                                            isCovered || isSelected
                                                ? 'text-foreground'
                                                : isShortfall
                                                  ? 'text-status-warning'
                                                  : isEligible && !insufficient
                                                    ? 'text-foreground'
                                                    : 'text-muted-foreground/50'
                                        }`}
                                    >
                                        {isCovered
                                            ? month.paid_amount
                                            : isShortfall
                                              ? `+${month.remaining}`
                                              : isEligible
                                                ? month.required_amount
                                                : '—'}
                                    </p>
                                    <p className="text-[10px] text-muted-foreground">
                                        {isCovered
                                            ? toCents(month.surplus) > 0n
                                                ? `+${month.surplus} صدقة`
                                                : month.is_future
                                                  ? 'مدفوع'
                                                  : 'مغطى'
                                            : isShortfall
                                              ? isSelected
                                                  ? 'محدد للتكميل'
                                                  : insufficient
                                                    ? 'لا يكفي'
                                                    : 'تكميل'
                                              : isEligible
                                                ? isSelected
                                                    ? 'مختار'
                                                    : insufficient
                                                      ? 'لا يكفي'
                                                      : month.is_future
                                                        ? 'مستقبلي'
                                                        : 'مؤهل'
                                                : 'غير متاح'}
                                    </p>
                                </div>
                            </div>
                        );
                    })}
                </div>
            </div>
        </section>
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
    const [submitError, setSubmitError] = useState<string | null>(null);
    const [submitting, setSubmitting] = useState(false);
    const [notes, setNotes] = useState('');
    const [selectedMap, setSelectedMap] = useState<Record<string, SelectedItem>>({});

    const currentSponsor = useMemo(
        () => sponsors.find((s) => String(s.id) === sponsorId) ?? null,
        [sponsors, sponsorId],
    );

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
        setSubmitError(null);
    }, [currentSponsor]);

    useEffect(() => {
        void fetchYearData();
    }, [fetchYearData]);

    const selectedItems = useMemo(() => Object.values(selectedMap), [selectedMap]);
    const selectedTotalCents = useMemo(
        () => selectedItems.reduce((sum, item) => sum + toCents(item.amount), 0n),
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
        if (month.state !== 'eligible' || !month.required_amount) return;
        const key = `${sponsorshipId}:${month.period}`;
        setSelectedMap((prev) => {
            const next = { ...prev };
            if (next[key]) {
                delete next[key];
                return next;
            }
            if (
                remainingAvailableCents !== null &&
                toCents(month.required_amount!) > remainingAvailableCents
            ) {
                return prev;
            }
            next[key] = {
                kind: 'base',
                sponsorship_id: sponsorshipId,
                base_item_id: null,
                billing_year: month.billing_year,
                billing_month: month.billing_month,
                period: month.period,
                amount: month.required_amount!,
                orphan_name: orphanName,
            };
            return next;
        });
    };

    const toggleTopUp = (
        sponsorshipId: number,
        orphanName: string,
        month: AnnualMonthCoverage,
    ) => {
        if (month.state !== 'shortfall' || !month.base_item_id) return;
        const key = `${sponsorshipId}:${month.period}`;
        setSelectedMap((prev) => {
            const next = { ...prev };
            if (next[key]) {
                delete next[key];
                return next;
            }
            if (
                remainingAvailableCents !== null &&
                toCents(month.remaining) > remainingAvailableCents
            ) {
                return prev;
            }
            next[key] = {
                kind: 'top_up',
                sponsorship_id: sponsorshipId,
                base_item_id: month.base_item_id,
                billing_year: month.billing_year,
                billing_month: month.billing_month,
                period: month.period,
                amount: month.remaining,
                orphan_name: orphanName,
            };
            return next;
        });
    };

    const handleSubmit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!currentSponsor || selectedItems.length === 0 || submitting) return;

        setSubmitError(null);
        setSubmitting(true);

        const baseItems = selectedItems.filter((item) => item.kind === 'base');
        const topUpItems = selectedItems.filter((item) => item.kind === 'top_up');
        const trimmedNotes = notes.trim() || null;

        const headers = {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-XSRF-TOKEN': csrfToken(),
        };

        try {
            if (baseItems.length > 0) {
                const res = await fetch('/allocations', {
                    method: 'POST',
                    headers,
                    body: JSON.stringify({
                        sponsor_id: currentSponsor.id,
                        items: baseItems.map((item) => ({
                            sponsorship_id: item.sponsorship_id,
                            billing_year: item.billing_year,
                            billing_month: item.billing_month,
                        })),
                        notes: trimmedNotes,
                    }),
                });
                if (!res.ok) {
                    const err = (await res.json().catch(() => null)) as { message?: string } | null;
                    throw new Error(err?.message ?? 'تعذّر حفظ التخصيصات الجديدة.');
                }
            }

            for (const item of topUpItems) {
                const res = await fetch('/allocations/top-up', {
                    method: 'POST',
                    headers,
                    body: JSON.stringify({
                        base_item_id: item.base_item_id,
                        amount: item.amount,
                        notes: trimmedNotes,
                    }),
                });
                if (!res.ok) {
                    const err = (await res.json().catch(() => null)) as { message?: string } | null;
                    throw new Error(err?.message ?? `تعذّر تكميل شهر ${item.period}.`);
                }
            }

            setSelectedMap({});
            setNotes('');
            router.reload({ only: ['sponsors'] });
            await fetchYearData();
        } catch (err) {
            setSubmitError(err instanceof Error ? err.message : 'حدث خطأ أثناء تنفيذ التخصيص.');
        } finally {
            setSubmitting(false);
        }
    };

    const baseCount = selectedItems.filter((i) => i.kind === 'base').length;
    const topUpCount = selectedItems.filter((i) => i.kind === 'top_up').length;

    return (
        <AppShell title="إنشاء تخصيص جديد" activeNavId="allocations">
            <Head title="إنشاء تخصيص جديد" />
            <PageHeader
                title="إنشاء تخصيص جديد"
                subtitle="اختر الكفيل ثم حدد الأشهر المؤهلة أو أشهر التكميل مباشرة من الخط الزمني الموحد ثم أكّد التخصيص مرة واحدة"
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

            <form onSubmit={handleSubmit} className="space-y-5">
                <Card className="theme-card p-5 space-y-4">
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 items-start">
                        <FormField label="الكفيل" required>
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

                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3">
                        <span className="text-xs text-muted-foreground">
                            خط زمني واحد لكل يتيم — اسحب أفقياً أو استخدم أسهم التمرير، وتنقّل بين السنوات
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
                                            جارٍ تحميل الخط الزمني لـ {sp.orphan_name ?? '—'}...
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
                                <SingleOrphanTimeline
                                    key={sp.id}
                                    sponsorshipId={sp.id}
                                    orphanName={sp.orphan_name ?? '—'}
                                    orphanCode={sp.orphan_code ?? '—'}
                                    lastCoveredMonth={eligible?.last_covered_month ?? null}
                                    annualMonths={annualMonths}
                                    selectedMap={selectedMap}
                                    remainingAvailableCents={remainingAvailableCents}
                                    onToggleMonth={toggleMonth}
                                    onToggleTopUp={toggleTopUp}
                                />
                            );
                        })}
                    </div>
                )}

                <Card className="theme-card p-5 space-y-4">
                    <FormField label="ملاحظات التخصيص">
                        <Textarea
                            rows={2}
                            value={notes}
                            onChange={(e) => setNotes(e.target.value)}
                            placeholder="ملاحظات اختيارية..."
                        />
                    </FormField>

                    {submitError && (
                        <Alert variant="destructive" title="تعذّر تنفيذ التخصيص">
                            {submitError}
                        </Alert>
                    )}

                    <div className="flex flex-wrap items-center justify-between gap-4 border-t border-border pt-4">
                        <div className="text-sm space-y-1">
                            <p className="text-muted-foreground">
                                الأشهر المحددة:{' '}
                                <span className="font-numeral font-bold text-foreground tabular-nums">
                                    {baseCount}
                                </span>
                                {topUpCount > 0 && (
                                    <>
                                        {' '}· التكميلات المحددة:{' '}
                                        <span className="font-numeral font-bold text-foreground tabular-nums">
                                            {topUpCount}
                                        </span>
                                    </>
                                )}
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
                            disabled={selectedItems.length === 0 || submitting}
                        >
                            <CheckCircle2 className="h-4 w-4" />
                            {submitting ? 'جارٍ تنفيذ التخصيص...' : 'تأكيد التخصيص'}
                        </Button>
                    </div>
                </Card>
            </form>
        </AppShell>
    );
}

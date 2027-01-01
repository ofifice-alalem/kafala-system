import { useCallback, useEffect, useMemo, useState, type FormEvent } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { ArrowRight, CheckCircle2, ChevronLeft, ChevronRight, PlusCircle } from 'lucide-react';
import {
    Alert,
    Button,
    Card,
    Checkbox,
    Dialog,
    EmptyState,
    FormField,
    Input,
    PageHeader,
    Select,
    StatusBadge,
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
            } else {
                next[key] = {
                    sponsorship_id: sponsorshipId,
                    billing_year: month.billing_year,
                    billing_month: month.billing_month,
                    period: month.period,
                    total_amount: month.required_amount!,
                    orphan_name: orphanName,
                };
            }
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

    const selectedItems = useMemo(() => Object.values(selectedMap), [selectedMap]);
    const estimatedTotal = useMemo(
        () => formatCents(selectedItems.reduce((sum, item) => sum + toCents(item.total_amount), 0n)),
        [selectedItems],
    );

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
                                    <p className="text-xs text-muted-foreground">المتاح للإنفاق</p>
                                    <p className="font-numeral font-bold text-primary tabular-nums mt-0.5" dir="ltr">
                                        {currentSponsor.balance.available_to_spend}
                                    </p>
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

                            return (
                                <Card key={sp.id} className="theme-card p-5 space-y-4">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <h2 className="text-base font-bold text-foreground">
                                                {sp.orphan_name ?? '—'}
                                            </h2>
                                            <p className="text-xs text-muted-foreground font-numeral" dir="ltr">
                                                {sp.orphan_code ?? '—'}
                                            </p>
                                        </div>
                                        {eligible && (
                                            <p className="text-xs text-muted-foreground">
                                                آخر شهر مغطى:{' '}
                                                <span className="font-numeral font-semibold" dir="ltr">
                                                    {eligible.last_covered_month ?? 'لا يوجد'}
                                                </span>
                                            </p>
                                        )}
                                    </div>

                                    {isLoading ? (
                                        <p className="text-sm text-muted-foreground">
                                            جارٍ تحميل الخط الزمني السنوي...
                                        </p>
                                    ) : annualMonths.length === 0 ? (
                                        <p className="text-sm text-muted-foreground">
                                            لا تتوفر بيانات أشهر لهذه السنة.
                                        </p>
                                    ) : (
                                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                                            {annualMonths.map((month) => {
                                                const key = `${sp.id}:${month.period}`;
                                                const checked = Boolean(selectedMap[key]);
                                                const monthName =
                                                    ARABIC_MONTHS[month.billing_month - 1] ?? '';

                                                return (
                                                    <div
                                                        key={key}
                                                        className={`rounded-[var(--radius-control)] border p-3 space-y-2 ${
                                                            month.state === 'covered'
                                                                ? 'border-status-active/40 bg-status-active/5'
                                                                : month.state === 'shortfall'
                                                                  ? 'border-status-warning/50 bg-status-warning/5'
                                                                  : checked
                                                                    ? 'border-primary bg-primary/5'
                                                                    : 'border-border'
                                                        }`}
                                                    >
                                                        <div className="flex items-center justify-between gap-2">
                                                            {month.state === 'eligible' ? (
                                                                <Checkbox
                                                                    checked={checked}
                                                                    onChange={() =>
                                                                        toggleMonth(
                                                                            sp.id,
                                                                            sp.orphan_name ?? '—',
                                                                            month,
                                                                        )
                                                                    }
                                                                    label={`${monthName} (${month.billing_month})`}
                                                                />
                                                            ) : (
                                                                <span className="text-sm font-semibold text-foreground">
                                                                    {monthName}{' '}
                                                                    <span className="font-numeral text-xs text-muted-foreground">
                                                                        ({month.billing_month})
                                                                    </span>
                                                                </span>
                                                            )}

                                                            {month.state === 'covered' && (
                                                                <StatusBadge
                                                                    tone="active"
                                                                    label={month.is_future ? 'مدفوع مستقبلي' : 'مغطى'}
                                                                />
                                                            )}
                                                            {month.state === 'shortfall' && (
                                                                <StatusBadge
                                                                    tone="warning"
                                                                    label="فرق تسعيرة"
                                                                />
                                                            )}
                                                            {month.state === 'eligible' && month.is_future && (
                                                                <StatusBadge tone="info" label="مستقبلي" />
                                                            )}
                                                            {month.state === 'eligible' && month.is_retroactive && (
                                                                <StatusBadge tone="info" label="أثر رجعي" />
                                                            )}
                                                        </div>

                                                        <div className="text-xs text-muted-foreground space-y-1">
                                                            <p className="font-numeral" dir="ltr">
                                                                {month.period}
                                                            </p>

                                                            {month.state === 'covered' && (
                                                                <>
                                                                    <p className="text-foreground font-semibold">
                                                                        المدفوع:{' '}
                                                                        <span className="font-numeral tabular-nums" dir="ltr">
                                                                            {month.paid_amount}
                                                                        </span>
                                                                    </p>
                                                                    {toCents(month.surplus) > 0n && (
                                                                        <p className="text-status-active">
                                                                            فائض (صدقة لليتيم):{' '}
                                                                            <span className="font-numeral tabular-nums" dir="ltr">
                                                                                {month.surplus}
                                                                            </span>
                                                                        </p>
                                                                    )}
                                                                </>
                                                            )}

                                                            {month.state === 'shortfall' && (
                                                                <div className="space-y-1.5">
                                                                    <p>
                                                                        المدفوع:{' '}
                                                                        <span className="font-numeral font-semibold text-foreground tabular-nums" dir="ltr">
                                                                            {month.paid_amount}
                                                                        </span>{' '}
                                                                        / المطلوب:{' '}
                                                                        <span className="font-numeral font-semibold text-foreground tabular-nums" dir="ltr">
                                                                            {month.required_amount}
                                                                        </span>
                                                                    </p>
                                                                    <p className="text-status-warning font-semibold">
                                                                        المتبقي للتغطية:{' '}
                                                                        <span className="font-numeral tabular-nums" dir="ltr">
                                                                            {month.remaining}
                                                                        </span>
                                                                    </p>
                                                                    <Button
                                                                        type="button"
                                                                        size="sm"
                                                                        variant="outline"
                                                                        onClick={() =>
                                                                            openTopUpDialog(
                                                                                sp.orphan_name ?? '—',
                                                                                month,
                                                                            )
                                                                        }
                                                                    >
                                                                        <PlusCircle className="h-3.5 w-3.5" />
                                                                        تكميل الفرق
                                                                    </Button>
                                                                </div>
                                                            )}

                                                            {month.state === 'eligible' && (
                                                                <div className="flex items-center justify-between">
                                                                    <span>{month.age_bracket_name ?? '—'}</span>
                                                                    <span
                                                                        className="font-numeral font-bold text-foreground tabular-nums"
                                                                        dir="ltr"
                                                                    >
                                                                        {month.required_amount}
                                                                    </span>
                                                                </div>
                                                            )}

                                                            {month.state === 'unavailable' && (
                                                                <p className="text-xs text-muted-foreground">
                                                                    {month.resolution_error ?? 'غير متاح'}
                                                                </p>
                                                            )}
                                                        </div>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    )}
                                </Card>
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

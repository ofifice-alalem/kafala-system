import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { ArrowRight, CheckCircle2 } from 'lucide-react';
import {
    Alert,
    Button,
    Card,
    Checkbox,
    EmptyState,
    FormField,
    PageHeader,
    Select,
    StatusBadge,
    Textarea,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import type {
    AllocationSponsorOption,
    EligibleMonthsResponse,
    EligibleUncoveredMonth,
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
    const [eligibleBySponsorship, setEligibleBySponsorship] = useState<
        Record<number, EligibleMonthsResponse>
    >({});
    const [loadingIds, setLoadingIds] = useState<Record<number, boolean>>({});
    const [loadError, setLoadError] = useState<string | null>(null);
    const [selectedMap, setSelectedMap] = useState<Record<string, SelectedItemKey>>({});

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

    useEffect(() => {
        setSelectedMap({});
        setLoadError(null);
        setEligibleBySponsorship({});

        if (!currentSponsor || !canFetchEligibleMonths) {
            return;
        }

        let cancelled = false;

        const fetchAll = async () => {
            for (const sp of currentSponsor.active_sponsorships) {
                if (cancelled) return;
                setLoadingIds((prev) => ({ ...prev, [sp.id]: true }));
                try {
                    const response = await fetch(`/sponsorships/${sp.id}/eligible-months`, {
                        headers: { Accept: 'application/json' },
                    });
                    if (!response.ok) {
                        throw new Error('تعذّر تحميل الأشهر المؤهلة.');
                    }
                    const json = (await response.json()) as EligibleMonthsResponse;
                    if (!cancelled) {
                        setEligibleBySponsorship((prev) => ({ ...prev, [sp.id]: json }));
                    }
                } catch {
                    if (!cancelled) {
                        setLoadError('تعذّر تحميل بعض الأشهر المؤهلة لهذه الكفالة.');
                    }
                } finally {
                    if (!cancelled) {
                        setLoadingIds((prev) => ({ ...prev, [sp.id]: false }));
                    }
                }
            }
        };

        void fetchAll();

        return () => {
            cancelled = true;
        };
    }, [currentSponsor, canFetchEligibleMonths]);

    const toggleMonth = (
        sponsorshipId: number,
        orphanName: string,
        month: EligibleUncoveredMonth,
    ) => {
        if (month.resolution_error || !month.total_amount) {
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
                    total_amount: month.total_amount!,
                    orphan_name: orphanName,
                };
            }
            return next;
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
            onSuccess: () => router.visit('/allocations'),
        });
    };

    return (
        <AppShell title="إنشاء تخصيص جديد" activeNavId="allocations">
            <Head title="إنشاء تخصيص جديد" />
            <PageHeader
                title="إنشاء تخصيص جديد"
                subtitle="اختر الكفيل ثم حدد الأشهر المؤهلة غير المغطاة — يحتسب الخادم التسعيرة التاريخية تلقائياً"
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
                                            جارٍ تحميل الأشهر المؤهلة...
                                        </p>
                                    ) : !eligible || eligible.uncovered_months.length === 0 ? (
                                        <p className="text-sm text-muted-foreground">
                                            لا توجد أشهر غير مغطاة مؤهلة حالياً لهذه الكفالة.
                                        </p>
                                    ) : (
                                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                                            {eligible.uncovered_months.map((month) => {
                                                const key = `${sp.id}:${month.period}`;
                                                const checked = Boolean(selectedMap[key]);
                                                const disabled =
                                                    Boolean(month.resolution_error) ||
                                                    !month.total_amount;

                                                return (
                                                    <div
                                                        key={key}
                                                        className="rounded-[var(--radius-control)] border border-border p-3 space-y-2"
                                                    >
                                                        <div className="flex items-center justify-between gap-2">
                                                            <Checkbox
                                                                checked={checked}
                                                                disabled={disabled}
                                                                onChange={() =>
                                                                    toggleMonth(
                                                                        sp.id,
                                                                        sp.orphan_name ?? '—',
                                                                        month,
                                                                    )
                                                                }
                                                                label={month.period}
                                                            />
                                                            {month.is_retroactive && (
                                                                <StatusBadge
                                                                    tone="info"
                                                                    label="أثر رجعي"
                                                                />
                                                            )}
                                                        </div>
                                                        {month.resolution_error ? (
                                                            <p className="text-xs text-status-error">
                                                                {month.resolution_error}
                                                            </p>
                                                        ) : (
                                                            <div className="flex items-center justify-between text-xs text-muted-foreground">
                                                                <span>{month.age_bracket_name ?? '—'}</span>
                                                                <span
                                                                    className="font-numeral font-bold text-foreground tabular-nums"
                                                                    dir="ltr"
                                                                >
                                                                    {month.total_amount}
                                                                </span>
                                                            </div>
                                                        )}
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
        </AppShell>
    );
}

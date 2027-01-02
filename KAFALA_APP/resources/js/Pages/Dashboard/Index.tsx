import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Alert, Button, Card, PageHeader, StatCard } from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import { formatDecimal } from '@/lib/format';
import type { SharedPageProps } from '@/types';

interface DashboardSummary {
    period: {
        year: number;
        month: number;
    };
    treasury: {
        sponsor_unallocated: string;
        orphan_restricted: string;
        association_general: string;
        actual_cash_in: string;
        actual_cash_out: string;
        actual_cash_balance: string;
        unbalanced_transfers_count: number;
    };
    sponsor_accounts: {
        ledger_balance: string;
        pending_reserved: string;
        available_to_spend: string;
    };
    orphan_entitlements: {
        allocated_total: string;
        disbursed_total: string;
        restricted_balance: string;
        orphans_with_pending_balance_count: number;
    };
    operational: {
        sponsored_orphans_count: number;
        unsponsored_orphans_count: number;
        ended_sponsorship_orphans_count: number;
        uncovered_current_month_count: number;
        current_month_expenses: string;
    };
}

interface DashboardIndexProps {
    canViewSummary?: boolean;
    summary?: DashboardSummary | null;
}

export default function DashboardIndex({
    canViewSummary = false,
    summary = null,
}: DashboardIndexProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const permissions = auth.user?.permissions ?? [];
    const canViewReports = permissions.includes('*') || permissions.includes('reports.view');

    return (
        <AppShell title="لوحة التحكم" activeNavId="dashboard">
            <Head title="لوحة التحكم" />
            <div className="space-y-6">
                <PageHeader
                    title="لوحة التحكم"
                    subtitle={`مرحباً، ${auth.user?.name ?? ''}`}
                    breadcrumb="الرئيسية / لوحة التحكم"
                    action={
                        canViewReports ? (
                            <Link href="/reports/orphans">
                                <Button variant="secondary">
                                    مركز التقارير
                                    <ArrowLeft className="h-4 w-4 mr-1" />
                                </Button>
                            </Link>
                        ) : undefined
                    }
                />

                {!canViewSummary || !summary ? (
                    <Card className="theme-card p-6 space-y-2">
                        <p className="text-sm font-bold text-foreground">
                            الدور الحالي: {auth.user?.role?.name ?? '—'}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            يمكنك الوصول إلى الأقسام المصرح لك بها من القائمة الجانبية.
                        </p>
                    </Card>
                ) : (
                    <div className="space-y-6">
                        {summary.treasury.unbalanced_transfers_count > 0 && (
                            <Alert
                                variant="destructive"
                                title="تحذير: تحويل داخلي غير متوازن"
                            >
                                يوجد {summary.treasury.unbalanced_transfers_count} مجموعة تحويل داخلي غير متوازنة في الخزينة.
                            </Alert>
                        )}

                        <div className="space-y-3">
                            <h2 className="text-sm font-semibold text-muted-foreground">
                                الأرصدة والصناديق الثلاثة (النقد الفعلي: {formatDecimal(summary.treasury.actual_cash_balance)})
                            </h2>
                            <div className="grid gap-4 md:grid-cols-4">
                                <StatCard
                                    label="إجمالي النقد الفعلي بالخزينة"
                                    value={formatDecimal(summary.treasury.actual_cash_balance)}
                                />
                                <Link href="/reports/sponsor-accounts?has_balance=1" className="block">
                                    <StatCard
                                        label="رصيد الكفلاء غير المخصص"
                                        value={formatDecimal(summary.treasury.sponsor_unallocated)}
                                    />
                                </Link>
                                <Link href="/reports/orphans?has_restricted_balance=1" className="block">
                                    <StatCard
                                        label="رصيد الأيتام المقيّد"
                                        value={formatDecimal(summary.treasury.orphan_restricted)}
                                    />
                                </Link>
                                <Link href="/reports/expenses" className="block">
                                    <StatCard
                                        label="صندوق الجمعية العام"
                                        value={formatDecimal(summary.treasury.association_general)}
                                    />
                                </Link>
                            </div>
                        </div>

                        <div className="grid gap-4 md:grid-cols-2">
                            <Card className="theme-card p-5 space-y-3">
                                <div className="flex items-center justify-between">
                                    <h3 className="text-sm font-bold text-foreground">حسابات الكفلاء غير المخصصة</h3>
                                    {canViewReports && (
                                        <Link
                                            href="/reports/sponsor-accounts?has_balance=1"
                                            className="text-xs text-primary hover:underline"
                                        >
                                            عرض التفاصيل
                                        </Link>
                                    )}
                                </div>
                                <div className="grid grid-cols-3 gap-3 text-sm">
                                    <div>
                                        <div className="text-xs text-muted-foreground">الرصيد الدفتري</div>
                                        <div className="font-mono font-semibold mt-1">
                                            {formatDecimal(summary.sponsor_accounts.ledger_balance)}
                                        </div>
                                    </div>
                                    <div>
                                        <div className="text-xs text-muted-foreground">محجوز معلّق</div>
                                        <div className="font-mono font-semibold mt-1">
                                            {formatDecimal(summary.sponsor_accounts.pending_reserved)}
                                        </div>
                                    </div>
                                    <div>
                                        <div className="text-xs text-muted-foreground">المتاح للتخصيص</div>
                                        <div className="font-mono font-semibold mt-1">
                                            {formatDecimal(summary.sponsor_accounts.available_to_spend)}
                                        </div>
                                    </div>
                                </div>
                            </Card>

                            <Card className="theme-card p-5 space-y-3">
                                <div className="flex items-center justify-between">
                                    <h3 className="text-sm font-bold text-foreground">مستحقات الأيتام والصرف</h3>
                                    {canViewReports && (
                                        <Link
                                            href="/reports/orphans?has_restricted_balance=1"
                                            className="text-xs text-primary hover:underline"
                                        >
                                            أيتام لديهم رصيد ({summary.orphan_entitlements.orphans_with_pending_balance_count})
                                        </Link>
                                    )}
                                </div>
                                <div className="grid grid-cols-3 gap-3 text-sm">
                                    <div>
                                        <div className="text-xs text-muted-foreground">إجمالي المخصّص</div>
                                        <div className="font-mono font-semibold mt-1">
                                            {formatDecimal(summary.orphan_entitlements.allocated_total)}
                                        </div>
                                    </div>
                                    <div>
                                        <div className="text-xs text-muted-foreground">إجمالي المصروف</div>
                                        <div className="font-mono font-semibold mt-1">
                                            {formatDecimal(summary.orphan_entitlements.disbursed_total)}
                                        </div>
                                    </div>
                                    <div>
                                        <div className="text-xs text-muted-foreground">المتبقّي المقيّد</div>
                                        <div className="font-mono font-semibold mt-1">
                                            {formatDecimal(summary.orphan_entitlements.restricted_balance)}
                                        </div>
                                    </div>
                                </div>
                            </Card>
                        </div>

                        <div className="space-y-3">
                            <h2 className="text-sm font-semibold text-muted-foreground">
                                المؤشرات التشغيلية ({summary.period.year}-{String(summary.period.month).padStart(2, '0')})
                            </h2>
                            <div className="grid gap-4 md:grid-cols-4">
                                <Link href="/reports/orphans?sponsorship_status=sponsored" className="block">
                                    <StatCard
                                        label="أيتام مكفولون"
                                        value={String(summary.operational.sponsored_orphans_count)}
                                    />
                                </Link>
                                <Link href="/reports/orphans?sponsorship_status=unsponsored" className="block">
                                    <StatCard
                                        label="أيتام غير مكفولين"
                                        value={String(summary.operational.unsponsored_orphans_count)}
                                    />
                                </Link>
                                <Link
                                    href={`/reports/uncovered-months?year=${summary.period.year}&month=${summary.period.month}`}
                                    className="block"
                                >
                                    <StatCard
                                        label="كفالات غير مغطاة هذا الشهر (متابعة)"
                                        value={String(summary.operational.uncovered_current_month_count)}
                                    />
                                </Link>
                                <Link
                                    href={`/reports/expenses?year=${summary.period.year}&month=${summary.period.month}`}
                                    className="block"
                                >
                                    <StatCard
                                        label="مصروفات الجمعية هذا الشهر"
                                        value={formatDecimal(summary.operational.current_month_expenses)}
                                    />
                                </Link>
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </AppShell>
    );
}

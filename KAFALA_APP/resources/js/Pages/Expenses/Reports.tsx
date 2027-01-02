import { Head, router } from '@inertiajs/react';
import { Card, EmptyState, FormField, PageHeader, Select, StatCard } from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';

interface ReportRow {
    category_id: number;
    code: string;
    name: string;
    is_aggregate_salary: boolean;
    is_active: boolean;
    months: Record<number, string>;
    counts: Record<number, number>;
    annual_total: string;
    annual_count: number;
}

interface ReportsProps {
    year: number;
    availableYears: number[];
    rows: ReportRow[];
    monthlyTotals: Record<number, string>;
    grandTotal: string;
    grandCount: number;
}

const MONTH_NAMES = [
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

function formatAmount(value: string | undefined, dashOnZero = true): string {
    const raw = (value ?? '0').trim();
    const num = raw.includes('.') ? raw.replace(/\.?0+$/, '') : raw;
    if (num === '' || num === '0' || num === '-0') {
        return dashOnZero ? '--' : '0';
    }
    return num;
}

export default function ExpenseReportsPage({
    year,
    availableYears,
    rows,
    monthlyTotals,
    grandTotal,
    grandCount,
}: ReportsProps) {
    return (
        <AppShell title="تقارير المصروفات" activeNavId="expense-reports">
            <Head title="تقارير المصروفات" />
            <div className="space-y-6">
                <PageHeader
                    title="التقرير الشهري والسنوي للمصروفات"
                    subtitle="تجميع المصروفات الفعلية المعتمدة غير المعكوسة حسب البند والشهر المالي."
                    action={
                        <div className="w-40">
                            <FormField label="السنة">
                                <Select
                                    value={String(year)}
                                    onChange={(e) =>
                                        router.get('/association-expenses/reports', { year: e.target.value })
                                    }
                                    options={availableYears.map((y) => ({
                                        value: String(y),
                                        label: String(y),
                                    }))}
                                />
                            </FormField>
                        </div>
                    }
                />

                <div className="grid gap-4 md:grid-cols-2">
                    <StatCard label={`إجمالي مصروفات ${year}`} value={formatAmount(grandTotal, false)} />
                    <StatCard label="عدد السندات المعتمدة" value={String(grandCount)} />
                </div>

                <Card>
                    {rows.length === 0 ? (
                        <EmptyState
                            title="لا توجد بيانات لهذه السنة"
                            description="ستظهر الإجماليات هنا فور تسجيل مصروفات فعلية."
                        />
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm border-collapse">
                                <thead>
                                    <tr className="border-b border-border text-right">
                                        <th className="py-2 px-3 font-medium">البند</th>
                                        {MONTH_NAMES.map((name, idx) => (
                                            <th key={idx + 1} className="py-2 px-2 font-medium whitespace-nowrap">
                                                {name}
                                            </th>
                                        ))}
                                        <th className="py-2 px-3 font-semibold whitespace-nowrap">الإجمالي السنوي</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((row) => (
                                        <tr key={row.category_id} className="border-b border-border/60">
                                            <td className="py-2 px-3 font-medium whitespace-nowrap">
                                                {row.name}
                                                {!row.is_active && (
                                                    <span className="text-xs text-muted-foreground mr-1">(معطّل)</span>
                                                )}
                                            </td>
                                            {Array.from({ length: 12 }, (_, i) => i + 1).map((m) => (
                                                <td key={m} className="py-2 px-2 font-mono text-xs whitespace-nowrap">
                                                    {formatAmount(row.months[m])}
                                                </td>
                                            ))}
                                            <td className="py-2 px-3 font-mono font-semibold whitespace-nowrap">
                                                {formatAmount(row.annual_total)}
                                                {row.annual_count > 0 && (
                                                    <span className="text-xs text-muted-foreground mr-1">
                                                        ({row.annual_count})
                                                    </span>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                                <tfoot>
                                    <tr className="border-t-2 border-border font-semibold">
                                        <td className="py-2 px-3">إجمالي الشهر</td>
                                        {Array.from({ length: 12 }, (_, i) => i + 1).map((m) => (
                                            <td key={m} className="py-2 px-2 font-mono text-xs whitespace-nowrap">
                                                {formatAmount(monthlyTotals[m])}
                                            </td>
                                        ))}
                                        <td className="py-2 px-3 font-mono whitespace-nowrap">{formatAmount(grandTotal)}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    )}
                </Card>
            </div>
        </AppShell>
    );
}

import { useEffect, useState, type FormEvent } from 'react';
import { Head, router } from '@inertiajs/react';
import { FileSpreadsheet, FileText } from 'lucide-react';
import {
    Button,
    Card,
    DataTable,
    EmptyState,
    FormField,
    Input,
    PageHeader,
    Pagination,
    Select,
    StatCard,
    StatusBadge,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import { formatDecimal } from '@/lib/format';
import type { PaginatedData } from '@/types/collections';

type ReportKey =
    | 'orphans'
    | 'sponsors'
    | 'sponsor-accounts'
    | 'allocations'
    | 'deposits'
    | 'uncovered-months'
    | 'expenses'
    | 'in-kind';

interface ReportsIndexProps {
    reportKey: ReportKey;
    allowedKeys: ReportKey[];
    rows: PaginatedData<Record<string, any>>;
    summary: Record<string, string | number>;
    filters: Record<string, string | number | boolean | undefined>;
    canExport: boolean;
}

const REPORT_LABELS: Record<ReportKey, string> = {
    orphans: 'الأيتام',
    sponsors: 'الكفلاء',
    'sponsor-accounts': 'حسابات الكفلاء',
    allocations: 'التخصيصات',
    deposits: 'الإيداعات',
    'uncovered-months': 'الأشهر غير المغطاة',
    expenses: 'مصروفات الجمعية',
    'in-kind': 'المساعدات العينية',
};

const SUMMARY_LABELS: Record<string, { label: string; decimal?: boolean }> = {
    total_count: { label: 'عدد السجلات' },
    total_restricted: { label: 'إجمالي الرصيد المقيّد', decimal: true },
    total_active_sponsorships: { label: 'إجمالي الكفالات النشطة' },
    total_ledger: { label: 'إجمالي الرصيد الدفتري', decimal: true },
    total_pending: { label: 'إجمالي المحجوز المعلّق', decimal: true },
    total_available: { label: 'إجمالي المتاح للتخصيص', decimal: true },
    active_total: { label: 'الإجمالي الفعّال (المرحَّل)', decimal: true },
    active_orphan_share: { label: 'حصة الأيتام الفعّالة', decimal: true },
    active_association_share: { label: 'حصة الجمعية الفعّالة', decimal: true },
    total_amount: { label: 'إجمالي المصروفات', decimal: true },
    total_quantity: { label: 'إجمالي الكميات', decimal: true },
    target_year: { label: 'السنة المستهدفة' },
    target_month: { label: 'الشهر المستهدف' },
};

function buildColumns(reportKey: ReportKey): Column<Record<string, any>>[] {
    switch (reportKey) {
        case 'orphans':
            return [
                { key: 'code', header: 'الرمز', render: (r) => <span className="font-mono text-xs">{r.orphan_code}</span> },
                { key: 'name', header: 'اسم اليتيم', render: (r) => <span className="font-medium">{r.full_name}</span> },
                { key: 'family', header: 'الأسرة', render: (r) => r.family_name },
                {
                    key: 'sponsorship',
                    header: 'الكفالة',
                    render: (r) => {
                        const map: Record<string, { tone: 'active' | 'warning' | 'error'; label: string }> = {
                            sponsored: { tone: 'active', label: 'مكفول' },
                            unsponsored: { tone: 'warning', label: 'غير مكفول' },
                            ended: { tone: 'error', label: 'منتهية' },
                        };
                        const meta = map[r.sponsorship_status] ?? { tone: 'warning' as const, label: r.sponsorship_status };
                        return <StatusBadge tone={meta.tone} label={meta.label} />;
                    },
                },
                { key: 'allocated', header: 'المخصّص', render: (r) => <span className="font-mono">{formatDecimal(r.allocated_total)}</span> },
                { key: 'disbursed', header: 'المصروف', render: (r) => <span className="font-mono">{formatDecimal(r.disbursed_total)}</span> },
                { key: 'restricted', header: 'الرصيد المقيّد', render: (r) => <span className="font-mono font-semibold">{formatDecimal(r.restricted_balance)}</span> },
            ];
        case 'sponsors':
            return [
                { key: 'code', header: 'الرمز', render: (r) => <span className="font-mono text-xs">{r.sponsor_code}</span> },
                { key: 'name', header: 'اسم الكافل', render: (r) => <span className="font-medium">{r.full_name}</span> },
                { key: 'phone', header: 'الهاتف', render: (r) => r.phone || '—' },
                { key: 'active_sp', header: 'الكفالات النشطة', render: (r) => <span className="font-mono">{r.active_sponsorships_count}</span> },
                {
                    key: 'status',
                    header: 'الحالة',
                    render: (r) => (
                        <StatusBadge
                            tone={r.status === 'active' ? 'active' : 'error'}
                            label={r.status === 'active' ? 'نشط' : 'غير نشط'}
                        />
                    ),
                },
            ];
        case 'sponsor-accounts':
            return [
                { key: 'code', header: 'الرمز', render: (r) => <span className="font-mono text-xs">{r.sponsor_code}</span> },
                { key: 'name', header: 'اسم الكافل', render: (r) => <span className="font-medium">{r.full_name}</span> },
                { key: 'ledger', header: 'الرصيد الدفتري', render: (r) => <span className="font-mono">{formatDecimal(r.ledger_balance)}</span> },
                { key: 'pending', header: 'محجوز معلّق', render: (r) => <span className="font-mono">{formatDecimal(r.pending_reserved)}</span> },
                { key: 'available', header: 'المتاح للتخصيص', render: (r) => <span className="font-mono font-semibold">{formatDecimal(r.available_to_spend)}</span> },
            ];
        case 'allocations':
            return [
                { key: 'num', header: 'رقم التخصيص', render: (r) => <span className="font-mono text-xs">{r.allocation_number}</span> },
                { key: 'sponsor', header: 'الكافل', render: (r) => r.sponsor_name },
                { key: 'date', header: 'التاريخ', render: (r) => <span className="font-mono text-xs">{String(r.posted_at ?? '').slice(0, 10)}</span> },
                { key: 'total', header: 'الإجمالي', render: (r) => <span className="font-mono font-semibold">{formatDecimal(r.total_amount)}</span> },
                { key: 'orphan', header: 'حصة الأيتام', render: (r) => <span className="font-mono">{formatDecimal(r.orphan_share_total)}</span> },
                { key: 'assoc', header: 'حصة الجمعية', render: (r) => <span className="font-mono">{formatDecimal(r.association_share_total)}</span> },
                {
                    key: 'status',
                    header: 'الحالة',
                    render: (r) => (
                        <StatusBadge
                            tone={r.status === 'posted' ? 'active' : 'error'}
                            label={r.status === 'posted' ? 'مرحَّل' : 'معكوس'}
                        />
                    ),
                },
            ];
        case 'deposits':
            return [
                { key: 'num', header: 'رقم الإيصال', render: (r) => <span className="font-mono text-xs">{r.receipt_number}</span> },
                { key: 'sponsor', header: 'الكافل', render: (r) => r.sponsor_name },
                { key: 'date', header: 'تاريخ الإيداع', render: (r) => <span className="font-mono text-xs">{String(r.payment_date ?? '').slice(0, 10)}</span> },
                { key: 'method', header: 'الطريقة', render: (r) => r.payment_method_name },
                { key: 'amount', header: 'المبلغ', render: (r) => <span className="font-mono font-semibold">{formatDecimal(r.total_amount)}</span> },
                {
                    key: 'status',
                    header: 'الحالة',
                    render: (r) => (
                        <StatusBadge
                            tone={r.status === 'posted' ? 'active' : 'error'}
                            label={r.status === 'posted' ? 'مرحَّل' : 'معكوس'}
                        />
                    ),
                },
            ];
        case 'uncovered-months':
            return [
                { key: 'orphan', header: 'اليتيم', render: (r) => `${r.orphan_name} (${r.orphan_code})` },
                { key: 'sponsor', header: 'الكافل', render: (r) => `${r.sponsor_name} (${r.sponsor_code})` },
                { key: 'phone', header: 'هاتف الكافل', render: (r) => r.sponsor_phone || '—' },
                { key: 'period', header: 'الشهر', render: (r) => <span className="font-mono text-xs">{r.target_year}-{String(r.target_month).padStart(2, '0')}</span> },
                { key: 'paid', header: 'المدفوع', render: (r) => <span className="font-mono">{formatDecimal(r.paid_amount)}</span> },
                { key: 'required', header: 'التسعيرة السارية', render: (r) => <span className="font-mono font-semibold">{formatDecimal(r.required_amount)}</span> },
            ];
        case 'expenses':
            return [
                { key: 'voucher', header: 'رقم السند', render: (r) => <span className="font-mono text-xs">{r.voucher_number}</span> },
                { key: 'category', header: 'البند', render: (r) => r.category_name },
                { key: 'period', header: 'الفترة المالية', render: (r) => <span className="font-mono text-xs">{r.billing_year}-{String(r.billing_month).padStart(2, '0')}</span> },
                { key: 'payment_date', header: 'تاريخ الدفع', render: (r) => <span className="font-mono text-xs">{String(r.payment_date ?? '').slice(0, 10)}</span> },
                { key: 'method', header: 'طريقة الدفع', render: (r) => r.payment_method_name },
                { key: 'amount', header: 'المبلغ', render: (r) => <span className="font-mono font-semibold">{formatDecimal(r.amount)}</span> },
            ];
        case 'in-kind':
            return [
                { key: 'date', header: 'تاريخ التسليم', render: (r) => <span className="font-mono text-xs">{String(r.disbursement_date ?? '').slice(0, 10)}</span> },
                { key: 'family', header: 'الأسرة', render: (r) => r.family_name },
                { key: 'orphan', header: 'اليتيم', render: (r) => r.orphan_name || 'للأسرة كاملة' },
                { key: 'type', header: 'الصنف', render: (r) => r.aid_type_name },
                { key: 'qty', header: 'الكمية', render: (r) => <span className="font-mono font-semibold">{formatDecimal(r.quantity)} {r.aid_type_unit}</span> },
                { key: 'notes', header: 'ملاحظات', render: (r) => r.notes || '—' },
            ];
    }
}

export default function ReportsIndexPage({
    reportKey,
    allowedKeys,
    rows,
    summary,
    filters,
    canExport,
}: ReportsIndexProps) {
    const [year, setYear] = useState(filters.year ? String(filters.year) : '');
    const [month, setMonth] = useState(filters.month ? String(filters.month) : '');
    const [status, setStatus] = useState(filters.status ? String(filters.status) : '');
    const [dateFrom, setDateFrom] = useState(filters.date_from ? String(filters.date_from) : '');
    const [dateTo, setDateTo] = useState(filters.date_to ? String(filters.date_to) : '');

    useEffect(() => {
        setYear(filters.year ? String(filters.year) : '');
        setMonth(filters.month ? String(filters.month) : '');
        setStatus(filters.status ? String(filters.status) : '');
        setDateFrom(filters.date_from ? String(filters.date_from) : '');
        setDateTo(filters.date_to ? String(filters.date_to) : '');
    }, [reportKey, filters]);

    const buildQuery = () => ({
        ...(year ? { year } : {}),
        ...(month ? { month } : {}),
        ...(status ? { status } : {}),
        ...(dateFrom ? { date_from: dateFrom } : {}),
        ...(dateTo ? { date_to: dateTo } : {}),
        ...(filters.sponsorship_status ? { sponsorship_status: filters.sponsorship_status } : {}),
        ...(filters.has_restricted_balance ? { has_restricted_balance: 1 } : {}),
        ...(filters.has_balance ? { has_balance: 1 } : {}),
    });

    const applyFilters = (e: FormEvent) => {
        e.preventDefault();
        router.get(`/reports/${reportKey}`, buildQuery(), { preserveState: true, replace: true });
    };

    const exportHref = (format: 'xlsx' | 'pdf') => {
        const params = new URLSearchParams({
            format,
            ...Object.fromEntries(Object.entries(buildQuery()).map(([k, v]) => [k, String(v)])),
        });
        return `/reports/${reportKey}/export?${params.toString()}`;
    };

    const columns = buildColumns(reportKey);
    const needsYearMonth = ['uncovered-months', 'expenses'].includes(reportKey);
    const needsYearOnly = reportKey === 'in-kind';
    const needsDateRange = ['allocations', 'deposits'].includes(reportKey);
    const needsStatus = ['sponsors', 'allocations', 'deposits'].includes(reportKey);

    return (
        <AppShell title="التقارير" activeNavId="reports">
            <Head title={`تقرير ${REPORT_LABELS[reportKey]}`} />
            <div className="space-y-6">
                <PageHeader
                    title={`مركز التقارير — ${REPORT_LABELS[reportKey]}`}
                    subtitle="تقارير تشغيلية ومالية مقروءة فقط قابلة للتصدير بصيغتي Excel وPDF."
                    action={
                        canExport ? (
                            <div className="flex items-center gap-2">
                                <a href={exportHref('xlsx')}>
                                    <Button variant="secondary" size="sm">
                                        <FileSpreadsheet className="h-4 w-4 ml-1" />
                                        Excel
                                    </Button>
                                </a>
                                <a href={exportHref('pdf')} target="_blank" rel="noreferrer">
                                    <Button variant="outline" size="sm">
                                        <FileText className="h-4 w-4 ml-1" />
                                        PDF / طباعة
                                    </Button>
                                </a>
                            </div>
                        ) : undefined
                    }
                />

                <div className="flex flex-wrap gap-2">
                    {allowedKeys.map((key) => (
                        <Button
                            key={key}
                            type="button"
                            size="sm"
                            variant={key === reportKey ? 'primary' : 'outline'}
                            onClick={() => router.visit(`/reports/${key}`)}
                        >
                            {REPORT_LABELS[key]}
                        </Button>
                    ))}
                </div>

                <div className="grid gap-4 md:grid-cols-4">
                    {Object.entries(summary).map(([key, val]) => {
                        const meta = SUMMARY_LABELS[key] ?? { label: key };
                        return (
                            <StatCard
                                key={key}
                                label={meta.label}
                                value={meta.decimal ? formatDecimal(val) : String(val)}
                            />
                        );
                    })}
                </div>

                <Card className="theme-card p-4 space-y-4">
                    {(needsYearMonth || needsYearOnly || needsDateRange || needsStatus) && (
                        <form onSubmit={applyFilters} className="grid gap-3 md:grid-cols-5 items-end">
                            {(needsYearMonth || needsYearOnly) && (
                                <FormField label="السنة">
                                    <Input
                                        type="number"
                                        value={year}
                                        onChange={(e) => setYear(e.target.value)}
                                        placeholder="2027"
                                    />
                                </FormField>
                            )}
                            {needsYearMonth && (
                                <FormField label="الشهر">
                                    <Select
                                        value={month}
                                        onChange={(e) => setMonth(e.target.value)}
                                        options={[
                                            { value: '', label: 'الكل' },
                                            ...Array.from({ length: 12 }, (_, i) => ({
                                                value: String(i + 1),
                                                label: String(i + 1),
                                            })),
                                        ]}
                                    />
                                </FormField>
                            )}
                            {needsDateRange && (
                                <>
                                    <FormField label="من تاريخ">
                                        <Input
                                            type="date"
                                            value={dateFrom}
                                            onChange={(e) => setDateFrom(e.target.value)}
                                        />
                                    </FormField>
                                    <FormField label="إلى تاريخ">
                                        <Input
                                            type="date"
                                            value={dateTo}
                                            onChange={(e) => setDateTo(e.target.value)}
                                        />
                                    </FormField>
                                </>
                            )}
                            {needsStatus && (
                                <FormField label="الحالة">
                                    <Select
                                        value={status}
                                        onChange={(e) => setStatus(e.target.value)}
                                        options={
                                            reportKey === 'sponsors'
                                                ? [
                                                      { value: '', label: 'الكل' },
                                                      { value: 'active', label: 'نشط' },
                                                      { value: 'inactive', label: 'غير نشط' },
                                                  ]
                                                : [
                                                      { value: '', label: 'الكل' },
                                                      { value: 'posted', label: 'مرحَّل' },
                                                      { value: 'reversed', label: 'معكوس' },
                                                  ]
                                        }
                                    />
                                </FormField>
                            )}
                            <Button type="submit" variant="secondary">
                                تصفية
                            </Button>
                        </form>
                    )}

                    {rows.data.length === 0 ? (
                        <EmptyState
                            title="لا توجد بيانات مطابقة"
                            description="جرّب تغيير معايير التصفية أو اختر تقريراً آخر."
                        />
                    ) : (
                        <>
                            <DataTable
                                columns={columns}
                                data={rows.data}
                                rowKey={(row) => String(row.id)}
                            />
                            {rows.last_page > 1 && (
                                <Pagination
                                    page={rows.current_page}
                                    totalPages={rows.last_page}
                                    totalItems={rows.total}
                                    onPageChange={(page) =>
                                        router.get(
                                            `/reports/${reportKey}`,
                                            { ...buildQuery(), page },
                                            { preserveState: true },
                                        )
                                    }
                                />
                            )}
                        </>
                    )}
                </Card>
            </div>
        </AppShell>
    );
}

import { Head, router } from '@inertiajs/react';
import { ArrowRight, Printer } from 'lucide-react';
import { Button, StatusBadge } from '@/Components/Mirage';

interface PrintDisbursementItem {
    id: number;
    billing_year: number;
    billing_month: number;
    amount: string;
    is_active: boolean;
}

interface PrintDisbursementPayload {
    id: number;
    disbursement_number: string;
    orphan_id: number;
    orphan: {
        id: number;
        orphan_code: string;
        full_name: string;
    } | null;
    guardian: {
        full_name: string;
        relationship: string;
        phone: string | null;
        is_current: boolean;
    } | null;
    payment_method_name: string | null;
    disbursement_date: string | null;
    total_amount: string;
    status: 'posted' | 'reversed';
    reversed_disbursement_id: number | null;
    reversed_disbursement_number: string | null;
    reversal_disbursement_id: number | null;
    reversal_disbursement_number: string | null;
    reversal_reason: string | null;
    exception_note: string | null;
    created_by_name: string | null;
    notes: string | null;
    created_at: string | null;
    items: PrintDisbursementItem[];
}

interface DisbursementsPrintProps {
    disbursement: PrintDisbursementPayload;
}

function getReceiptMeta(disbursement: PrintDisbursementPayload): {
    title: string;
    badgeTone: 'active' | 'warning' | 'error';
    badgeLabel: string;
} {
    if (disbursement.reversed_disbursement_id !== null) {
        return {
            title: 'إيصال عكس صرف مستحقات يتيم',
            badgeTone: 'warning',
            badgeLabel: 'قيد عكس مرحَّل',
        };
    }

    if (disbursement.status === 'reversed') {
        return {
            title: 'إيصال صرف مستحقات يتيم (معكوس)',
            badgeTone: 'error',
            badgeLabel: 'معكوس',
        };
    }

    return {
        title: 'إيصال صرف مستحقات يتيم',
        badgeTone: 'active',
        badgeLabel: 'مرحَّل',
    };
}

function formatBillingPeriod(year: number, month: number): string {
    return `${year}-${String(month).padStart(2, '0')}`;
}

export default function DisbursementsPrint({ disbursement }: DisbursementsPrintProps) {
    const meta = getReceiptMeta(disbursement);
    const isReversalRecord = disbursement.reversed_disbursement_id !== null;
    const isReversedOriginal = !isReversalRecord && disbursement.status === 'reversed';

    return (
        <div className="min-h-screen bg-background text-foreground p-6 print:p-0" dir="rtl">
            <Head title={`طباعة إيصال صرف ${disbursement.disbursement_number}`} />

            <div className="max-w-2xl mx-auto space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2 print:hidden">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => router.visit(`/orphans/${disbursement.orphan_id}`)}
                    >
                        <ArrowRight className="h-4 w-4" />
                        العودة إلى ملف اليتيم
                    </Button>
                    <Button type="button" variant="primary" onClick={() => window.print()}>
                        <Printer className="h-4 w-4" />
                        طباعة
                    </Button>
                </div>

                <div className="theme-card border border-border rounded-[var(--radius-card)] p-8 space-y-6 bg-card text-card-foreground print:shadow-none print:border-border">
                    <header className="flex items-start justify-between gap-4 border-b border-border pb-4">
                        <div>
                            <h1 className="text-xl font-bold">منظومة كفالة الأيتام</h1>
                            <p className="text-sm text-muted-foreground mt-1">{meta.title}</p>
                        </div>
                        <div className="text-end space-y-1">
                            <p className="text-xs text-muted-foreground">رقم الصرف</p>
                            <p className="font-numeral text-lg font-bold tabular-nums" dir="ltr">
                                {disbursement.disbursement_number}
                            </p>
                            <StatusBadge tone={meta.badgeTone} label={meta.badgeLabel} />
                        </div>
                    </header>

                    <section className="grid grid-cols-1 sm:grid-cols-2 gap-5 text-sm">
                        <div>
                            <p className="text-xs text-muted-foreground">اسم اليتيم</p>
                            <p className="font-bold mt-1">{disbursement.orphan?.full_name ?? '—'}</p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">رمز اليتيم</p>
                            <p className="font-numeral mt-1" dir="ltr">
                                {disbursement.orphan?.orphan_code ?? '—'}
                            </p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">المستلم (المسؤول)</p>
                            <p className="font-bold mt-1">{disbursement.guardian?.full_name ?? '—'}</p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">صلة القرابة</p>
                            <p className="mt-1">
                                {disbursement.guardian?.relationship ?? '—'}
                                {disbursement.guardian && !disbursement.guardian.is_current
                                    ? ' (مسؤول غير حالي — استثناء)'
                                    : ''}
                            </p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">تاريخ الصرف</p>
                            <p className="font-numeral tabular-nums mt-1" dir="ltr">
                                {disbursement.disbursement_date ?? '—'}
                            </p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">وسيلة الدفع</p>
                            <p className="mt-1">{disbursement.payment_method_name ?? '—'}</p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">الموظف المسجِّل</p>
                            <p className="mt-1">{disbursement.created_by_name ?? '—'}</p>
                        </div>
                        {disbursement.guardian?.phone && (
                            <div>
                                <p className="text-xs text-muted-foreground">هاتف المستلم</p>
                                <p className="font-numeral mt-1" dir="ltr">
                                    {disbursement.guardian.phone}
                                </p>
                            </div>
                        )}
                    </section>

                    {disbursement.items.length > 0 && (
                        <section className="space-y-2 border-t border-border pt-4 text-sm">
                            <p className="text-xs text-muted-foreground">الفترات المغطاة</p>
                            <div className="divide-y divide-border border border-border rounded-[var(--radius-card)]">
                                {disbursement.items.map((item) => (
                                    <div
                                        key={item.id}
                                        className="flex items-center justify-between px-4 py-2"
                                    >
                                        <span className="font-numeral tabular-nums" dir="ltr">
                                            {formatBillingPeriod(item.billing_year, item.billing_month)}
                                        </span>
                                        <span className="font-numeral font-semibold tabular-nums" dir="ltr">
                                            {item.amount}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </section>
                    )}

                    <section className="border-y border-border py-5 flex items-center justify-between">
                        <span className="text-sm font-semibold">المبلغ الإجمالي</span>
                        <span className="font-numeral text-2xl font-bold tabular-nums" dir="ltr">
                            {disbursement.total_amount}
                        </span>
                    </section>

                    {isReversalRecord && disbursement.reversed_disbursement_number && (
                        <p className="text-xs text-muted-foreground">
                            مرجع إيصال الصرف الأصلي:{' '}
                            <span className="font-numeral font-semibold" dir="ltr">
                                {disbursement.reversed_disbursement_number}
                            </span>
                        </p>
                    )}

                    {isReversedOriginal && disbursement.reversal_disbursement_number && (
                        <p className="text-xs text-muted-foreground">
                            تم عكسه بقيد العكس رقم:{' '}
                            <span className="font-numeral font-semibold" dir="ltr">
                                {disbursement.reversal_disbursement_number}
                            </span>
                        </p>
                    )}

                    {disbursement.reversal_reason && (
                        <div className="text-sm">
                            <p className="text-xs text-muted-foreground">سبب العكس</p>
                            <p className="mt-1">{disbursement.reversal_reason}</p>
                        </div>
                    )}

                    {disbursement.exception_note && (
                        <div className="text-sm">
                            <p className="text-xs text-muted-foreground">ملاحظة الاستثناء</p>
                            <p className="mt-1">{disbursement.exception_note}</p>
                        </div>
                    )}

                    {disbursement.notes && (
                        <div className="text-sm">
                            <p className="text-xs text-muted-foreground">ملاحظات</p>
                            <p className="mt-1">{disbursement.notes}</p>
                        </div>
                    )}

                    <footer className="pt-8 grid grid-cols-2 gap-8 text-xs text-muted-foreground">
                        <div className="border-t border-border pt-2">توقيع / بصمة المستلم</div>
                        <div className="border-t border-border pt-2">توقيع الموظف</div>
                    </footer>
                </div>
            </div>
        </div>
    );
}

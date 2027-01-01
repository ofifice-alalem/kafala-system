import { useState, type FormEvent } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { ArrowRight, Printer, RotateCcw } from 'lucide-react';
import {
    Alert,
    Button,
    Card,
    DataTable,
    Dialog,
    EmptyState,
    FormField,
    PageHeader,
    StatusBadge,
    Textarea,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';

interface DisbursementItemRow {
    id: number;
    receipt_item_id: number;
    billing_year: number;
    billing_month: number;
    amount: string;
    is_active: boolean;
}

interface DisbursementDetail {
    id: number;
    disbursement_number: string;
    orphan_id: number;
    orphan: {
        id: number;
        orphan_code: string;
        full_name: string;
    } | null;
    guardian: {
        id: number;
        full_name: string;
        relationship: string;
        is_current: boolean;
    } | null;
    payment_method_name: string | null;
    disbursement_date: string | null;
    total_amount: string;
    status: 'posted' | 'reversed';
    reversed_disbursement_id: number | null;
    reversed_disbursement_number: string | null;
    reversal_reason: string | null;
    exception_note: string | null;
    created_by_name: string | null;
    notes: string | null;
    items: DisbursementItemRow[];
}

interface ReversalSummary {
    id: number;
    disbursement_number: string;
    disbursement_date: string | null;
    total_amount: string;
    reversal_reason: string | null;
}

interface DisbursementsShowProps {
    disbursement: DisbursementDetail;
    reversalDisbursement: ReversalSummary | null;
    canPrint: boolean;
    canReverse: boolean;
}

function formatBillingPeriod(year: number, month: number): string {
    return `${year}-${String(month).padStart(2, '0')}`;
}

export default function DisbursementsShow({
    disbursement,
    reversalDisbursement,
    canPrint,
    canReverse,
}: DisbursementsShowProps) {
    const [reverseOpen, setReverseOpen] = useState(false);

    const reverseForm = useForm({
        reversal_reason: '',
    });

    const isReversalRecord = disbursement.reversed_disbursement_id !== null;
    const isReversedOriginal = !isReversalRecord && disbursement.status === 'reversed';
    const canShowReverseAction = canReverse && disbursement.status === 'posted' && !isReversalRecord;

    const badge = isReversalRecord
        ? { tone: 'warning' as const, label: 'قيد عكس مرحَّل' }
        : isReversedOriginal
          ? { tone: 'error' as const, label: 'معكوس' }
          : { tone: 'active' as const, label: 'مرحَّل' };

    const handleReverseSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        reverseForm.post(`/disbursements/${disbursement.id}/reverse`, {
            preserveScroll: true,
            onSuccess: () => {
                setReverseOpen(false);
                reverseForm.reset();
            },
        });
    };

    const itemColumns: Column<DisbursementItemRow>[] = [
        {
            key: 'period',
            header: 'الشهر المغطى',
            render: (row) => (
                <span className="font-numeral font-semibold tabular-nums" dir="ltr">
                    {formatBillingPeriod(row.billing_year, row.billing_month)}
                </span>
            ),
        },
        {
            key: 'amount',
            header: 'المبلغ المصروف',
            render: (row) => (
                <span className="font-numeral font-bold tabular-nums" dir="ltr">
                    {row.amount}
                </span>
            ),
        },
        {
            key: 'status',
            header: 'الحالة',
            render: (row) => (
                <StatusBadge
                    tone={row.is_active ? 'active' : 'error'}
                    label={row.is_active ? 'نشط' : 'ملغى بالعكس'}
                />
            ),
        },
    ];

    return (
        <AppShell title={`صرف ${disbursement.disbursement_number}`} activeNavId="disbursements">
            <Head title={`صرف ${disbursement.disbursement_number}`} />
            <PageHeader
                title={`إيصال صرف ${disbursement.disbursement_number}`}
                subtitle={disbursement.orphan?.full_name ?? '—'}
                breadcrumb="الرئيسية / الصرف / التفاصيل"
                action={
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => router.visit('/disbursements')}
                        >
                            <ArrowRight className="h-4 w-4" />
                            العودة
                        </Button>
                        {canPrint && (
                            <Button
                                type="button"
                                variant="secondary"
                                onClick={() => router.visit(`/disbursements/${disbursement.id}/print`)}
                            >
                                <Printer className="h-4 w-4" />
                                طباعة الإيصال
                            </Button>
                        )}
                        {canShowReverseAction && (
                            <Button
                                type="button"
                                variant="destructive"
                                onClick={() => setReverseOpen(true)}
                            >
                                <RotateCcw className="h-4 w-4" />
                                عكس الصرف
                            </Button>
                        )}
                    </div>
                }
            />

            <div className="space-y-4">
                {isReversalRecord && (
                    <Alert variant="warning" title="قيد عكس صرف">
                        هذا القيد يعكس الصرف الأصلي رقم{' '}
                        <button
                            type="button"
                            onClick={() =>
                                router.visit(`/disbursements/${disbursement.reversed_disbursement_id}`)
                            }
                            className="font-numeral font-bold underline cursor-pointer"
                            dir="ltr"
                        >
                            {disbursement.reversed_disbursement_number ?? disbursement.reversed_disbursement_id}
                        </button>
                        .
                    </Alert>
                )}

                {reversalDisbursement && (
                    <Alert variant="warning" title="تم عكس هذا الصرف">
                        تم تسجيل قيد عكس برقم{' '}
                        <button
                            type="button"
                            onClick={() => router.visit(`/disbursements/${reversalDisbursement.id}`)}
                            className="font-numeral font-bold underline cursor-pointer"
                            dir="ltr"
                        >
                            {reversalDisbursement.disbursement_number}
                        </button>{' '}
                        للسبب: {reversalDisbursement.reversal_reason ?? '—'}
                    </Alert>
                )}

                <Card className="theme-card p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5 text-sm">
                    <div>
                        <p className="text-xs text-muted-foreground">رقم الصرف</p>
                        <p className="font-numeral font-bold mt-1" dir="ltr">
                            {disbursement.disbursement_number}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">اليتيم</p>
                        <button
                            type="button"
                            onClick={() => router.visit(`/orphans/${disbursement.orphan_id}`)}
                            className="font-bold text-primary hover:underline cursor-pointer mt-1 block"
                        >
                            {disbursement.orphan?.full_name ?? '—'}
                        </button>
                        <p className="text-[11px] text-muted-foreground font-numeral" dir="ltr">
                            {disbursement.orphan?.orphan_code ?? '—'}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">الحالة</p>
                        <div className="mt-1">
                            <StatusBadge tone={badge.tone} label={badge.label} />
                        </div>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">المبلغ الإجمالي</p>
                        <p className="font-numeral text-lg font-bold tabular-nums mt-1" dir="ltr">
                            {disbursement.total_amount}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">المستلم (المسؤول)</p>
                        <p className="font-semibold mt-1">{disbursement.guardian?.full_name ?? '—'}</p>
                        <p className="text-xs text-muted-foreground">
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
                        <p className="text-xs text-muted-foreground">سُجِّل بواسطة</p>
                        <p className="mt-1">{disbursement.created_by_name ?? '—'}</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">ملاحظات</p>
                        <p className="mt-1">{disbursement.notes ?? 'لا توجد ملاحظات'}</p>
                    </div>
                    {disbursement.exception_note && (
                        <div className="sm:col-span-3 pt-4 border-t border-border">
                            <p className="text-xs text-muted-foreground">ملاحظة الاستثناء</p>
                            <p className="mt-1 text-foreground">{disbursement.exception_note}</p>
                        </div>
                    )}
                    {disbursement.reversal_reason && (
                        <div className="sm:col-span-3 pt-4 border-t border-border">
                            <p className="text-xs text-muted-foreground">سبب العكس</p>
                            <p className="mt-1 text-foreground">{disbursement.reversal_reason}</p>
                        </div>
                    )}
                </Card>

                <Card className="theme-card p-5 space-y-3">
                    <h2 className="text-base font-bold text-foreground">
                        تفاصيل توزيع الصرف (FIFO)
                    </h2>
                    {disbursement.items.length === 0 ? (
                        <EmptyState title="لا توجد سطور توزيع مرتبطة" />
                    ) : (
                        <DataTable
                            columns={itemColumns}
                            data={disbursement.items}
                            rowKey={(row) => String(row.id)}
                        />
                    )}
                </Card>
            </div>

            <Dialog
                open={reverseOpen}
                onClose={() => setReverseOpen(false)}
                title="تأكيد عكس الصرف"
                description="يعيد العكس كامل مبلغ الصرف إلى الرصيد المقيّد المتاح لليتيم بقيد تعويضي دون حذف السجل الأصلي."
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setReverseOpen(false)}>
                            إلغاء
                        </Button>
                        <Button
                            type="submit"
                            form="reverse-disbursement-form"
                            variant="destructive"
                            disabled={reverseForm.processing}
                        >
                            تأكيد العكس
                        </Button>
                    </div>
                }
            >
                <form id="reverse-disbursement-form" onSubmit={handleReverseSubmit} className="space-y-4">
                    <FormField
                        label="سبب العكس"
                        required
                        error={reverseForm.errors.reversal_reason}
                    >
                        <Textarea
                            value={reverseForm.data.reversal_reason}
                            onChange={(e) => reverseForm.setData('reversal_reason', e.target.value)}
                            rows={3}
                            placeholder="اكتب سبب عكس الصرف..."
                        />
                    </FormField>
                </form>
            </Dialog>
        </AppShell>
    );
}

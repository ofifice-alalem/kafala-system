import { useState, type FormEvent } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { ArrowRight, Printer, RotateCcw } from 'lucide-react';
import {
    Alert,
    Button,
    Card,
    Dialog,
    FormField,
    PageHeader,
    StatusBadge,
    Textarea,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import type { ReceiptDetail, ReceiptReversalSummary } from '@/types/collections';

interface ReceiptsShowProps {
    receipt: ReceiptDetail;
    reversalReceipt: ReceiptReversalSummary | null;
    canPrint: boolean;
    canReverse: boolean;
}

export default function ReceiptsShow({
    receipt,
    reversalReceipt,
    canPrint,
    canReverse,
}: ReceiptsShowProps) {
    const [reverseOpen, setReverseOpen] = useState(false);

    const reverseForm = useForm({
        reversal_reason: '',
    });

    const isReversalRecord = receipt.reversed_receipt_id !== null;
    const canShowReverseAction = canReverse && receipt.status === 'posted' && !isReversalRecord;

    const handleReverseSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        reverseForm.post(`/receipts/${receipt.id}/reverse`, {
            preserveScroll: true,
            onSuccess: () => {
                setReverseOpen(false);
                reverseForm.reset();
            },
        });
    };

    return (
        <AppShell title={`إيصال ${receipt.receipt_number}`} activeNavId="receipts">
            <Head title={`إيصال ${receipt.receipt_number}`} />
            <PageHeader
                title={`إيصال إيداع ${receipt.receipt_number}`}
                subtitle={receipt.sponsor?.full_name ?? '—'}
                breadcrumb="الرئيسية / الإيصالات / التفاصيل"
                action={
                    <div className="flex flex-wrap gap-2">
                        <Button type="button" variant="outline" onClick={() => router.visit('/receipts')}>
                            <ArrowRight className="h-4 w-4" />
                            العودة
                        </Button>
                        {canPrint && (
                            <Button
                                type="button"
                                variant="secondary"
                                onClick={() => router.visit(`/receipts/${receipt.id}/print`)}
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
                                عكس الإيداع
                            </Button>
                        )}
                    </div>
                }
            />

            <div className="space-y-4">
                {isReversalRecord && (
                    <Alert variant="warning" title="إيصال عكس">
                        هذا الإيصال يعكس الإيصال الأصلي رقم{' '}
                        <span className="font-numeral font-bold" dir="ltr">
                            {receipt.reversed_receipt_number ?? receipt.reversed_receipt_id}
                        </span>
                        .
                    </Alert>
                )}

                {reversalReceipt && (
                    <Alert variant="warning" title="تم عكس هذا الإيصال">
                        تم تسجيل إيصال عكس برقم{' '}
                        <button
                            type="button"
                            onClick={() => router.visit(`/receipts/${reversalReceipt.id}`)}
                            className="font-numeral font-bold underline cursor-pointer"
                            dir="ltr"
                        >
                            {reversalReceipt.receipt_number}
                        </button>{' '}
                        للسبب: {reversalReceipt.reversal_reason ?? '—'}
                    </Alert>
                )}

                <Card className="theme-card p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5 text-sm">
                    <div>
                        <p className="text-xs text-muted-foreground">رقم الإيصال</p>
                        <p className="font-numeral font-bold mt-1" dir="ltr">
                            {receipt.receipt_number}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">الكفيل</p>
                        <p className="font-bold mt-1">{receipt.sponsor?.full_name ?? '—'}</p>
                        <p className="text-[11px] text-muted-foreground font-numeral" dir="ltr">
                            {receipt.sponsor?.sponsor_code ?? '—'}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">الحالة</p>
                        <div className="mt-1">
                            <StatusBadge
                                tone={receipt.status === 'posted' ? 'active' : 'error'}
                                label={receipt.status === 'posted' ? 'مرحَّل' : 'معكوس'}
                            />
                        </div>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">المبلغ الإجمالي</p>
                        <p className="font-numeral text-lg font-bold tabular-nums mt-1" dir="ltr">
                            {receipt.total_amount}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">تاريخ الإيداع</p>
                        <p className="font-numeral tabular-nums mt-1" dir="ltr">
                            {receipt.payment_date ?? '—'}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">وسيلة الدفع</p>
                        <p className="mt-1">{receipt.payment_method_name ?? '—'}</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">سُجِّل بواسطة</p>
                        <p className="mt-1">{receipt.created_by_name ?? '—'}</p>
                    </div>
                    <div className="sm:col-span-2">
                        <p className="text-xs text-muted-foreground">ملاحظات</p>
                        <p className="mt-1">{receipt.notes ?? 'لا توجد ملاحظات'}</p>
                    </div>
                    {receipt.reversal_reason && (
                        <div className="sm:col-span-3 pt-4 border-t border-border">
                            <p className="text-xs text-muted-foreground">سبب العكس</p>
                            <p className="mt-1 text-foreground">{receipt.reversal_reason}</p>
                        </div>
                    )}
                </Card>

                <Alert variant="info" title="قاعدة العكس الآمن (فك التخصيص أولاً)">
                    يُسمح بعكس إيصال الإيداع بالكامل فقط عندما يكون الرصيد المتاح للإنفاق في حساب
                    الكفيل كافياً لتغطية كامل مبلغ الإيصال. عند وجود تخصيصات نشطة أو مبالغ محجوزة
                    معلقة يجب معالجتها أولاً.
                </Alert>
            </div>

            <Dialog
                open={reverseOpen}
                onClose={() => setReverseOpen(false)}
                title="تأكيد عكس إيصال الإيداع"
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setReverseOpen(false)}>
                            إلغاء
                        </Button>
                        <Button
                            type="submit"
                            form="reverse-receipt-form"
                            variant="destructive"
                            disabled={reverseForm.processing}
                        >
                            {reverseForm.processing ? 'جارٍ العكس...' : 'تأكيد العكس الكامل'}
                        </Button>
                    </div>
                }
            >
                <form id="reverse-receipt-form" onSubmit={handleReverseSubmit} className="space-y-4">
                    <Alert variant="warning" title="إجراء غير قابل للحذف">
                        سيُنشأ إيصال عكس منفصل مرتبط بهذا الإيصال بقيمة{' '}
                        <span className="font-numeral font-bold tabular-nums" dir="ltr">
                            {receipt.total_amount}
                        </span>
                        .
                    </Alert>
                    <FormField
                        label="سبب العكس"
                        required
                        error={reverseForm.errors.reversal_reason}
                    >
                        <Textarea
                            rows={3}
                            value={reverseForm.data.reversal_reason}
                            onChange={(e) => reverseForm.setData('reversal_reason', e.target.value)}
                            placeholder="اكتب سبب عكس الإيداع..."
                        />
                    </FormField>
                </form>
            </Dialog>
        </AppShell>
    );
}

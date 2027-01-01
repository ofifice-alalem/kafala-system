import { Head, router } from '@inertiajs/react';
import { ArrowRight, Printer } from 'lucide-react';
import { Button, StatusBadge } from '@/Components/Mirage';

interface PrintReceiptPayload {
    id: number;
    receipt_number: string;
    sponsor_id: number;
    sponsor: {
        id: number;
        sponsor_code: string;
        full_name: string;
        phone: string | null;
    } | null;
    payment_method_name: string | null;
    payment_date: string | null;
    total_amount: string;
    status: 'posted' | 'reversed';
    reversed_receipt_id: number | null;
    reversed_receipt_number: string | null;
    reversal_reason: string | null;
    created_by_name: string | null;
    notes: string | null;
    created_at: string | null;
}

interface ReceiptsPrintProps {
    receipt: PrintReceiptPayload;
}

export default function ReceiptsPrint({ receipt }: ReceiptsPrintProps) {
    return (
        <div className="min-h-screen bg-background text-foreground p-6 print:p-0" dir="rtl">
            <Head title={`طباعة إيصال ${receipt.receipt_number}`} />

            <div className="max-w-2xl mx-auto space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2 print:hidden">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => router.visit(`/receipts/${receipt.id}`)}
                    >
                        <ArrowRight className="h-4 w-4" />
                        العودة إلى الإيصال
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
                            <p className="text-sm text-muted-foreground mt-1">
                                {receipt.reversed_receipt_id !== null
                                    ? 'إيصال عكس إيداع كفيل'
                                    : 'إيصال استلام إيداع كفيل'}
                            </p>
                        </div>
                        <div className="text-end space-y-1">
                            <p className="text-xs text-muted-foreground">رقم الإيصال</p>
                            <p className="font-numeral text-lg font-bold tabular-nums" dir="ltr">
                                {receipt.receipt_number}
                            </p>
                            <StatusBadge
                                tone={receipt.status === 'posted' ? 'active' : 'error'}
                                label={receipt.status === 'posted' ? 'مرحَّل' : 'معكوس'}
                            />
                        </div>
                    </header>

                    <section className="grid grid-cols-1 sm:grid-cols-2 gap-5 text-sm">
                        <div>
                            <p className="text-xs text-muted-foreground">اسم الكفيل</p>
                            <p className="font-bold mt-1">{receipt.sponsor?.full_name ?? '—'}</p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">رمز الكفيل</p>
                            <p className="font-numeral mt-1" dir="ltr">
                                {receipt.sponsor?.sponsor_code ?? '—'}
                            </p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">تاريخ الدفع</p>
                            <p className="font-numeral tabular-nums mt-1" dir="ltr">
                                {receipt.payment_date ?? '—'}
                            </p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">وسيلة الدفع</p>
                            <p className="mt-1">{receipt.payment_method_name ?? '—'}</p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">الموظف المسجِّل</p>
                            <p className="mt-1">{receipt.created_by_name ?? '—'}</p>
                        </div>
                        {receipt.sponsor?.phone && (
                            <div>
                                <p className="text-xs text-muted-foreground">هاتف الكفيل</p>
                                <p className="font-numeral mt-1" dir="ltr">
                                    {receipt.sponsor.phone}
                                </p>
                            </div>
                        )}
                    </section>

                    <section className="border-y border-border py-5 flex items-center justify-between">
                        <span className="text-sm font-semibold">المبلغ الإجمالي</span>
                        <span className="font-numeral text-2xl font-bold tabular-nums" dir="ltr">
                            {receipt.total_amount}
                        </span>
                    </section>

                    {receipt.reversed_receipt_number && (
                        <p className="text-xs text-muted-foreground">
                            مرجع الإيصال الأصلي:{' '}
                            <span className="font-numeral font-semibold" dir="ltr">
                                {receipt.reversed_receipt_number}
                            </span>
                        </p>
                    )}

                    {receipt.reversal_reason && (
                        <div className="text-sm">
                            <p className="text-xs text-muted-foreground">سبب العكس</p>
                            <p className="mt-1">{receipt.reversal_reason}</p>
                        </div>
                    )}

                    {receipt.notes && (
                        <div className="text-sm">
                            <p className="text-xs text-muted-foreground">ملاحظات</p>
                            <p className="mt-1">{receipt.notes}</p>
                        </div>
                    )}

                    <footer className="pt-8 grid grid-cols-2 gap-8 text-xs text-muted-foreground">
                        <div className="border-t border-border pt-2">توقيع المستلم</div>
                        <div className="border-t border-border pt-2">توقيع الكفيل</div>
                    </footer>
                </div>
            </div>
        </div>
    );
}

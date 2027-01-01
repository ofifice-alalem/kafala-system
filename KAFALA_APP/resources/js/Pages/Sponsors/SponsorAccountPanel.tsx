import { useMemo, useState, type FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeftRight, Plus, Wallet } from 'lucide-react';
import {
    Alert,
    Button,
    Card,
    DataTable,
    Dialog,
    EmptyState,
    FormField,
    Input,
    Select,
    StatusBadge,
    Textarea,
    type Column,
} from '@/Components/Mirage';
import type {
    PaymentMethodOption,
    SponsorAccountTransactionRow,
    SponsorBalanceDispositionRow,
    SponsorBalanceSummary,
    SponsorReceiptSummaryRow,
} from '@/types/collections';

interface SponsorAccountPanelProps {
    sponsorId: number;
    account: SponsorBalanceSummary;
    transactions: SponsorAccountTransactionRow[];
    dispositions: SponsorBalanceDispositionRow[];
    receipts: SponsorReceiptSummaryRow[];
    paymentMethods: PaymentMethodOption[];
    canViewReceipts: boolean;
    canCreateReceipt: boolean;
    canCreateAllocation: boolean;
    canDisposePending: boolean;
    canRefund: boolean;
    canDonate: boolean;
    canPrintReceipt: boolean;
}

const TX_TYPE_LABELS: Record<SponsorAccountTransactionRow['transaction_type'], string> = {
    deposit: 'إيداع',
    deposit_reversal: 'عكس إيداع',
    allocation: 'تخصيص',
    allocation_reversal: 'عكس تخصيص',
    refund: 'استرداد',
    donation: 'تبرع للجمعية',
};

const DISPOSITION_TYPE_LABELS: Record<SponsorBalanceDispositionRow['disposition_type'], string> = {
    pending: 'محجوز معلق',
    refund: 'استرداد',
    donation: 'تبرع للجمعية',
};

const DISPOSITION_STATUS_META: Record<
    SponsorBalanceDispositionRow['status'],
    { label: string; tone: 'active' | 'warning' | 'error' }
> = {
    pending: { label: 'معلق (محجوز)', tone: 'warning' },
    executed: { label: 'منفَّذ', tone: 'active' },
    cancelled: { label: 'ملغى', tone: 'error' },
};

export function SponsorAccountPanel({
    sponsorId,
    account,
    transactions,
    dispositions,
    receipts,
    paymentMethods,
    canViewReceipts,
    canCreateReceipt,
    canCreateAllocation,
    canDisposePending,
    canRefund,
    canDonate,
    canPrintReceipt,
}: SponsorAccountPanelProps) {
    const [depositOpen, setDepositOpen] = useState(false);
    const [dispositionOpen, setDispositionOpen] = useState(false);
    const [executeTarget, setExecuteTarget] = useState<SponsorBalanceDispositionRow | null>(null);
    const [cancelTarget, setCancelTarget] = useState<SponsorBalanceDispositionRow | null>(null);

    const allowedDispositionTypes = useMemo(() => {
        const list: Array<{ value: 'pending' | 'refund' | 'donation'; label: string }> = [];
        if (canDisposePending) list.push({ value: 'pending', label: 'حجز معلق (دون حركة مالية)' });
        if (canRefund) list.push({ value: 'refund', label: 'استرداد نقدي للكفيل' });
        if (canDonate) list.push({ value: 'donation', label: 'تبرع صريح للجمعية' });
        return list;
    }, [canDisposePending, canRefund, canDonate]);

    const allowedExecuteTypes = useMemo(() => {
        const list: Array<{ value: 'refund' | 'donation'; label: string }> = [];
        if (canRefund) list.push({ value: 'refund', label: 'تنفيذ كاسترداد نقدي' });
        if (canDonate) list.push({ value: 'donation', label: 'تنفيذ كتبرع صريح للجمعية' });
        return list;
    }, [canRefund, canDonate]);

    const depositForm = useForm({
        payment_method_id: paymentMethods[0]?.id ? String(paymentMethods[0].id) : '',
        payment_date: new Date().toISOString().slice(0, 10),
        total_amount: '',
        notes: '',
    });

    const dispositionForm = useForm({
        disposition_type: (allowedDispositionTypes[0]?.value ?? 'pending') as
            | 'pending'
            | 'refund'
            | 'donation',
        decision_date: new Date().toISOString().slice(0, 10),
        amount: '',
        payment_method_id: paymentMethods[0]?.id ? String(paymentMethods[0].id) : '',
        transaction_reference: '',
        reason: '',
        evidence_note: '',
    });

    const executeForm = useForm({
        disposition_type: (allowedExecuteTypes[0]?.value ?? 'refund') as 'refund' | 'donation',
        payment_method_id: paymentMethods[0]?.id ? String(paymentMethods[0].id) : '',
        transaction_reference: '',
        reason: '',
        evidence_note: '',
    });

    const cancelForm = useForm({
        reason: '',
    });

    const handleDepositSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        depositForm.transform((data) => ({
            sponsor_id: sponsorId,
            payment_method_id: Number(data.payment_method_id),
            payment_date: data.payment_date,
            total_amount: data.total_amount.trim(),
            notes: data.notes.trim() || null,
        }));
        depositForm.post('/receipts', {
            preserveScroll: true,
            onSuccess: () => {
                setDepositOpen(false);
                depositForm.reset('total_amount', 'notes');
            },
        });
    };

    const handleDispositionSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        dispositionForm.transform((data) => ({
            disposition_type: data.disposition_type,
            decision_date: data.decision_date,
            amount: data.amount.trim(),
            payment_method_id:
                data.disposition_type === 'refund' ? Number(data.payment_method_id) : null,
            transaction_reference: data.transaction_reference.trim() || null,
            reason: data.reason.trim(),
            evidence_note:
                data.disposition_type === 'donation' ? data.evidence_note.trim() : null,
        }));
        dispositionForm.post(`/sponsors/${sponsorId}/dispositions`, {
            preserveScroll: true,
            onSuccess: () => {
                setDispositionOpen(false);
                dispositionForm.reset('amount', 'transaction_reference', 'reason', 'evidence_note');
            },
        });
    };

    const handleExecuteSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!executeTarget) return;
        executeForm.transform((data) => ({
            disposition_type: data.disposition_type,
            payment_method_id:
                data.disposition_type === 'refund' ? Number(data.payment_method_id) : null,
            transaction_reference: data.transaction_reference.trim() || null,
            reason: data.reason.trim() || null,
            evidence_note:
                data.disposition_type === 'donation' ? data.evidence_note.trim() : null,
        }));
        executeForm.post(`/dispositions/${executeTarget.id}/execute`, {
            preserveScroll: true,
            onSuccess: () => {
                setExecuteTarget(null);
                executeForm.reset('transaction_reference', 'reason', 'evidence_note');
            },
        });
    };

    const handleCancelSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!cancelTarget) return;
        cancelForm.post(`/dispositions/${cancelTarget.id}/cancel`, {
            preserveScroll: true,
            onSuccess: () => {
                setCancelTarget(null);
                cancelForm.reset();
            },
        });
    };

    const txColumns: Column<SponsorAccountTransactionRow>[] = [
        { key: 'type', header: 'النوع', render: (row) => TX_TYPE_LABELS[row.transaction_type] },
        {
            key: 'direction',
            header: 'الاتجاه',
            render: (row) => (
                <StatusBadge
                    tone={row.direction === 'credit' ? 'active' : 'warning'}
                    label={row.direction === 'credit' ? 'إضافة (+)' : 'خصم (-)'}
                />
            ),
        },
        {
            key: 'amount',
            header: 'المبلغ',
            render: (row) => (
                <span className="font-numeral font-bold tabular-nums" dir="ltr">
                    {row.amount}
                </span>
            ),
        },
        { key: 'reason', header: 'البيان', render: (row) => row.reason ?? '—' },
        {
            key: 'actor',
            header: 'بواسطة',
            render: (row) => row.created_by_name ?? '—',
        },
    ];

    const dispositionColumns: Column<SponsorBalanceDispositionRow>[] = [
        {
            key: 'number',
            header: 'الرقم',
            render: (row) => (
                <span className="font-numeral font-semibold" dir="ltr">
                    {row.disposition_number}
                </span>
            ),
        },
        {
            key: 'type',
            header: 'القرار',
            render: (row) => DISPOSITION_TYPE_LABELS[row.disposition_type],
        },
        {
            key: 'amount',
            header: 'المبلغ',
            render: (row) => (
                <span className="font-numeral font-bold tabular-nums" dir="ltr">
                    {row.amount}
                </span>
            ),
        },
        {
            key: 'status',
            header: 'الحالة',
            render: (row) => {
                const meta = DISPOSITION_STATUS_META[row.status];
                return <StatusBadge tone={meta.tone} label={meta.label} />;
            },
        },
        { key: 'reason', header: 'السبب / الملاحظة', render: (row) => row.reason ?? '—' },
        {
            key: 'actions',
            header: 'إجراءات',
            render: (row) =>
                row.status === 'pending' ? (
                    <div className="flex flex-wrap gap-2">
                        {allowedExecuteTypes.length > 0 && (
                            <Button
                                type="button"
                                size="sm"
                                variant="primary"
                                onClick={() => setExecuteTarget(row)}
                            >
                                تنفيذ
                            </Button>
                        )}
                        {canDisposePending && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => setCancelTarget(row)}
                            >
                                إلغاء الحجز
                            </Button>
                        )}
                    </div>
                ) : null,
        },
    ];

    const receiptColumns: Column<SponsorReceiptSummaryRow>[] = [
        {
            key: 'number',
            header: 'رقم الإيصال',
            render: (row) => (
                <button
                    type="button"
                    onClick={() => router.visit(`/receipts/${row.id}`)}
                    className="font-numeral font-semibold text-primary hover:underline cursor-pointer"
                    dir="ltr"
                >
                    {row.receipt_number}
                </button>
            ),
        },
        {
            key: 'date',
            header: 'التاريخ',
            render: (row) => (
                <span className="font-numeral text-xs tabular-nums" dir="ltr">
                    {row.payment_date ?? '—'}
                </span>
            ),
        },
        { key: 'method', header: 'الوسيلة', render: (row) => row.payment_method_name ?? '—' },
        {
            key: 'amount',
            header: 'المبلغ',
            render: (row) => (
                <span className="font-numeral font-bold tabular-nums" dir="ltr">
                    {row.total_amount}
                </span>
            ),
        },
        {
            key: 'status',
            header: 'الحالة',
            render: (row) => (
                <StatusBadge
                    tone={row.status === 'posted' ? 'active' : 'error'}
                    label={row.status === 'posted' ? 'مرحَّل' : 'معكوس'}
                />
            ),
        },
        {
            key: 'actions',
            header: 'إجراءات',
            render: (row) =>
                canPrintReceipt ? (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => router.visit(`/receipts/${row.id}/print`)}
                    >
                        طباعة
                    </Button>
                ) : null,
        },
    ];

    return (
        <div className="space-y-4">
            <Card className="theme-card p-6 space-y-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-2">
                        <Wallet className="h-5 w-5 text-primary" />
                        <h2 className="text-base font-bold text-foreground">
                            الحساب المالي المستقل للكفيل
                        </h2>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {canCreateReceipt && (
                            <Button
                                type="button"
                                size="sm"
                                variant="primary"
                                onClick={() => setDepositOpen(true)}
                            >
                                <Plus className="h-4 w-4" />
                                تسجيل إيداع
                            </Button>
                        )}
                        {canCreateAllocation && (
                            <Button
                                type="button"
                                size="sm"
                                variant="secondary"
                                onClick={() =>
                                    router.visit(`/allocations/create?sponsor_id=${sponsorId}`)
                                }
                            >
                                <ArrowLeftRight className="h-4 w-4" />
                                تخصيص رصيد
                            </Button>
                        )}
                        {allowedDispositionTypes.length > 0 && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => setDispositionOpen(true)}
                            >
                                قرار رصيد متبقٍ
                            </Button>
                        )}
                    </div>
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div className="rounded-[var(--radius-control)] border border-border p-4">
                        <p className="text-xs text-muted-foreground">رصيد الدفتر (ledger_balance)</p>
                        <p className="font-numeral text-xl font-bold tabular-nums mt-1" dir="ltr">
                            {account.ledger_balance}
                        </p>
                    </div>
                    <div className="rounded-[var(--radius-control)] border border-border p-4">
                        <p className="text-xs text-muted-foreground">محجوز معلق (pending_reserved)</p>
                        <p className="font-numeral text-xl font-bold tabular-nums mt-1" dir="ltr">
                            {account.pending_reserved}
                        </p>
                    </div>
                    <div className="rounded-[var(--radius-control)] border border-border p-4">
                        <p className="text-xs text-muted-foreground">
                            المتاح للإنفاق (available_to_spend)
                        </p>
                        <p
                            className="font-numeral text-xl font-bold text-primary tabular-nums mt-1"
                            dir="ltr"
                        >
                            {account.available_to_spend}
                        </p>
                    </div>
                </div>
            </Card>

            {canViewReceipts && (
                <Card className="theme-card p-6 space-y-4">
                    <h3 className="text-sm font-bold text-foreground">
                        أحدث إيصالات الإيداع ({receipts.length})
                    </h3>
                    {receipts.length === 0 ? (
                        <EmptyState title="لا توجد إيصالات إيداع لهذا الكفيل" />
                    ) : (
                        <DataTable
                            columns={receiptColumns}
                            data={receipts}
                            rowKey={(r) => String(r.id)}
                        />
                    )}
                </Card>
            )}

            <Card className="theme-card p-6 space-y-4">
                <h3 className="text-sm font-bold text-foreground">
                    قرارات التصرف بالرصيد ({dispositions.length})
                </h3>
                {dispositions.length === 0 ? (
                    <EmptyState title="لا توجد قرارات تصرف بالرصيد" />
                ) : (
                    <DataTable
                        columns={dispositionColumns}
                        data={dispositions}
                        rowKey={(r) => String(r.id)}
                    />
                )}
            </Card>

            <Card className="theme-card p-6 space-y-4">
                <h3 className="text-sm font-bold text-foreground">
                    كشف حركات الحساب (إلحاق فقط — {transactions.length})
                </h3>
                {transactions.length === 0 ? (
                    <EmptyState title="لا توجد حركات مالية في حساب الكفيل" />
                ) : (
                    <DataTable
                        columns={txColumns}
                        data={transactions}
                        rowKey={(r) => String(r.id)}
                    />
                )}
            </Card>

            <Dialog
                open={depositOpen}
                onClose={() => setDepositOpen(false)}
                title="تسجيل إيداع جديد للكفيل"
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setDepositOpen(false)}>
                            إلغاء
                        </Button>
                        <Button
                            type="submit"
                            form="sponsor-deposit-form"
                            variant="primary"
                            disabled={depositForm.processing}
                        >
                            {depositForm.processing ? 'جارٍ الحفظ...' : 'حفظ الإيداع'}
                        </Button>
                    </div>
                }
            >
                <form id="sponsor-deposit-form" onSubmit={handleDepositSubmit} className="space-y-4">
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <FormField
                            label="وسيلة الدفع"
                            required
                            error={depositForm.errors.payment_method_id}
                        >
                            <Select
                                value={depositForm.data.payment_method_id}
                                onChange={(e) =>
                                    depositForm.setData('payment_method_id', e.target.value)
                                }
                                options={paymentMethods.map((m) => ({
                                    value: String(m.id),
                                    label: m.name,
                                }))}
                            />
                        </FormField>
                        <FormField
                            label="تاريخ الدفع"
                            required
                            error={depositForm.errors.payment_date}
                        >
                            <Input
                                type="date"
                                dir="ltr"
                                className="font-numeral"
                                value={depositForm.data.payment_date}
                                onChange={(e) =>
                                    depositForm.setData('payment_date', e.target.value)
                                }
                            />
                        </FormField>
                    </div>
                    <FormField label="المبلغ" required error={depositForm.errors.total_amount}>
                        <Input
                            dir="ltr"
                            className="font-numeral tabular-nums"
                            placeholder="0.00"
                            value={depositForm.data.total_amount}
                            onChange={(e) => depositForm.setData('total_amount', e.target.value)}
                        />
                    </FormField>
                    <FormField label="ملاحظات" error={depositForm.errors.notes}>
                        <Textarea
                            rows={2}
                            value={depositForm.data.notes}
                            onChange={(e) => depositForm.setData('notes', e.target.value)}
                        />
                    </FormField>
                </form>
            </Dialog>

            <Dialog
                open={dispositionOpen}
                onClose={() => setDispositionOpen(false)}
                title="قرار تصرف بالرصيد المتبقي"
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setDispositionOpen(false)}
                        >
                            إلغاء
                        </Button>
                        <Button
                            type="submit"
                            form="sponsor-disposition-form"
                            variant="primary"
                            disabled={dispositionForm.processing}
                        >
                            {dispositionForm.processing ? 'جارٍ التنفيذ...' : 'تسجيل القرار'}
                        </Button>
                    </div>
                }
            >
                <form
                    id="sponsor-disposition-form"
                    onSubmit={handleDispositionSubmit}
                    className="space-y-4"
                >
                    <FormField
                        label="نوع القرار"
                        required
                        error={dispositionForm.errors.disposition_type}
                    >
                        <Select
                            value={dispositionForm.data.disposition_type}
                            onChange={(e) =>
                                dispositionForm.setData(
                                    'disposition_type',
                                    e.target.value as 'pending' | 'refund' | 'donation',
                                )
                            }
                            options={allowedDispositionTypes}
                        />
                    </FormField>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <FormField label="المبلغ" required error={dispositionForm.errors.amount}>
                            <Input
                                dir="ltr"
                                className="font-numeral tabular-nums"
                                placeholder="0.00"
                                value={dispositionForm.data.amount}
                                onChange={(e) => dispositionForm.setData('amount', e.target.value)}
                            />
                        </FormField>
                        <FormField
                            label="تاريخ القرار"
                            required
                            error={dispositionForm.errors.decision_date}
                        >
                            <Input
                                type="date"
                                dir="ltr"
                                className="font-numeral"
                                value={dispositionForm.data.decision_date}
                                onChange={(e) =>
                                    dispositionForm.setData('decision_date', e.target.value)
                                }
                            />
                        </FormField>
                    </div>
                    {dispositionForm.data.disposition_type === 'refund' && (
                        <FormField
                            label="وسيلة الاسترداد"
                            required
                            error={dispositionForm.errors.payment_method_id}
                        >
                            <Select
                                value={dispositionForm.data.payment_method_id}
                                onChange={(e) =>
                                    dispositionForm.setData('payment_method_id', e.target.value)
                                }
                                options={paymentMethods.map((m) => ({
                                    value: String(m.id),
                                    label: m.name,
                                }))}
                            />
                        </FormField>
                    )}
                    {dispositionForm.data.disposition_type === 'donation' && (
                        <FormField
                            label="توثيق موافقة الكفيل"
                            required
                            error={dispositionForm.errors.evidence_note}
                        >
                            <Textarea
                                rows={2}
                                value={dispositionForm.data.evidence_note}
                                onChange={(e) =>
                                    dispositionForm.setData('evidence_note', e.target.value)
                                }
                            />
                        </FormField>
                    )}
                    <FormField label="السبب" required error={dispositionForm.errors.reason}>
                        <Textarea
                            rows={2}
                            value={dispositionForm.data.reason}
                            onChange={(e) => dispositionForm.setData('reason', e.target.value)}
                        />
                    </FormField>
                </form>
            </Dialog>

            <Dialog
                open={executeTarget !== null}
                onClose={() => setExecuteTarget(null)}
                title="تنفيذ الحجز المعلق"
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setExecuteTarget(null)}
                        >
                            إلغاء
                        </Button>
                        <Button
                            type="submit"
                            form="execute-pending-form"
                            variant="primary"
                            disabled={executeForm.processing}
                        >
                            {executeForm.processing ? 'جارٍ التنفيذ...' : 'تنفيذ القرار'}
                        </Button>
                    </div>
                }
            >
                <form
                    id="execute-pending-form"
                    onSubmit={handleExecuteSubmit}
                    className="space-y-4"
                >
                    <Alert variant="info" title="استهلاك الحجز مرة واحدة">
                        سيُنفّذ المبلغ المحجوز{' '}
                        <span className="font-numeral font-bold tabular-nums" dir="ltr">
                            {executeTarget?.amount}
                        </span>{' '}
                        ويُلغى حجزه تلقائياً ضمن نفس العملية الذرية.
                    </Alert>
                    <FormField
                        label="نوع التنفيذ"
                        required
                        error={executeForm.errors.disposition_type}
                    >
                        <Select
                            value={executeForm.data.disposition_type}
                            onChange={(e) =>
                                executeForm.setData(
                                    'disposition_type',
                                    e.target.value as 'refund' | 'donation',
                                )
                            }
                            options={allowedExecuteTypes}
                        />
                    </FormField>
                    {executeForm.data.disposition_type === 'refund' && (
                        <FormField
                            label="وسيلة الاسترداد"
                            required
                            error={executeForm.errors.payment_method_id}
                        >
                            <Select
                                value={executeForm.data.payment_method_id}
                                onChange={(e) =>
                                    executeForm.setData('payment_method_id', e.target.value)
                                }
                                options={paymentMethods.map((m) => ({
                                    value: String(m.id),
                                    label: m.name,
                                }))}
                            />
                        </FormField>
                    )}
                    {executeForm.data.disposition_type === 'donation' && (
                        <FormField
                            label="توثيق موافقة الكفيل"
                            required
                            error={executeForm.errors.evidence_note}
                        >
                            <Textarea
                                rows={2}
                                value={executeForm.data.evidence_note}
                                onChange={(e) =>
                                    executeForm.setData('evidence_note', e.target.value)
                                }
                            />
                        </FormField>
                    )}
                    <FormField label="سبب / ملاحظة إضافية" error={executeForm.errors.reason}>
                        <Textarea
                            rows={2}
                            value={executeForm.data.reason}
                            onChange={(e) => executeForm.setData('reason', e.target.value)}
                        />
                    </FormField>
                </form>
            </Dialog>

            <Dialog
                open={cancelTarget !== null}
                onClose={() => setCancelTarget(null)}
                title="إلغاء الحجز المعلق"
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setCancelTarget(null)}
                        >
                            تراجع
                        </Button>
                        <Button
                            type="submit"
                            form="cancel-pending-form"
                            variant="destructive"
                            disabled={cancelForm.processing}
                        >
                            {cancelForm.processing ? 'جارٍ الإلغاء...' : 'تأكيد الإلغاء'}
                        </Button>
                    </div>
                }
            >
                <form
                    id="cancel-pending-form"
                    onSubmit={handleCancelSubmit}
                    className="space-y-4"
                >
                    <FormField label="سبب الإلغاء" required error={cancelForm.errors.reason}>
                        <Textarea
                            rows={2}
                            value={cancelForm.data.reason}
                            onChange={(e) => cancelForm.setData('reason', e.target.value)}
                        />
                    </FormField>
                </form>
            </Dialog>
        </div>
    );
}

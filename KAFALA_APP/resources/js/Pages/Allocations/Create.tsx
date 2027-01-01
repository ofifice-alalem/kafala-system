import { useState, type FormEvent } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { ArrowRight, RotateCcw } from 'lucide-react';
import {
    Alert,
    Button,
    Card,
    DataTable,
    Dialog,
    FormField,
    PageHeader,
    StatusBadge,
    Textarea,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import type {
    AllocationDetail,
    AllocationLineItem,
    AllocationReversalSummary,
} from '@/types/collections';

interface AllocationsShowProps {
    allocation: AllocationDetail;
    reversalAllocation: AllocationReversalSummary | null;
    canReverse: boolean;
}

export default function AllocationsShow({
    allocation,
    reversalAllocation,
    canReverse,
}: AllocationsShowProps) {
    const [reverseOpen, setReverseOpen] = useState(false);

    const reverseForm = useForm({
        reversal_reason: '',
    });

    const isReversalRecord = allocation.reversed_allocation_id !== null;
    const canShowReverseAction = canReverse && allocation.status === 'posted' && !isReversalRecord;

    const handleReverseSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        reverseForm.post(`/allocations/${allocation.id}/reverse`, {
            preserveScroll: true,
            onSuccess: () => {
                setReverseOpen(false);
                reverseForm.reset();
            },
        });
    };

    const itemColumns: Column<AllocationLineItem>[] = [
        {
            key: 'orphan',
            header: 'اليتيم',
            render: (row) => (
                <div className="space-y-0.5">
                    <p className="font-semibold text-foreground">{row.orphan_name ?? '—'}</p>
                    <p className="text-[11px] text-muted-foreground font-numeral" dir="ltr">
                        {row.orphan_code ?? '—'}
                    </p>
                </div>
            ),
        },
        {
            key: 'period',
            header: 'الشهر',
            render: (row) => (
                <div className="flex items-center gap-2">
                    <span className="font-numeral font-semibold tabular-nums" dir="ltr">
                        {row.billing_year && row.billing_month
                            ? `${row.billing_year}-${String(row.billing_month).padStart(2, '0')}`
                            : '—'}
                    </span>
                    {row.is_retroactive && <StatusBadge tone="info" label="أثر رجعي" />}
                </div>
            ),
        },
        {
            key: 'total',
            header: 'الإجمالي',
            render: (row) => (
                <span className="font-numeral font-bold tabular-nums" dir="ltr">
                    {row.total_amount}
                </span>
            ),
        },
        {
            key: 'orphan_share',
            header: 'حصة اليتيم',
            render: (row) => (
                <span className="font-numeral tabular-nums" dir="ltr">
                    {row.orphan_share}
                </span>
            ),
        },
        {
            key: 'association_share',
            header: 'حصة الجمعية',
            render: (row) => (
                <span className="font-numeral tabular-nums" dir="ltr">
                    {row.association_share}
                </span>
            ),
        },
        {
            key: 'status',
            header: 'حالة البند',
            render: (row) => (
                <StatusBadge
                    tone={row.is_active ? 'active' : 'error'}
                    label={row.is_active ? 'نشط' : 'ملغى بعكس'}
                />
            ),
        },
    ];

    return (
        <AppShell title={`تخصيص ${allocation.allocation_number}`} activeNavId="allocations">
            <Head title={`تخصيص ${allocation.allocation_number}`} />
            <PageHeader
                title={`تخصيص ${allocation.allocation_number}`}
                subtitle={allocation.sponsor?.full_name ?? '—'}
                breadcrumb="الرئيسية / التخصيصات / التفاصيل"
                action={
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => router.visit('/allocations')}
                        >
                            <ArrowRight className="h-4 w-4" />
                            العودة
                        </Button>
                        {canShowReverseAction && (
                            <Button
                                type="button"
                                variant="destructive"
                                onClick={() => setReverseOpen(true)}
                            >
                                <RotateCcw className="h-4 w-4" />
                                عكس التخصيص
                            </Button>
                        )}
                    </div>
                }
            />

            <div className="space-y-4">
                {isReversalRecord && (
                    <Alert variant="warning" title="قيد عكس تخصيص">
                        يعكس هذا السجل التخصيص الأصلي رقم{' '}
                        <span className="font-numeral font-bold" dir="ltr">
                            {allocation.reversed_allocation_number ??
                                allocation.reversed_allocation_id}
                        </span>
                        .
                    </Alert>
                )}

                {reversalAllocation && (
                    <Alert variant="warning" title="تم عكس هذا التخصيص">
                        سُجِّل قيد عكس برقم{' '}
                        <button
                            type="button"
                            onClick={() => router.visit(`/allocations/${reversalAllocation.id}`)}
                            className="font-numeral font-bold underline cursor-pointer"
                            dir="ltr"
                        >
                            {reversalAllocation.allocation_number}
                        </button>{' '}
                        للسبب: {reversalAllocation.reversal_reason ?? '—'}
                    </Alert>
                )}

                <Card className="theme-card p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 text-sm">
                    <div>
                        <p className="text-xs text-muted-foreground">رقم التخصيص</p>
                        <p className="font-numeral font-bold mt-1" dir="ltr">
                            {allocation.allocation_number}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">الكفيل</p>
                        <p className="font-bold mt-1">{allocation.sponsor?.full_name ?? '—'}</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">الحالة</p>
                        <div className="mt-1">
                            <StatusBadge
                                tone={allocation.status === 'posted' ? 'active' : 'error'}
                                label={allocation.status === 'posted' ? 'مرحَّل' : 'معكوس'}
                            />
                        </div>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">سُجِّل بواسطة</p>
                        <p className="mt-1">{allocation.created_by_name ?? '—'}</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">الإجمالي</p>
                        <p className="font-numeral text-lg font-bold tabular-nums mt-1" dir="ltr">
                            {allocation.total_amount}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">حصة الأيتام</p>
                        <p className="font-numeral font-bold tabular-nums mt-1" dir="ltr">
                            {allocation.orphan_share_total}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">حصة الجمعية</p>
                        <p className="font-numeral font-bold tabular-nums mt-1" dir="ltr">
                            {allocation.association_share_total}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">ملاحظات</p>
                        <p className="mt-1">{allocation.notes ?? '—'}</p>
                    </div>
                </Card>

                <Card className="theme-card p-6 space-y-4">
                    <h2 className="text-base font-bold text-foreground">
                        بنود التخصيص ({allocation.items.length})
                    </h2>
                    <DataTable
                        columns={itemColumns}
                        data={allocation.items}
                        rowKey={(row) => String(row.id)}
                    />
                </Card>
            </div>

            <Dialog
                open={reverseOpen}
                onClose={() => setReverseOpen(false)}
                title="تأكيد عكس التخصيص"
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setReverseOpen(false)}>
                            إلغاء
                        </Button>
                        <Button
                            type="submit"
                            form="reverse-allocation-form"
                            variant="destructive"
                            disabled={reverseForm.processing}
                        >
                            {reverseForm.processing ? 'جارٍ العكس...' : 'تأكيد العكس الكامل'}
                        </Button>
                    </div>
                }
            >
                <form
                    id="reverse-allocation-form"
                    onSubmit={handleReverseSubmit}
                    className="space-y-4"
                >
                    <Alert variant="warning" title="شروط العكس الكامل">
                        يُمنع عكس التخصيص إذا كان أي بند فيه قد استُخدم في عملية صرف نشطة (المرحلة
                        04). عند نجاح العكس يعود المبلغ كاملاً إلى رصيد الكفيل وتُحرَّر الأشهر
                        للتغطية مجدداً.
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
                            placeholder="اكتب سبب عكس التخصيص..."
                        />
                    </FormField>
                </form>
            </Dialog>
        </AppShell>
    );
}

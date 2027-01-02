import { useState, type FormEvent } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Plus, RotateCcw } from 'lucide-react';
import {
    Button,
    Card,
    DataTable,
    Dialog,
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
import type { SharedPageProps } from '@/types';
import type { PaginatedData } from '@/types/collections';

interface CategoryOption {
    id: number;
    code: string;
    name: string;
    is_aggregate_salary: boolean;
    is_active: boolean;
}

interface PaymentMethodOption {
    id: number;
    name: string;
}

interface ExpenseRow {
    id: number;
    voucher_number: string;
    billing_year: number;
    billing_month: number;
    payment_date: string;
    amount: string;
    status: 'posted' | 'reversed';
    reversed_expense_id: number | null;
    reversal_reason: string | null;
    notes: string | null;
    created_at: string;
    category: CategoryOption | null;
    payment_method: PaymentMethodOption | null;
    creator: { id: number; name: string } | null;
    reversed_expense: { id: number; voucher_number: string } | null;
    reversal: { id: number; reversed_expense_id: number; voucher_number: string } | null;
}

interface ExpensesIndexProps {
    expenses: PaginatedData<ExpenseRow>;
    categories: CategoryOption[];
    paymentMethods: PaymentMethodOption[];
    availableBalance: string;
    filters: {
        billing_year?: string;
        billing_month?: string;
        expense_category_id?: string;
        status?: string;
    };
}

function getExpenseStatusBadge(row: ExpenseRow) {
    if (row.reversed_expense_id !== null) {
        return { status: 'warning' as const, label: 'ورقة عكس' };
    }
    if (row.status === 'reversed') {
        return { status: 'error' as const, label: 'معكوس' };
    }
    return { status: 'active' as const, label: 'مرحَّل' };
}

export default function AssociationExpensesIndex({
    expenses,
    categories,
    paymentMethods,
    availableBalance,
    filters,
}: ExpensesIndexProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const permissions = auth.user?.permissions ?? [];
    const hasPerm = (p: string) => permissions.includes('*') || permissions.includes(p);

    const canCreate = hasPerm('expenses.create');
    const canReverse = hasPerm('expenses.reverse');

    const activeCategories = categories.filter((c) => c.is_active);
    const now = new Date();
    const today = now.toISOString().slice(0, 10);

    const [createOpen, setCreateOpen] = useState(false);
    const [reversing, setReversing] = useState<ExpenseRow | null>(null);

    const [filterYear, setFilterYear] = useState(filters.billing_year ?? '');
    const [filterMonth, setFilterMonth] = useState(filters.billing_month ?? '');
    const [filterCategory, setFilterCategory] = useState(filters.expense_category_id ?? '');
    const [filterStatus, setFilterStatus] = useState(filters.status ?? '');

    const createForm = useForm({
        expense_category_id: activeCategories[0]?.id ? String(activeCategories[0].id) : '',
        payment_method_id: paymentMethods[0]?.id ? String(paymentMethods[0].id) : '',
        billing_year: String(now.getFullYear()),
        billing_month: String(now.getMonth() + 1),
        payment_date: today,
        amount: '',
        notes: '',
    });

    const reverseForm = useForm({
        reversal_reason: '',
    });

    const applyFilters = (e: FormEvent) => {
        e.preventDefault();
        router.get(
            '/association-expenses',
            {
                ...(filterYear ? { billing_year: filterYear } : {}),
                ...(filterMonth ? { billing_month: filterMonth } : {}),
                ...(filterCategory ? { expense_category_id: filterCategory } : {}),
                ...(filterStatus ? { status: filterStatus } : {}),
            },
            { preserveState: true, replace: true },
        );
    };

    const submitCreate = (e: FormEvent) => {
        e.preventDefault();
        createForm.post('/association-expenses', {
            preserveScroll: true,
            onSuccess: () => {
                createForm.reset('amount', 'notes');
                setCreateOpen(false);
            },
        });
    };

    const submitReverse = (e: FormEvent) => {
        e.preventDefault();
        if (!reversing) return;
        reverseForm.post(`/association-expenses/${reversing.id}/reverse`, {
            preserveScroll: true,
            onSuccess: () => {
                reverseForm.reset();
                setReversing(null);
            },
        });
    };

    const columns: Column<ExpenseRow>[] = [
        {
            key: 'voucher',
            header: 'رقم السند',
            render: (row) => (
                <div>
                    <div className="font-mono text-xs font-medium">{row.voucher_number}</div>
                    {row.reversed_expense && (
                        <div className="text-xs text-muted-foreground">
                            عكس للسند: {row.reversed_expense.voucher_number}
                        </div>
                    )}
                    {row.reversal && (
                        <div className="text-xs text-muted-foreground">
                            أُلغي بالسند: {row.reversal.voucher_number}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'category',
            header: 'البند',
            render: (row) => row.category?.name ?? '—',
        },
        {
            key: 'period',
            header: 'الفترة المالية',
            render: (row) => (
                <span className="font-mono text-xs">
                    {row.billing_year}-{String(row.billing_month).padStart(2, '0')}
                </span>
            ),
        },
        {
            key: 'payment_date',
            header: 'تاريخ الدفع',
            render: (row) => <span className="font-mono text-xs">{row.payment_date?.slice(0, 10)}</span>,
        },
        {
            key: 'created_at',
            header: 'تاريخ التسجيل',
            render: (row) => <span className="font-mono text-xs">{row.created_at?.slice(0, 10)}</span>,
        },
        {
            key: 'amount',
            header: 'المبلغ',
            render: (row) => <span className="font-mono font-semibold">{row.amount}</span>,
        },
        {
            key: 'payment_method',
            header: 'طريقة الدفع',
            render: (row) => row.payment_method?.name ?? '—',
        },
        {
            key: 'status',
            header: 'الحالة',
            render: (row) => {
                const badge = getExpenseStatusBadge(row);
                return <StatusBadge tone={badge.status} label={badge.label} />;
            },
        },
        {
            key: 'creator',
            header: 'المسجّل',
            render: (row) => row.creator?.name ?? '—',
        },
        ...(canReverse
            ? [
                  {
                      key: 'actions',
                      header: 'إجراء',
                      render: (row: ExpenseRow) =>
                          row.status === 'posted' && row.reversed_expense_id === null ? (
                              <Button
                                  variant="ghost"
                                  size="sm"
                                  onClick={() => {
                                      setReversing(row);
                                      reverseForm.reset();
                                      reverseForm.clearErrors();
                                  }}
                                  aria-label={`عكس ${row.voucher_number}`}
                              >
                                  <RotateCcw className="h-4 w-4 ml-1" />
                                  عكس
                              </Button>
                          ) : null,
                  },
              ]
            : []),
    ];

    return (
        <AppShell title="مصروفات الجمعية" activeNavId="association-expenses">
            <Head title="مصروفات الجمعية" />
            <div className="space-y-6">
                <PageHeader
                    title="مصروفات الجمعية الفعلية"
                    subtitle="كل دفعة فعلية تُسجَّل كسجل مستقل وتُخصم حصراً من صندوق الجمعية العام."
                    action={
                        canCreate ? (
                            <Button onClick={() => setCreateOpen(true)}>
                                <Plus className="h-4 w-4 ml-1" />
                                تسجيل مصروف
                            </Button>
                        ) : undefined
                    }
                />

                <div className="grid gap-4 md:grid-cols-3">
                    <StatCard label="الرصيد المتاح في صندوق الجمعية العام" value={availableBalance} />
                </div>

                <Card>
                    <form onSubmit={applyFilters} className="grid gap-3 md:grid-cols-5 items-end mb-4">
                        <FormField label="السنة المالية">
                            <Input
                                type="number"
                                value={filterYear}
                                onChange={(e) => setFilterYear(e.target.value)}
                                placeholder="2027"
                            />
                        </FormField>
                        <FormField label="الشهر">
                            <Select
                                value={filterMonth}
                                onChange={(e) => setFilterMonth(e.target.value)}
                                options={[
                                    { value: '', label: 'الكل' },
                                    ...Array.from({ length: 12 }, (_, i) => ({
                                        value: String(i + 1),
                                        label: String(i + 1),
                                    })),
                                ]}
                            />
                        </FormField>
                        <FormField label="البند">
                            <Select
                                value={filterCategory}
                                onChange={(e) => setFilterCategory(e.target.value)}
                                options={[
                                    { value: '', label: 'الكل' },
                                    ...categories.map((c) => ({
                                        value: String(c.id),
                                        label: `${c.name}${!c.is_active ? ' (معطّل)' : ''}`,
                                    })),
                                ]}
                            />
                        </FormField>
                        <FormField label="الحالة">
                            <Select
                                value={filterStatus}
                                onChange={(e) => setFilterStatus(e.target.value)}
                                options={[
                                    { value: '', label: 'الكل' },
                                    { value: 'posted', label: 'مرحَّل' },
                                    { value: 'reversed', label: 'معكوس' },
                                ]}
                            />
                        </FormField>
                        <Button type="submit" variant="secondary">
                            تصفية
                        </Button>
                    </form>

                    {expenses.data.length === 0 ? (
                        <EmptyState
                            title="لا توجد مصروفات مطابقة"
                            description="سجّل مصروفاً جديداً أو غيّر خيارات التصفية."
                        />
                    ) : (
                        <>
                            <DataTable
                                columns={columns}
                                data={expenses.data}
                                rowKey={(row) => String(row.id)}
                            />
                            {expenses.last_page > 1 && (
                                <div className="mt-4">
                                    <Pagination
                                        page={expenses.current_page}
                                        totalPages={expenses.last_page}
                                        totalItems={expenses.total}
                                        onPageChange={(page) =>
                                            router.get(
                                                '/association-expenses',
                                                { ...filters, page },
                                                { preserveState: true },
                                            )
                                        }
                                    />
                                </div>
                            )}
                        </>
                    )}
                </Card>
            </div>

            <Dialog
                open={createOpen}
                onClose={() => setCreateOpen(false)}
                title="تسجيل مصروف فعلي جديد"
            >
                <form onSubmit={submitCreate} className="space-y-4">
                    <FormField label="بند المصروف" error={createForm.errors.expense_category_id} required>
                        <Select
                            value={createForm.data.expense_category_id}
                            onChange={(e) => createForm.setData('expense_category_id', e.target.value)}
                            options={[
                                { value: '', label: 'اختر البند' },
                                ...activeCategories.map((c) => ({
                                    value: String(c.id),
                                    label: c.name,
                                })),
                            ]}
                        />
                    </FormField>
                    <div className="grid grid-cols-2 gap-3">
                        <FormField label="السنة المالية" error={createForm.errors.billing_year} required>
                            <Input
                                type="number"
                                value={createForm.data.billing_year}
                                onChange={(e) => createForm.setData('billing_year', e.target.value)}
                            />
                        </FormField>
                        <FormField label="الشهر المالي" error={createForm.errors.billing_month} required>
                            <Select
                                value={createForm.data.billing_month}
                                onChange={(e) => createForm.setData('billing_month', e.target.value)}
                                options={Array.from({ length: 12 }, (_, i) => ({
                                    value: String(i + 1),
                                    label: String(i + 1),
                                }))}
                            />
                        </FormField>
                    </div>
                    <FormField label="تاريخ الدفع الفعلي" error={createForm.errors.payment_date} required>
                        <Input
                            type="date"
                            value={createForm.data.payment_date}
                            onChange={(e) => createForm.setData('payment_date', e.target.value)}
                        />
                    </FormField>
                    <div className="grid grid-cols-2 gap-3">
                        <FormField label="المبلغ" error={createForm.errors.amount} required>
                            <Input
                                type="text"
                                inputMode="decimal"
                                placeholder="0.00"
                                value={createForm.data.amount}
                                onChange={(e) => createForm.setData('amount', e.target.value)}
                            />
                        </FormField>
                        <FormField label="طريقة الدفع" error={createForm.errors.payment_method_id} required>
                            <Select
                                value={createForm.data.payment_method_id}
                                onChange={(e) => createForm.setData('payment_method_id', e.target.value)}
                                options={[
                                    { value: '', label: 'اختر الطريقة' },
                                    ...paymentMethods.map((m) => ({
                                        value: String(m.id),
                                        label: m.name,
                                    })),
                                ]}
                            />
                        </FormField>
                    </div>
                    <FormField label="وصف مختصر" error={createForm.errors.notes}>
                        <Input
                            value={createForm.data.notes}
                            onChange={(e) => createForm.setData('notes', e.target.value)}
                            placeholder="اختياري"
                        />
                    </FormField>
                    <div className="flex justify-end gap-2 pt-2">
                        <Button type="button" variant="secondary" onClick={() => setCreateOpen(false)}>
                            إلغاء
                        </Button>
                        <Button type="submit" disabled={createForm.processing}>
                            حفظ المصروف
                        </Button>
                    </div>
                </form>
            </Dialog>

            <Dialog
                open={reversing !== null}
                onClose={() => setReversing(null)}
                title={reversing ? `عكس المصروف ${reversing.voucher_number}` : 'عكس مصروف'}
            >
                <form onSubmit={submitReverse} className="space-y-4">
                    <p className="text-sm text-muted-foreground">
                        سيُحفظ السند الأصلي بحالة معكوس وتُنشأ ورقة عكس مرتبطة مع إرجاع المبلغ لصندوق الجمعية العام.
                    </p>
                    <FormField label="سبب العكس" error={reverseForm.errors.reversal_reason} required>
                        <Input
                            value={reverseForm.data.reversal_reason}
                            onChange={(e) => reverseForm.setData('reversal_reason', e.target.value)}
                            placeholder="اكتب سبب الإلغاء بوضوح"
                        />
                    </FormField>
                    <div className="flex justify-end gap-2 pt-2">
                        <Button type="button" variant="secondary" onClick={() => setReversing(null)}>
                            إلغاء
                        </Button>
                        <Button type="submit" variant="destructive" disabled={reverseForm.processing}>
                            تأكيد العكس
                        </Button>
                    </div>
                </form>
            </Dialog>
        </AppShell>
    );
}

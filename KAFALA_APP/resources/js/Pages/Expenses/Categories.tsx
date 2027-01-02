import { useState, type FormEvent } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Edit2, Plus } from 'lucide-react';
import {
    Badge,
    Button,
    Card,
    DataTable,
    Dialog,
    EmptyState,
    FormField,
    Input,
    PageHeader,
    Pagination,
    StatusBadge,
    Switch,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import { formatDecimal } from '@/lib/format';
import type { SharedPageProps } from '@/types';
import type { PaginatedData } from '@/types/collections';

interface ExpenseCategoryItem {
    id: number;
    code: string;
    name: string;
    description: string | null;
    is_aggregate_salary: boolean;
    deduct_from_sponsorship: boolean;
    sponsorship_deduction_amount: string | null;
    is_active: boolean;
}

interface CategoriesProps {
    categories: PaginatedData<ExpenseCategoryItem>;
    activeDeductionTotal?: string;
}

export default function ExpenseCategoriesPage({
    categories,
    activeDeductionTotal = '0.00',
}: CategoriesProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const permissions = auth.user?.permissions ?? [];
    const canManage = permissions.includes('*') || permissions.includes('expense_categories.manage');

    const [createOpen, setCreateOpen] = useState(false);
    const [editing, setEditing] = useState<ExpenseCategoryItem | null>(null);

    const createForm = useForm({
        code: '',
        name: '',
        description: '',
        is_aggregate_salary: false,
        deduct_from_sponsorship: false,
        sponsorship_deduction_amount: '',
        is_active: true,
    });

    const editForm = useForm({
        name: '',
        description: '',
        is_aggregate_salary: false,
        deduct_from_sponsorship: false,
        sponsorship_deduction_amount: '',
        is_active: true,
    });

    const openEdit = (category: ExpenseCategoryItem) => {
        setEditing(category);
        editForm.setData({
            name: category.name,
            description: category.description ?? '',
            is_aggregate_salary: category.is_aggregate_salary,
            deduct_from_sponsorship: category.deduct_from_sponsorship,
            sponsorship_deduction_amount: category.sponsorship_deduction_amount ?? '',
            is_active: category.is_active,
        });
        editForm.clearErrors();
    };

    const submitCreate = (e: FormEvent) => {
        e.preventDefault();
        createForm.transform((data) => ({
            ...data,
            sponsorship_deduction_amount: data.deduct_from_sponsorship
                ? data.sponsorship_deduction_amount
                : null,
        }));
        createForm.post('/expense-categories', {
            preserveScroll: true,
            onSuccess: () => {
                createForm.reset();
                setCreateOpen(false);
            },
        });
    };

    const submitEdit = (e: FormEvent) => {
        e.preventDefault();
        if (!editing) return;
        editForm.transform((data) => ({
            ...data,
            sponsorship_deduction_amount: data.deduct_from_sponsorship
                ? data.sponsorship_deduction_amount
                : null,
        }));
        editForm.patch(`/expense-categories/${editing.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setEditing(null);
            },
        });
    };

    const columns: Column<ExpenseCategoryItem>[] = [
        {
            key: 'code',
            header: 'الرمز',
            render: (row) => <span className="font-mono text-xs">{row.code}</span>,
        },
        {
            key: 'name',
            header: 'اسم البند',
            render: (row) => (
                <div className="flex items-center gap-2">
                    <span className="font-medium">{row.name}</span>
                    {row.is_aggregate_salary && <Badge>رواتب إجمالية</Badge>}
                </div>
            ),
        },
        {
            key: 'description',
            header: 'الوصف',
            render: (row) => <span className="text-muted-foreground">{row.description || '—'}</span>,
        },
        {
            key: 'deduction',
            header: 'استقطاع الكفالة',
            render: (row) =>
                row.deduct_from_sponsorship && row.sponsorship_deduction_amount ? (
                    <span dir="ltr" className="font-numeral font-bold text-foreground">
                        {formatDecimal(row.sponsorship_deduction_amount)}
                    </span>
                ) : (
                    <span className="text-xs text-muted-foreground">غير مخصوم</span>
                ),
        },
        {
            key: 'is_active',
            header: 'الحالة',
            render: (row) => (
                <StatusBadge
                    tone={row.is_active ? 'active' : 'error'}
                    label={row.is_active ? 'مفعّل' : 'معطّل'}
                />
            ),
        },
        ...(canManage
            ? [
                  {
                      key: 'actions',
                      header: 'إجراء',
                      render: (row: ExpenseCategoryItem) => (
                          <Button
                              variant="ghost"
                              size="sm"
                              onClick={() => openEdit(row)}
                              aria-label={`تعديل ${row.name}`}
                          >
                              <Edit2 className="h-4 w-4" />
                          </Button>
                      ),
                  },
              ]
            : []),
    ];

    return (
        <AppShell title="بنود المصروفات" activeNavId="expense-categories">
            <Head title="بنود المصروفات" />
            <div className="space-y-6">
                <PageHeader
                    title="بنود المصروفات العامة"
                    subtitle={`إجمالي الاستقطاع النشط من كل كفالة جديدة: ${formatDecimal(activeDeductionTotal)}`}
                    action={
                        canManage ? (
                            <Button onClick={() => setCreateOpen(true)}>
                                <Plus className="h-4 w-4 ml-1" />
                                إضافة بند
                            </Button>
                        ) : undefined
                    }
                />

                <Card>
                    {categories.data.length === 0 ? (
                        <EmptyState
                            title="لا توجد بنود مصروفات"
                            description="ابدأ بإضافة بنود عامة مثل الإيجار، الرواتب الإجمالية، والكهرباء."
                        />
                    ) : (
                        <>
                            <DataTable
                                columns={columns}
                                data={categories.data}
                                rowKey={(row) => String(row.id)}
                            />
                            {categories.last_page > 1 && (
                                <div className="mt-4">
                                    <Pagination
                                        page={categories.current_page}
                                        totalPages={categories.last_page}
                                        totalItems={categories.total}
                                        onPageChange={(page) =>
                                            router.get('/expense-categories', { page }, { preserveState: true })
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
                title="إضافة بند مصروف جديد"
            >
                <form onSubmit={submitCreate} className="space-y-4">
                    <FormField label="الرمز (بالإنجليزية)" error={createForm.errors.code} required>
                        <Input
                            value={createForm.data.code}
                            onChange={(e) => createForm.setData('code', e.target.value)}
                            placeholder="electricity"
                        />
                    </FormField>
                    <FormField label="اسم البند" error={createForm.errors.name} required>
                        <Input
                            value={createForm.data.name}
                            onChange={(e) => createForm.setData('name', e.target.value)}
                            placeholder="الكهرباء والماء"
                        />
                    </FormField>
                    <FormField label="وصف مختصر" error={createForm.errors.description}>
                        <Input
                            value={createForm.data.description}
                            onChange={(e) => createForm.setData('description', e.target.value)}
                        />
                    </FormField>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={createForm.data.is_aggregate_salary}
                            onChange={(e) => createForm.setData('is_aggregate_salary', e.target.checked)}
                        />
                        بند رواتب إجمالية (دون ملفات موظفين)
                    </label>
                    <div className="pt-3 border-t border-border space-y-3">
                        <Switch
                            checked={createForm.data.deduct_from_sponsorship}
                            onChange={(checked) => createForm.setData('deduct_from_sponsorship', checked)}
                            label="يُخصم من قيمة الكفالة التي يدفعها الكفيل"
                        />
                        {createForm.data.deduct_from_sponsorship && (
                            <FormField
                                label="المبلغ المخصوم (قيمة ثابتة)"
                                error={createForm.errors.sponsorship_deduction_amount}
                                required
                            >
                                <Input
                                    type="number"
                                    step="0.01"
                                    min={0.01}
                                    className="font-numeral"
                                    dir="ltr"
                                    value={createForm.data.sponsorship_deduction_amount}
                                    onChange={(e) =>
                                        createForm.setData('sponsorship_deduction_amount', e.target.value)
                                    }
                                    placeholder="0.00"
                                />
                            </FormField>
                        )}
                    </div>
                    <div className="flex justify-end gap-2 pt-2">
                        <Button type="button" variant="secondary" onClick={() => setCreateOpen(false)}>
                            إلغاء
                        </Button>
                        <Button type="submit" disabled={createForm.processing}>
                            حفظ
                        </Button>
                    </div>
                </form>
            </Dialog>

            <Dialog
                open={editing !== null}
                onClose={() => setEditing(null)}
                title="تعديل بند المصروف"
            >
                <form onSubmit={submitEdit} className="space-y-4">
                    <FormField label="اسم البند" error={editForm.errors.name} required>
                        <Input
                            value={editForm.data.name}
                            onChange={(e) => editForm.setData('name', e.target.value)}
                        />
                    </FormField>
                    <FormField label="وصف مختصر" error={editForm.errors.description}>
                        <Input
                            value={editForm.data.description}
                            onChange={(e) => editForm.setData('description', e.target.value)}
                        />
                    </FormField>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={editForm.data.is_aggregate_salary}
                            onChange={(e) => editForm.setData('is_aggregate_salary', e.target.checked)}
                        />
                        بند رواتب إجمالية (دون ملفات موظفين)
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={editForm.data.is_active}
                            onChange={(e) => editForm.setData('is_active', e.target.checked)}
                        />
                        البند مفعّل للاستخدام الجديد
                    </label>
                    <div className="pt-3 border-t border-border space-y-3">
                        <Switch
                            checked={editForm.data.deduct_from_sponsorship}
                            onChange={(checked) => editForm.setData('deduct_from_sponsorship', checked)}
                            label="يُخصم من قيمة الكفالة التي يدفعها الكفيل"
                        />
                        {editForm.data.deduct_from_sponsorship && (
                            <FormField
                                label="المبلغ المخصوم (قيمة ثابتة)"
                                error={editForm.errors.sponsorship_deduction_amount}
                                required
                            >
                                <Input
                                    type="number"
                                    step="0.01"
                                    min={0.01}
                                    className="font-numeral"
                                    dir="ltr"
                                    value={editForm.data.sponsorship_deduction_amount}
                                    onChange={(e) =>
                                        editForm.setData('sponsorship_deduction_amount', e.target.value)
                                    }
                                    placeholder="0.00"
                                />
                            </FormField>
                        )}
                    </div>
                    <div className="flex justify-end gap-2 pt-2">
                        <Button type="button" variant="secondary" onClick={() => setEditing(null)}>
                            إلغاء
                        </Button>
                        <Button type="submit" disabled={editForm.processing}>
                            تحديث
                        </Button>
                    </div>
                </form>
            </Dialog>
        </AppShell>
    );
}

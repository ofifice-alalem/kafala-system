import { useState, type FormEvent } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Edit2, Plus } from 'lucide-react';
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
    StatusBadge,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import type { SharedPageProps } from '@/types';
import type { PaginatedData } from '@/types/collections';

interface InKindAidTypeItem {
    id: number;
    name: string;
    unit: string;
    is_active: boolean;
}

interface AidTypesProps {
    aidTypes: PaginatedData<InKindAidTypeItem>;
}

export default function InKindAidTypesPage({ aidTypes }: AidTypesProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const permissions = auth.user?.permissions ?? [];
    const canManage = permissions.includes('*') || permissions.includes('aid.manage');

    const [createOpen, setCreateOpen] = useState(false);
    const [editing, setEditing] = useState<InKindAidTypeItem | null>(null);

    const createForm = useForm({
        name: '',
        unit: '',
        is_active: true,
    });

    const editForm = useForm({
        name: '',
        unit: '',
        is_active: true,
    });

    const openEdit = (item: InKindAidTypeItem) => {
        setEditing(item);
        editForm.setData({
            name: item.name,
            unit: item.unit,
            is_active: item.is_active,
        });
        editForm.clearErrors();
    };

    const submitCreate = (e: FormEvent) => {
        e.preventDefault();
        createForm.post('/in-kind-aid-types', {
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
        editForm.patch(`/in-kind-aid-types/${editing.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditing(null),
        });
    };

    const columns: Column<InKindAidTypeItem>[] = [
        {
            key: 'name',
            header: 'اسم الصنف',
            render: (row) => <span className="font-medium">{row.name}</span>,
        },
        {
            key: 'unit',
            header: 'الوحدة',
            render: (row) => row.unit,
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
                      render: (row: InKindAidTypeItem) => (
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
        <AppShell title="أصناف المساعدات العينية" activeNavId="in-kind-aid-types">
            <Head title="أصناف المساعدات العينية" />
            <div className="space-y-6">
                <PageHeader
                    title="أصناف المساعدات العينية"
                    subtitle="أصناف عامة قابلة لإعادة الاستخدام (مثل: سلة غذائية، بطانيات، كسوة) دون إدارة مخازن."
                    action={
                        canManage ? (
                            <Button onClick={() => setCreateOpen(true)}>
                                <Plus className="h-4 w-4 ml-1" />
                                إضافة صنف
                            </Button>
                        ) : undefined
                    }
                />

                <Card>
                    {aidTypes.data.length === 0 ? (
                        <EmptyState
                            title="لا توجد أصناف مساعدات"
                            description="ابدأ بإضافة أصناف المساعدات العينية المعتمدة لدى الجمعية."
                        />
                    ) : (
                        <>
                            <DataTable
                                columns={columns}
                                data={aidTypes.data}
                                rowKey={(row) => String(row.id)}
                            />
                            {aidTypes.last_page > 1 && (
                                <div className="mt-4">
                                    <Pagination
                                        page={aidTypes.current_page}
                                        totalPages={aidTypes.last_page}
                                        totalItems={aidTypes.total}
                                        onPageChange={(page) =>
                                            router.get('/in-kind-aid-types', { page }, { preserveState: true })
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
                title="إضافة صنف مساعدة عينية"
            >
                <form onSubmit={submitCreate} className="space-y-4">
                    <FormField label="اسم الصنف" error={createForm.errors.name} required>
                        <Input
                            value={createForm.data.name}
                            onChange={(e) => createForm.setData('name', e.target.value)}
                            placeholder="سلة غذائية"
                        />
                    </FormField>
                    <FormField label="وحدة القياس" error={createForm.errors.unit} required>
                        <Input
                            value={createForm.data.unit}
                            onChange={(e) => createForm.setData('unit', e.target.value)}
                            placeholder="سلة / قطعة / كيس"
                        />
                    </FormField>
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
                title="تعديل صنف المساعدة العينية"
            >
                <form onSubmit={submitEdit} className="space-y-4">
                    <FormField label="اسم الصنف" error={editForm.errors.name} required>
                        <Input
                            value={editForm.data.name}
                            onChange={(e) => editForm.setData('name', e.target.value)}
                        />
                    </FormField>
                    <FormField label="وحدة القياس" error={editForm.errors.unit} required>
                        <Input
                            value={editForm.data.unit}
                            onChange={(e) => editForm.setData('unit', e.target.value)}
                        />
                    </FormField>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={editForm.data.is_active}
                            onChange={(e) => editForm.setData('is_active', e.target.checked)}
                        />
                        الصنف مفعّل للاستخدام الجديد
                    </label>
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

import { useMemo, useState, type FormEvent } from 'react';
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
    Select,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import type { SharedPageProps } from '@/types';
import type { PaginatedData } from '@/types/collections';

interface AidTypeOption {
    id: number;
    name: string;
    unit: string;
    is_active: boolean;
}

interface ActiveOrphanOption {
    id: number;
    family_id: number;
    orphan_code: string;
    full_name: string;
}

interface ActiveFamilyOption {
    id: number;
    family_code: string;
    family_name: string;
    orphans: ActiveOrphanOption[];
}

interface AidDisbursementRow {
    id: number;
    aid_type_id: number;
    family_id: number;
    orphan_id: number | null;
    quantity: string;
    disbursement_date: string;
    notes: string | null;
    aid_type: AidTypeOption | null;
    family: { id: number; family_code: string; family_name: string; status: string } | null;
    orphan: { id: number; orphan_code: string; full_name: string; benefit_status: string } | null;
    creator: { id: number; name: string } | null;
}

interface InKindAidIndexProps {
    disbursements: PaginatedData<AidDisbursementRow>;
    aidTypes: AidTypeOption[];
    activeFamilies: ActiveFamilyOption[];
    filters: {
        year?: string;
        aid_type_id?: string;
    };
}

function formatQty(value: string): string {
    const raw = (value ?? '0').trim();
    return raw.includes('.') ? raw.replace(/\.?0+$/, '') : raw;
}

export default function InKindAidIndexPage({
    disbursements,
    aidTypes,
    activeFamilies,
    filters,
}: InKindAidIndexProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const permissions = auth.user?.permissions ?? [];
    const hasPerm = (p: string) => permissions.includes('*') || permissions.includes(p);

    const canCreate = hasPerm('aid.create');
    const canUpdate = hasPerm('aid.update');

    const activeAidTypes = useMemo(() => aidTypes.filter((t) => t.is_active), [aidTypes]);
    const today = new Date().toISOString().slice(0, 10);

    const [createOpen, setCreateOpen] = useState(false);
    const [editing, setEditing] = useState<AidDisbursementRow | null>(null);

    const [filterYear, setFilterYear] = useState(filters.year ? String(filters.year) : '');
    const [filterType, setFilterType] = useState(filters.aid_type_id ? String(filters.aid_type_id) : '');

    const createForm = useForm({
        aid_type_id: activeAidTypes[0]?.id ? String(activeAidTypes[0].id) : '',
        family_id: activeFamilies[0]?.id ? String(activeFamilies[0].id) : '',
        orphan_id: '',
        quantity: '1',
        disbursement_date: today,
        notes: '',
    });

    const editForm = useForm({
        quantity: '',
        disbursement_date: '',
        notes: '',
    });

    const selectedCreateFamily = useMemo(
        () => activeFamilies.find((f) => String(f.id) === createForm.data.family_id) ?? null,
        [activeFamilies, createForm.data.family_id],
    );

    const openEdit = (row: AidDisbursementRow) => {
        setEditing(row);
        editForm.setData({
            quantity: formatQty(row.quantity),
            disbursement_date: row.disbursement_date?.slice(0, 10) ?? today,
            notes: row.notes ?? '',
        });
        editForm.clearErrors();
    };

    const applyFilters = (e: FormEvent) => {
        e.preventDefault();
        router.get(
            '/in-kind-aid',
            {
                ...(filterYear ? { year: filterYear } : {}),
                ...(filterType ? { aid_type_id: filterType } : {}),
            },
            { preserveState: true, replace: true },
        );
    };

    const submitCreate = (e: FormEvent) => {
        e.preventDefault();
        createForm.transform((data) => ({
            ...data,
            orphan_id: data.orphan_id ? Number(data.orphan_id) : null,
        }));
        createForm.post('/in-kind-aid', {
            preserveScroll: true,
            onSuccess: () => {
                createForm.reset('orphan_id', 'quantity', 'notes');
                createForm.setData('quantity', '1');
                setCreateOpen(false);
            },
        });
    };

    const submitEdit = (e: FormEvent) => {
        e.preventDefault();
        if (!editing) return;
        editForm.patch(`/in-kind-aid/${editing.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditing(null),
        });
    };

    const columns: Column<AidDisbursementRow>[] = [
        {
            key: 'date',
            header: 'تاريخ التسليم',
            render: (row) => <span className="font-mono text-xs">{row.disbursement_date?.slice(0, 10)}</span>,
        },
        {
            key: 'family',
            header: 'الأسرة',
            render: (row) => (
                <div>
                    <div className="font-medium">{row.family?.family_name ?? '—'}</div>
                    {row.family?.status === 'benefit_ended' && (
                        <div className="text-xs text-muted-foreground">منتهية الاستفادة (تاريخي)</div>
                    )}
                </div>
            ),
        },
        {
            key: 'orphan',
            header: 'اليتيم (إن حُدد)',
            render: (row) => row.orphan?.full_name ?? 'للأسرة كاملة',
        },
        {
            key: 'type',
            header: 'الصنف',
            render: (row) => row.aid_type?.name ?? '—',
        },
        {
            key: 'quantity',
            header: 'الكمية',
            render: (row) => (
                <span className="font-mono font-semibold">
                    {formatQty(row.quantity)} {row.aid_type?.unit ?? ''}
                </span>
            ),
        },
        {
            key: 'creator',
            header: 'المسجّل',
            render: (row) => row.creator?.name ?? '—',
        },
        {
            key: 'notes',
            header: 'ملاحظات',
            render: (row) => <span className="text-muted-foreground">{row.notes || '—'}</span>,
        },
        ...(canUpdate
            ? [
                  {
                      key: 'actions',
                      header: 'إجراء',
                      render: (row: AidDisbursementRow) => (
                          <Button
                              variant="ghost"
                              size="sm"
                              onClick={() => openEdit(row)}
                              aria-label={`تعديل سجل ${row.id}`}
                          >
                              <Edit2 className="h-4 w-4" />
                          </Button>
                      ),
                  },
              ]
            : []),
    ];

    return (
        <AppShell title="المساعدات العينية" activeNavId="in-kind-aid">
            <Head title="المساعدات العينية" />
            <div className="space-y-6">
                <PageHeader
                    title="سجل صرف المساعدات العينية"
                    subtitle="توثيق المساعدات غير النقدية للأسر والأيتام النشطين مع حفظ السجل التاريخي الكامل."
                    action={
                        canCreate ? (
                            <Button onClick={() => setCreateOpen(true)}>
                                <Plus className="h-4 w-4 ml-1" />
                                تسجيل مساعدة عينية
                            </Button>
                        ) : undefined
                    }
                />

                <Card>
                    <form onSubmit={applyFilters} className="grid gap-3 md:grid-cols-3 items-end mb-4">
                        <FormField label="السنة">
                            <Input
                                type="number"
                                value={filterYear}
                                onChange={(e) => setFilterYear(e.target.value)}
                                placeholder="2027"
                            />
                        </FormField>
                        <FormField label="الصنف">
                            <Select
                                value={filterType}
                                onChange={(e) => setFilterType(e.target.value)}
                                options={[
                                    { value: '', label: 'الكل' },
                                    ...aidTypes.map((t) => ({
                                        value: String(t.id),
                                        label: `${t.name}${!t.is_active ? ' (معطّل)' : ''}`,
                                    })),
                                ]}
                            />
                        </FormField>
                        <Button type="submit" variant="secondary">
                            تصفية
                        </Button>
                    </form>

                    {disbursements.data.length === 0 ? (
                        <EmptyState
                            title="لا توجد مساعدات عينية مسجّلة"
                            description="ابدأ بتسجيل أول مساعدة عينية أو غيّر خيارات التصفية."
                        />
                    ) : (
                        <>
                            <DataTable
                                columns={columns}
                                data={disbursements.data}
                                rowKey={(row) => String(row.id)}
                            />
                            {disbursements.last_page > 1 && (
                                <div className="mt-4">
                                    <Pagination
                                        page={disbursements.current_page}
                                        totalPages={disbursements.last_page}
                                        totalItems={disbursements.total}
                                        onPageChange={(page) =>
                                            router.get('/in-kind-aid', { ...filters, page }, { preserveState: true })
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
                title="تسجيل مساعدة عينية"
            >
                <form onSubmit={submitCreate} className="space-y-4">
                    <FormField label="الأسرة المستفيدة (النشطة فقط)" error={createForm.errors.family_id} required>
                        <Select
                            value={createForm.data.family_id}
                            onChange={(e) => {
                                createForm.setData({
                                    ...createForm.data,
                                    family_id: e.target.value,
                                    orphan_id: '',
                                });
                            }}
                            options={[
                                { value: '', label: 'اختر الأسرة' },
                                ...activeFamilies.map((f) => ({
                                    value: String(f.id),
                                    label: `${f.family_name} (${f.family_code})`,
                                })),
                            ]}
                        />
                    </FormField>
                    <FormField label="اليتيم (اختياري)" error={createForm.errors.orphan_id}>
                        <Select
                            value={createForm.data.orphan_id}
                            onChange={(e) => createForm.setData('orphan_id', e.target.value)}
                            options={[
                                { value: '', label: 'للأسرة كاملة' },
                                ...(selectedCreateFamily?.orphans ?? []).map((o) => ({
                                    value: String(o.id),
                                    label: `${o.full_name} (${o.orphan_code})`,
                                })),
                            ]}
                        />
                    </FormField>
                    <FormField label="صنف المساعدة" error={createForm.errors.aid_type_id} required>
                        <Select
                            value={createForm.data.aid_type_id}
                            onChange={(e) => createForm.setData('aid_type_id', e.target.value)}
                            options={[
                                { value: '', label: 'اختر الصنف' },
                                ...activeAidTypes.map((t) => ({
                                    value: String(t.id),
                                    label: `${t.name} (${t.unit})`,
                                })),
                            ]}
                        />
                    </FormField>
                    <div className="grid grid-cols-2 gap-3">
                        <FormField label="الكمية" error={createForm.errors.quantity} required>
                            <Input
                                type="text"
                                inputMode="decimal"
                                value={createForm.data.quantity}
                                onChange={(e) => createForm.setData('quantity', e.target.value)}
                            />
                        </FormField>
                        <FormField label="تاريخ التسليم" error={createForm.errors.disbursement_date} required>
                            <Input
                                type="date"
                                value={createForm.data.disbursement_date}
                                onChange={(e) => createForm.setData('disbursement_date', e.target.value)}
                            />
                        </FormField>
                    </div>
                    <FormField label="ملاحظات" error={createForm.errors.notes}>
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
                            حفظ
                        </Button>
                    </div>
                </form>
            </Dialog>

            <Dialog
                open={editing !== null}
                onClose={() => setEditing(null)}
                title="تعديل سجل مساعدة عينية"
            >
                <form onSubmit={submitEdit} className="space-y-4">
                    {editing && (
                        <div className="text-sm text-muted-foreground space-y-1">
                            <div>الأسرة: {editing.family?.family_name ?? '—'}</div>
                            <div>
                                الصنف: {editing.aid_type?.name ?? '—'} ({editing.aid_type?.unit ?? ''})
                            </div>
                        </div>
                    )}
                    <div className="grid grid-cols-2 gap-3">
                        <FormField label="الكمية" error={editForm.errors.quantity} required>
                            <Input
                                type="text"
                                inputMode="decimal"
                                value={editForm.data.quantity}
                                onChange={(e) => editForm.setData('quantity', e.target.value)}
                            />
                        </FormField>
                        <FormField label="تاريخ التسليم" error={editForm.errors.disbursement_date} required>
                            <Input
                                type="date"
                                value={editForm.data.disbursement_date}
                                onChange={(e) => editForm.setData('disbursement_date', e.target.value)}
                            />
                        </FormField>
                    </div>
                    <FormField label="ملاحظات" error={editForm.errors.notes}>
                        <Input
                            value={editForm.data.notes}
                            onChange={(e) => editForm.setData('notes', e.target.value)}
                        />
                    </FormField>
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

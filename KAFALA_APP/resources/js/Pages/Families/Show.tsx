import { useState, type FormEvent } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Eye, Pencil, Plus } from 'lucide-react';
import {
    Button,
    Card,
    Checkbox,
    DataTable,
    Dialog,
    EmptyState,
    FormField,
    Input,
    PageHeader,
    Select,
    StatusBadge,
    Textarea,
    cn,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import { formatDecimal } from '@/lib/format';
import type { SharedPageProps } from '@/types';
import type { FamilyDetail, OrphanSummaryItem } from '@/types/families-orphans';

interface FamilyInKindAidItem {
    id: number;
    aid_type_name: string | null;
    aid_type_unit: string | null;
    orphan_name: string | null;
    quantity: string;
    disbursement_date: string | null;
    creator_name: string | null;
    notes: string | null;
}

interface FamilyShowProps {
    family: FamilyDetail;
    canViewNotes: boolean;
    canUpdateNotes: boolean;
    canViewInKindAid?: boolean;
    inKindAid?: FamilyInKindAidItem[];
}

export default function FamilyShow({
    family,
    canViewNotes,
    canUpdateNotes,
    canViewInKindAid = false,
    inKindAid = [],
}: FamilyShowProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const permissions = auth.user?.permissions ?? [];
    const hasPerm = (p: string) => permissions.includes('*') || permissions.includes(p);

    const canUpdate = hasPerm('families.update');
    const canCreateOrphan = hasPerm('orphans.create');

    const [editOpen, setEditOpen] = useState(false);
    const [addOrphanOpen, setAddOrphanOpen] = useState(false);

    const editForm = useForm({
        family_name: family.family_name,
        family_book_number: family.family_book_number ?? '',
        deceased_father_name: family.deceased_father_name ?? '',
        mother_name: family.mother_name ?? '',
        mother_status: family.mother_status ?? '',
        orphan_type: family.orphan_type,
        members_count: family.members_count ? String(family.members_count) : '',
        primary_phone: family.primary_phone ?? '',
        secondary_phone: family.secondary_phone ?? '',
        area: family.area ?? '',
        address: family.address ?? '',
        notes: family.notes ?? '',
    });

    const orphanForm = useForm({
        family_id: family.id,
        full_name: '',
        gender: 'male' as 'male' | 'female',
        birth_date: '',
        is_foreign: false,
        birth_order: '',
        national_id: '',
        benefit_start_date: new Date().toISOString().slice(0, 10),
    });

    const handleUpdateFamily = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        editForm.transform((data) => {
            const payload: Record<string, unknown> = {
                family_name: data.family_name,
                family_book_number: data.family_book_number || null,
                deceased_father_name: data.deceased_father_name || null,
                mother_name: data.mother_name || null,
                mother_status: data.mother_status || null,
                orphan_type: data.orphan_type,
                members_count: data.members_count ? Number(data.members_count) : null,
                primary_phone: data.primary_phone || null,
                secondary_phone: data.secondary_phone || null,
                area: data.area || null,
                address: data.address || null,
            };
            if (canUpdateNotes) {
                payload.notes = data.notes || null;
            }
            return payload;
        });

        editForm.patch(`/families/${family.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditOpen(false),
        });
    };

    const handleAddOrphan = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        orphanForm.transform((data) => ({
            ...data,
            birth_order: data.birth_order ? Number(data.birth_order) : null,
            national_id: data.national_id || null,
        }));
        orphanForm.post('/orphans', {
            preserveScroll: true,
            onSuccess: () => {
                setAddOrphanOpen(false);
                orphanForm.reset();
            },
        });
    };

    const orphanColumns: Column<OrphanSummaryItem>[] = [
        { key: 'code', header: 'الرمز', render: (row) => <span className="font-numeral font-bold" dir="ltr">{row.orphan_code}</span> },
        { key: 'full_name', header: 'الاسم', render: (row) => <span className="font-bold">{row.full_name}</span> },
        { key: 'gender', header: 'الجنس', render: (row) => row.gender === 'male' ? 'ذكر' : 'أنثى' },
        { key: 'age', header: 'العمر', render: (row) => <span className="font-numeral">{row.age ?? '—'}</span> },
        { key: 'status', header: 'الاستفادة', render: (row) => (
            <StatusBadge
                tone={row.benefit_status === 'active' ? 'active' : row.benefit_status === 'paused' ? 'warning' : 'error'}
                label={row.benefit_status === 'active' ? 'نشط' : row.benefit_status === 'paused' ? 'موقوف' : 'منتهٍ'}
            />
        ) },
        { key: 'actions', header: 'إجراءات', render: (row) => (
            <Button type="button" variant="outline" size="sm" onClick={() => router.visit(`/orphans/${row.id}`)}>
                <Eye className="h-3.5 w-3.5" />
                الملف
            </Button>
        ) },
    ];

    return (
        <AppShell title={family.family_name} activeNavId="families">
            <Head title={family.family_name} />
            <PageHeader
                title={family.family_name}
                subtitle={`رمز الأسرة: ${family.family_code}`}
                breadcrumb="الرئيسية / الأسر / التفاصيل"
                action={
                    <div className="flex flex-wrap gap-2">
                        {canUpdate && (
                            <Button type="button" variant="outline" onClick={() => setEditOpen(true)}>
                                <Pencil className="h-4 w-4" />
                                تعديل الأسرة
                            </Button>
                        )}
                        {canCreateOrphan && (
                            <Button type="button" variant="primary" onClick={() => setAddOrphanOpen(true)}>
                                <Plus className="h-4 w-4" />
                                إضافة يتيم
                            </Button>
                        )}
                    </div>
                }
            />

            <div className="space-y-6">
                <Card className="theme-card p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 text-sm">
                    <div>
                        <p className="text-xs text-muted-foreground">رقم العائلة</p>
                        <p className="font-numeral font-bold mt-1" dir="ltr">{family.family_book_number ?? '—'}</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">الأب المتوفى</p>
                        <p className="font-bold mt-1">{family.deceased_father_name ?? '—'}</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">الأم</p>
                        <p className="font-bold mt-1">{family.mother_name ?? '—'}</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">نوع اليتم</p>
                        <p className="font-bold mt-1">{family.orphan_type === 'both_parents_deceased' ? 'يتيم الأبوين' : 'يتيم الأب'}</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">عدد الأفراد</p>
                        <p className="font-numeral font-bold mt-1">{family.members_count ?? '—'}</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">الهاتف الأساسي</p>
                        <p className="font-numeral mt-1" dir="ltr">{family.primary_phone ?? '—'}</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">الهاتف البديل</p>
                        <p className="font-numeral mt-1" dir="ltr">{family.secondary_phone ?? '—'}</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">المنطقة</p>
                        <p className="mt-1">{family.area ?? '—'}</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">الحالة</p>
                        <div className="mt-1">
                            <StatusBadge
                                tone={family.status === 'active' ? 'active' : 'warning'}
                                label={family.status === 'active' ? 'نشطة' : 'منتهية الاستفادة'}
                            />
                        </div>
                    </div>
                    {canViewNotes && (
                        <div className="sm:col-span-2 lg:col-span-4 pt-4 border-t border-border">
                            <p className="text-xs text-muted-foreground">ملاحظات الأسرة (خاصة)</p>
                            <p className="mt-1 text-foreground">{family.notes ?? 'لا توجد ملاحظات'}</p>
                        </div>
                    )}
                </Card>

                <Card className="theme-card p-5 space-y-4">
                    <h2 className="text-base font-bold text-foreground">الأبناء المسجّلون ({family.orphans.length})</h2>
                    {family.orphans.length === 0 ? (
                        <EmptyState title="لا يوجد أبناء مسجّلون" description="أضف أيتام الأسرة من زر إضافة يتيم." />
                    ) : (
                        <DataTable columns={orphanColumns} data={family.orphans} rowKey={(row) => String(row.id)} />
                    )}
                </Card>

                {canViewInKindAid && (
                    <Card className="theme-card p-5 space-y-4">
                        <h2 className="text-base font-bold text-foreground">
                            سجل المساعدات العينية ({inKindAid.length})
                        </h2>
                        {inKindAid.length === 0 ? (
                            <EmptyState
                                title="لا توجد مساعدات عينية مسجّلة"
                                description="لم يتم تسجيل أي مساعدات عينية لهذه الأسرة بعد."
                            />
                        ) : (
                            <DataTable
                                columns={[
                                    {
                                        key: 'date',
                                        header: 'تاريخ التسليم',
                                        render: (row: FamilyInKindAidItem) => (
                                            <span className="font-mono text-xs">{row.disbursement_date ?? '—'}</span>
                                        ),
                                    },
                                    {
                                        key: 'type',
                                        header: 'الصنف',
                                        render: (row: FamilyInKindAidItem) => row.aid_type_name ?? '—',
                                    },
                                    {
                                        key: 'quantity',
                                        header: 'الكمية',
                                        render: (row: FamilyInKindAidItem) => (
                                            <span className="font-mono font-semibold">
                                                {formatDecimal(row.quantity)} {row.aid_type_unit ?? ''}
                                            </span>
                                        ),
                                    },
                                    {
                                        key: 'orphan',
                                        header: 'اليتيم',
                                        render: (row: FamilyInKindAidItem) => row.orphan_name ?? 'للأسرة كاملة',
                                    },
                                    {
                                        key: 'notes',
                                        header: 'ملاحظات',
                                        render: (row: FamilyInKindAidItem) => row.notes || '—',
                                    },
                                ]}
                                data={inKindAid}
                                rowKey={(row) => String(row.id)}
                            />
                        )}
                    </Card>
                )}
            </div>

            <Dialog
                open={editOpen}
                onClose={() => setEditOpen(false)}
                title="تعديل بيانات الأسرة"
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setEditOpen(false)}>إلغاء</Button>
                        <Button type="submit" form="edit-family-form" variant="primary" disabled={editForm.processing}>حفظ</Button>
                    </div>
                }
            >
                <form id="edit-family-form" onSubmit={handleUpdateFamily} className="space-y-4">
                    <FormField label="اسم الأسرة" required error={editForm.errors.family_name}>
                        <Input value={editForm.data.family_name} onChange={(e) => editForm.setData('family_name', e.target.value)} />
                    </FormField>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <FormField label="رقم العائلة" error={editForm.errors.family_book_number}>
                            <Input value={editForm.data.family_book_number} onChange={(e) => editForm.setData('family_book_number', e.target.value)} />
                        </FormField>
                        <FormField label="الأب المتوفى" error={editForm.errors.deceased_father_name}>
                            <Input value={editForm.data.deceased_father_name} onChange={(e) => editForm.setData('deceased_father_name', e.target.value)} />
                        </FormField>
                        <FormField label="الأم" error={editForm.errors.mother_name}>
                            <Input value={editForm.data.mother_name} onChange={(e) => editForm.setData('mother_name', e.target.value)} />
                        </FormField>
                        <FormField label="الهاتف الأساسي" error={editForm.errors.primary_phone}>
                            <Input value={editForm.data.primary_phone} onChange={(e) => editForm.setData('primary_phone', e.target.value)} />
                        </FormField>
                        <FormField label="المنطقة" error={editForm.errors.area}>
                            <Input value={editForm.data.area} onChange={(e) => editForm.setData('area', e.target.value)} />
                        </FormField>
                        <FormField label="عدد الأفراد" error={editForm.errors.members_count}>
                            <Input type="number" min={1} value={editForm.data.members_count} onChange={(e) => editForm.setData('members_count', e.target.value)} />
                        </FormField>
                        <FormField label="نوع اليتم" required error={editForm.errors.orphan_type} className="sm:col-span-2">
                            <div className="grid grid-cols-2 gap-2" role="group" aria-label="نوع اليتم">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="md"
                                    aria-pressed={editForm.data.orphan_type === 'father_deceased'}
                                    onClick={() => editForm.setData('orphan_type', 'father_deceased')}
                                    className={cn(
                                        'w-full',
                                        editForm.data.orphan_type === 'father_deceased'
                                            ? 'bg-primary/20 text-primary-subtle-foreground border-primary/60 hover:bg-primary/25 hover:border-primary/70 hover:text-primary-subtle-foreground'
                                            : 'bg-card/40 text-muted-foreground border-border hover:border-[hsl(var(--primary-border))] hover:text-foreground hover:bg-card/60',
                                    )}
                                >
                                    يتيم الأب
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="md"
                                    aria-pressed={editForm.data.orphan_type === 'both_parents_deceased'}
                                    onClick={() => editForm.setData('orphan_type', 'both_parents_deceased')}
                                    className={cn(
                                        'w-full',
                                        editForm.data.orphan_type === 'both_parents_deceased'
                                            ? 'bg-primary/20 text-primary-subtle-foreground border-primary/60 hover:bg-primary/25 hover:border-primary/70 hover:text-primary-subtle-foreground'
                                            : 'bg-card/40 text-muted-foreground border-border hover:border-[hsl(var(--primary-border))] hover:text-foreground hover:bg-card/60',
                                    )}
                                >
                                    يتيم الأبوين
                                </Button>
                            </div>
                        </FormField>
                    </div>
                    {canUpdateNotes && (
                        <FormField label="ملاحظات الأسرة (خاصة)" error={editForm.errors.notes}>
                            <Textarea value={editForm.data.notes} onChange={(e) => editForm.setData('notes', e.target.value)} rows={3} />
                        </FormField>
                    )}
                </form>
            </Dialog>

            <Dialog
                open={addOrphanOpen}
                onClose={() => setAddOrphanOpen(false)}
                title="إضافة يتيم للأسرة"
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setAddOrphanOpen(false)}>إلغاء</Button>
                        <Button type="submit" form="add-orphan-form" variant="primary" disabled={orphanForm.processing}>حفظ</Button>
                    </div>
                }
            >
                <form id="add-orphan-form" onSubmit={handleAddOrphan} className="space-y-4">
                    <FormField label="الاسم الكامل" required error={orphanForm.errors.full_name}>
                        <Input value={orphanForm.data.full_name} onChange={(e) => orphanForm.setData('full_name', e.target.value)} />
                    </FormField>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <FormField label="الجنس" required error={orphanForm.errors.gender}>
                            <Select
                                value={orphanForm.data.gender}
                                onChange={(e) => orphanForm.setData('gender', e.target.value as 'male' | 'female')}
                                options={[
                                    { value: 'male', label: 'ذكر' },
                                    { value: 'female', label: 'أنثى' },
                                ]}
                            />
                        </FormField>
                        <FormField label="تاريخ الميلاد" required error={orphanForm.errors.birth_date}>
                            <Input type="date" value={orphanForm.data.birth_date} onChange={(e) => orphanForm.setData('birth_date', e.target.value)} />
                        </FormField>
                        <FormField label="تاريخ بدء الاستفادة" required error={orphanForm.errors.benefit_start_date}>
                            <Input type="date" value={orphanForm.data.benefit_start_date} onChange={(e) => orphanForm.setData('benefit_start_date', e.target.value)} />
                        </FormField>
                    </div>
                    <Checkbox
                        checked={orphanForm.data.is_foreign}
                        onChange={(checked) => orphanForm.setData('is_foreign', checked)}
                        label="غير مواطن (أجنبي)"
                    />
                </form>
            </Dialog>
        </AppShell>
    );
}

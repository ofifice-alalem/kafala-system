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
    IconButton,
    InfoCard,
    Input,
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
    const canUpdateOrphan = hasPerm('orphans.update');
    const canCreateGuardian = hasPerm('guardians.create');

    const [editOpen, setEditOpen] = useState(false);
    const [addOrphanOpen, setAddOrphanOpen] = useState(false);
    const [editingOrphan, setEditingOrphan] = useState<OrphanSummaryItem | null>(null);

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
        legacy_serial: '',
        benefit_start_date: new Date().toISOString().slice(0, 10),
        notes: '',
        exception_notes: '',
        guardian_full_name: '',
        guardian_relationship: 'mother',
        guardian_national_id: '',
        guardian_phone: '',
    });

    const editOrphanForm = useForm({
        family_id: family.id,
        full_name: '',
        gender: 'male' as 'male' | 'female',
        birth_date: '',
        benefit_start_date: '',
        national_id: '',
        birth_order: '',
        legacy_serial: '',
        benefit_status: '' as '' | 'active' | 'paused',
        is_foreign: false,
        notes: '',
        exception_notes: '',
    });

    const openEditOrphan = (orphan: OrphanSummaryItem) => {
        setEditingOrphan(orphan);
        editOrphanForm.setData({
            family_id: family.id,
            full_name: orphan.full_name,
            gender: orphan.gender,
            birth_date: orphan.birth_date ?? '',
            benefit_start_date: orphan.benefit_start_date ?? '',
            national_id: orphan.national_id ?? '',
            birth_order: orphan.birth_order ? String(orphan.birth_order) : '',
            legacy_serial: orphan.legacy_serial ? String(orphan.legacy_serial) : '',
            benefit_status: orphan.benefit_status === 'terminated' ? '' : orphan.benefit_status,
            is_foreign: orphan.is_foreign,
            notes: orphan.notes ?? '',
            exception_notes: orphan.exception_notes ?? '',
        });
        editOrphanForm.clearErrors();
    };

    const handleUpdateOrphan = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!editingOrphan) return;

        editOrphanForm.transform((data) => {
            const payload: Record<string, unknown> = {
                family_id: data.family_id,
                full_name: data.full_name,
                gender: data.gender,
                birth_date: data.birth_date,
                benefit_start_date: data.benefit_start_date,
                national_id: data.national_id || null,
                birth_order: data.birth_order ? Number(data.birth_order) : null,
                legacy_serial: data.legacy_serial ? Number(data.legacy_serial) : null,
                is_foreign: data.is_foreign,
                notes: data.notes || null,
                exception_notes: data.exception_notes || null,
            };
            if (
                editingOrphan.benefit_status !== 'terminated' &&
                (data.benefit_status === 'active' || data.benefit_status === 'paused')
            ) {
                payload.benefit_status = data.benefit_status;
            }
            return payload;
        });

        editOrphanForm.patch(`/orphans/${editingOrphan.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditingOrphan(null),
        });
    };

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
        orphanForm.transform((data) => {
            const payload: Record<string, unknown> = {
                family_id: data.family_id,
                full_name: data.full_name,
                gender: data.gender,
                birth_date: data.birth_date,
                is_foreign: data.is_foreign,
                birth_order: data.birth_order ? Number(data.birth_order) : null,
                national_id: data.national_id || null,
                legacy_serial: data.legacy_serial ? Number(data.legacy_serial) : null,
                benefit_start_date: data.benefit_start_date,
                notes: data.notes || null,
                exception_notes: data.exception_notes || null,
            };

            if (canCreateGuardian && data.guardian_full_name.trim() !== '') {
                payload.guardian = {
                    full_name: data.guardian_full_name.trim(),
                    relationship: data.guardian_relationship,
                    national_id: data.guardian_national_id || null,
                    phone: data.guardian_phone || null,
                    effective_from: data.benefit_start_date,
                };
            }

            return payload;
        });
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
            <div className="flex items-center gap-1.5">
                <IconButton
                    variant="outline"
                    size="sm"
                    label={`عرض ملف ${row.full_name}`}
                    onClick={() => router.visit(`/orphans/${row.id}`)}
                >
                    <Eye className="h-4 w-4" />
                </IconButton>
                {canUpdateOrphan && (
                    <IconButton
                        variant="outline"
                        size="sm"
                        label={`تعديل بيانات ${row.full_name}`}
                        onClick={() => openEditOrphan(row)}
                    >
                        <Pencil className="h-4 w-4" />
                    </IconButton>
                )}
            </div>
        ) },
    ];

    return (
        <AppShell title={family.family_name} activeNavId="families">
            <Head title={family.family_name} />
            <header className="flex flex-wrap items-end justify-between gap-4 pb-6 border-b border-border mb-6">
                <div className="space-y-1.5">
                    <p className="text-xs text-muted-foreground">
                        الرئيسية / الأسر / <span className="font-numeral" dir="ltr">{family.family_code}</span>
                    </p>
                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-bold text-foreground tracking-tight">
                            {family.family_name}
                        </h1>
                        <span
                            dir="ltr"
                            className="font-numeral text-xs font-semibold tracking-wider text-muted-foreground border border-border bg-secondary/40 px-2.5 py-1 rounded-[var(--radius-badge)]"
                        >
                            {family.family_code}
                        </span>
                    </div>
                </div>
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
            </header>

            <div className="space-y-6">
                <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-stretch">
                    {/* Right (RTL first): Open hairline KPI grid, 2 per row, equal height */}
                    <div className="lg:col-span-6 grid grid-cols-2 grid-rows-3 border-t border-border/70 lg:border-t-0">
                        <div className="p-5 border-b border-border/70 flex flex-col justify-center gap-2">
                            <p className="text-xs font-medium text-muted-foreground">حالة الأسرة</p>
                            <p className="text-xl font-bold text-foreground">
                                {family.status === 'active' ? 'نشطة' : 'منتهية'}
                            </p>
                        </div>
                        <div className="p-5 border-b border-r border-border/70 flex flex-col justify-center gap-2">
                            <p className="text-xs font-medium text-muted-foreground">الأبناء المسجّلون</p>
                            <p dir="ltr" className="font-numeral text-3xl leading-none text-foreground text-right">
                                {family.orphans.length}
                            </p>
                        </div>
                        <div className="p-5 border-b border-border/70 flex flex-col justify-center gap-2">
                            <p className="text-xs font-medium text-muted-foreground">عدد أفراد الأسرة</p>
                            <p dir="ltr" className="font-numeral text-3xl leading-none text-foreground text-right">
                                {family.members_count ?? '—'}
                            </p>
                        </div>
                        <div className="p-5 border-b border-r border-border/70 flex flex-col justify-center gap-2">
                            <p className="text-xs font-medium text-muted-foreground">رقم العائلة</p>
                            <p dir="ltr" className="font-numeral text-2xl leading-none text-foreground text-right">
                                {family.family_book_number ?? '—'}
                            </p>
                        </div>
                        <div className="p-5 flex flex-col justify-center gap-2">
                            <p className="text-xs font-medium text-muted-foreground">المنطقة</p>
                            <p className="text-base font-semibold text-foreground truncate">
                                {family.area ?? '—'}
                            </p>
                        </div>
                        <div className="p-5 border-r border-border/70 flex flex-col justify-center gap-2">
                            <p className="text-xs font-medium text-muted-foreground">العنوان</p>
                            <p className="text-base font-semibold text-foreground truncate">
                                {family.address ?? '—'}
                            </p>
                        </div>
                    </div>

                    {/* Left (RTL second): Active Identity Specs style — InfoCard */}
                    <div className="lg:col-span-6 flex">
                        <InfoCard
                            className="w-full h-full flex flex-col justify-center"
                            title="بيانات الأسرة والتواصل"
                            items={[
                                {
                                    label: 'نوع اليتم',
                                    value: family.orphan_type === 'both_parents_deceased' ? 'يتيم الأبوين' : 'يتيم الأب',
                                },
                                { label: 'الأب المتوفى', value: family.deceased_father_name ?? '—' },
                                {
                                    label: 'تاريخ وفاة الأب',
                                    value: <span className="font-numeral" dir="ltr">{family.father_death_date ?? '—'}</span>,
                                },
                                { label: 'الأم', value: family.mother_name ?? '—' },
                                { label: 'حالة الأم', value: family.mother_status ?? '—' },
                                {
                                    label: 'الهاتف الأساسي',
                                    value: <span className="font-numeral" dir="ltr">{family.primary_phone ?? '—'}</span>,
                                },
                                {
                                    label: 'الهاتف البديل',
                                    value: <span className="font-numeral" dir="ltr">{family.secondary_phone ?? '—'}</span>,
                                },
                            ]}
                        />
                    </div>
                </div>

                {canViewNotes && (
                    <Card className="theme-card p-5 space-y-2">
                        <p className="text-xs font-bold text-muted-foreground tracking-wide">
                            ملاحظات الأسرة (خاصة)
                        </p>
                        <p className="text-sm text-foreground leading-relaxed whitespace-pre-line">
                            {family.notes ?? 'لا توجد ملاحظات مسجّلة لهذه الأسرة.'}
                        </p>
                    </Card>
                )}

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
                        <FormField label="الرقم الوطني" error={orphanForm.errors.national_id}>
                            <Input value={orphanForm.data.national_id} onChange={(e) => orphanForm.setData('national_id', e.target.value)} dir="ltr" />
                        </FormField>
                        <FormField label="ترتيب الولادة" error={orphanForm.errors.birth_order}>
                            <Input type="number" min={1} max={255} value={orphanForm.data.birth_order} onChange={(e) => orphanForm.setData('birth_order', e.target.value)} />
                        </FormField>
                        <FormField label="الرقم التسلسلي السابق" error={orphanForm.errors.legacy_serial}>
                            <Input type="number" min={1} value={orphanForm.data.legacy_serial} onChange={(e) => orphanForm.setData('legacy_serial', e.target.value)} />
                        </FormField>
                    </div>
                    <Checkbox
                        checked={orphanForm.data.is_foreign}
                        onChange={(checked) => orphanForm.setData('is_foreign', checked)}
                        label="غير مواطن (أجنبي)"
                    />
                    <FormField label="ملاحظات" error={orphanForm.errors.notes}>
                        <Textarea value={orphanForm.data.notes} onChange={(e) => orphanForm.setData('notes', e.target.value)} rows={2} />
                    </FormField>
                    <FormField label="ملاحظات استثنائية" error={orphanForm.errors.exception_notes}>
                        <Textarea value={orphanForm.data.exception_notes} onChange={(e) => orphanForm.setData('exception_notes', e.target.value)} rows={2} />
                    </FormField>

                    {canCreateGuardian && (
                        <div className="pt-4 border-t border-border space-y-3">
                            <p className="text-xs font-bold text-foreground">
                                مسؤول الصرف (اختياري)
                            </p>
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <FormField label="اسم المسؤول">
                                    <Input
                                        value={orphanForm.data.guardian_full_name}
                                        onChange={(e) => orphanForm.setData('guardian_full_name', e.target.value)}
                                    />
                                </FormField>
                                <FormField label="صلة القرابة">
                                    <Select
                                        value={orphanForm.data.guardian_relationship}
                                        onChange={(e) => orphanForm.setData('guardian_relationship', e.target.value)}
                                        options={[
                                            { value: 'mother', label: 'الأم' },
                                            { value: 'grandmother', label: 'الجدة' },
                                            { value: 'grandfather', label: 'الجد' },
                                            { value: 'uncle', label: 'العم / الخال' },
                                            { value: 'aunt', label: 'العمة / الخالة' },
                                            { value: 'brother', label: 'الأخ' },
                                            { value: 'sister', label: 'الأخت' },
                                            { value: 'other', label: 'أخرى' },
                                        ]}
                                    />
                                </FormField>
                                <FormField label="رقم هاتف المسؤول">
                                    <Input
                                        value={orphanForm.data.guardian_phone}
                                        onChange={(e) => orphanForm.setData('guardian_phone', e.target.value)}
                                        dir="ltr"
                                    />
                                </FormField>
                                <FormField label="الرقم الوطني للمسؤول">
                                    <Input
                                        value={orphanForm.data.guardian_national_id}
                                        onChange={(e) => orphanForm.setData('guardian_national_id', e.target.value)}
                                        dir="ltr"
                                    />
                                </FormField>
                            </div>
                        </div>
                    )}
                </form>
            </Dialog>

            <Dialog
                open={editingOrphan !== null}
                onClose={() => setEditingOrphan(null)}
                title={editingOrphan ? `تعديل بيانات: ${editingOrphan.full_name}` : 'تعديل بيانات اليتيم'}
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setEditingOrphan(null)}>إلغاء</Button>
                        <Button type="submit" form="quick-edit-orphan-form" variant="primary" disabled={editOrphanForm.processing}>حفظ</Button>
                    </div>
                }
            >
                <form id="quick-edit-orphan-form" onSubmit={handleUpdateOrphan} className="space-y-4">
                    <FormField label="الاسم الكامل" required error={editOrphanForm.errors.full_name}>
                        <Input value={editOrphanForm.data.full_name} onChange={(e) => editOrphanForm.setData('full_name', e.target.value)} />
                    </FormField>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <FormField label="الجنس" required error={editOrphanForm.errors.gender}>
                            <Select
                                value={editOrphanForm.data.gender}
                                onChange={(e) => editOrphanForm.setData('gender', e.target.value as 'male' | 'female')}
                                options={[
                                    { value: 'male', label: 'ذكر' },
                                    { value: 'female', label: 'أنثى' },
                                ]}
                            />
                        </FormField>
                        <FormField label="تاريخ الميلاد" required error={editOrphanForm.errors.birth_date}>
                            <Input type="date" value={editOrphanForm.data.birth_date} onChange={(e) => editOrphanForm.setData('birth_date', e.target.value)} />
                        </FormField>
                        <FormField label="تاريخ بدء الاستفادة" required error={editOrphanForm.errors.benefit_start_date}>
                            <Input type="date" value={editOrphanForm.data.benefit_start_date} onChange={(e) => editOrphanForm.setData('benefit_start_date', e.target.value)} />
                        </FormField>
                        <FormField label="الرقم الوطني" error={editOrphanForm.errors.national_id}>
                            <Input value={editOrphanForm.data.national_id} onChange={(e) => editOrphanForm.setData('national_id', e.target.value)} dir="ltr" />
                        </FormField>
                        <FormField label="ترتيب الولادة" error={editOrphanForm.errors.birth_order}>
                            <Input type="number" min={1} max={255} value={editOrphanForm.data.birth_order} onChange={(e) => editOrphanForm.setData('birth_order', e.target.value)} />
                        </FormField>
                        <FormField label="الرقم التسلسلي السابق" error={editOrphanForm.errors.legacy_serial}>
                            <Input type="number" min={1} value={editOrphanForm.data.legacy_serial} onChange={(e) => editOrphanForm.setData('legacy_serial', e.target.value)} />
                        </FormField>
                        {editingOrphan?.benefit_status !== 'terminated' && (
                            <FormField label="حالة الاستفادة" error={editOrphanForm.errors.benefit_status} className="sm:col-span-2">
                                <Select
                                    value={editOrphanForm.data.benefit_status}
                                    onChange={(e) => editOrphanForm.setData('benefit_status', e.target.value as 'active' | 'paused')}
                                    options={[
                                        { value: 'active', label: 'نشط' },
                                        { value: 'paused', label: 'موقوف' },
                                    ]}
                                />
                            </FormField>
                        )}
                    </div>
                    <Checkbox
                        checked={editOrphanForm.data.is_foreign}
                        onChange={(checked) => editOrphanForm.setData('is_foreign', checked)}
                        label="غير مواطن (أجنبي)"
                    />
                    <FormField label="ملاحظات" error={editOrphanForm.errors.notes}>
                        <Textarea value={editOrphanForm.data.notes} onChange={(e) => editOrphanForm.setData('notes', e.target.value)} rows={2} />
                    </FormField>
                    <FormField label="ملاحظات استثنائية" error={editOrphanForm.errors.exception_notes}>
                        <Textarea value={editOrphanForm.data.exception_notes} onChange={(e) => editOrphanForm.setData('exception_notes', e.target.value)} rows={2} />
                    </FormField>
                </form>
            </Dialog>
        </AppShell>
    );
}

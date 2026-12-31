import { useState, type FormEvent } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Eye, Plus, Search, Trash2 } from 'lucide-react';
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
    Pagination,
    Select,
    StatusBadge,
    Textarea,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import type { SharedPageProps } from '@/types';
import type { FamilyListItem, Paginated } from '@/types/families-orphans';

interface ChildDraft {
    full_name: string;
    gender: 'male' | 'female';
    birth_date: string;
    orphan_type: 'father_deceased' | 'both_parents_deceased';
    is_foreign: boolean;
    birth_order: string;
    benefit_start_date: string;
}

interface FamiliesIndexProps {
    families: Paginated<FamilyListItem>;
    filters: {
        search: string;
        status: string;
    };
}

function emptyChild(): ChildDraft {
    return {
        full_name: '',
        gender: 'male',
        birth_date: '',
        orphan_type: 'father_deceased',
        is_foreign: false,
        birth_order: '',
        benefit_start_date: new Date().toISOString().slice(0, 10),
    };
}

export default function FamiliesIndex({ families, filters }: FamiliesIndexProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const permissions = auth.user?.permissions ?? [];
    const roleCode = auth.user?.role?.code ?? '';
    const canCreate = permissions.includes('*') || permissions.includes('families.create');
    const canSetNotes = roleCode === 'system_admin' || roleCode === 'orphan_registrar';

    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [dialogOpen, setDialogOpen] = useState(false);

    const form = useForm({
        family_name: '',
        family_book_number: '',
        deceased_father_name: '',
        mother_name: '',
        members_count: '',
        primary_phone: '',
        area: '',
        address: '',
        notes: '',
        children: [] as ChildDraft[],
    });

    const handleSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get('/families', { search, status }, { preserveState: true, replace: true });
    };

    const addChild = () => {
        form.setData('children', [...form.data.children, emptyChild()]);
    };

    const updateChild = <K extends keyof ChildDraft>(index: number, key: K, value: ChildDraft[K]) => {
        const next = form.data.children.map((child, idx) =>
            idx === index ? { ...child, [key]: value } : child,
        );
        form.setData('children', next);
    };

    const removeChild = (index: number) => {
        form.setData('children', form.data.children.filter((_, idx) => idx !== index));
    };

    const openCreate = () => {
        form.reset();
        form.clearErrors();
        setDialogOpen(true);
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        form.transform((data) => {
            const payload: Record<string, unknown> = {
                family_name: data.family_name,
                family_book_number: data.family_book_number || null,
                deceased_father_name: data.deceased_father_name || null,
                mother_name: data.mother_name || null,
                members_count: data.members_count ? Number(data.members_count) : null,
                primary_phone: data.primary_phone || null,
                area: data.area || null,
                address: data.address || null,
                children: data.children.map((child) => ({
                    full_name: child.full_name,
                    gender: child.gender,
                    birth_date: child.birth_date,
                    orphan_type: child.orphan_type,
                    is_foreign: child.is_foreign,
                    birth_order: child.birth_order ? Number(child.birth_order) : null,
                    benefit_start_date: child.benefit_start_date,
                })),
            };
            if (canSetNotes) {
                payload.notes = data.notes || null;
            }
            return payload;
        });

        form.post('/families', {
            preserveScroll: true,
            onSuccess: () => setDialogOpen(false),
        });
    };

    const columns: Column<FamilyListItem>[] = [
        { key: 'code', header: 'الرمز', render: (row) => <span className="font-numeral font-bold" dir="ltr">{row.family_code}</span> },
        { key: 'family_name', header: 'الأسرة', render: (row) => (
            <div className="space-y-0.5">
                <p className="font-bold text-foreground">{row.family_name}</p>
                {row.family_book_number && (
                    <p className="text-[11px] text-muted-foreground font-numeral" dir="ltr">{row.family_book_number}</p>
                )}
            </div>
        ) },
        { key: 'father', header: 'الأب المتوفى', render: (row) => row.deceased_father_name ?? '—' },
        { key: 'phone', header: 'الهاتف', render: (row) => <span className="font-numeral" dir="ltr">{row.primary_phone ?? '—'}</span> },
        { key: 'area', header: 'المنطقة', render: (row) => row.area ?? '—' },
        { key: 'orphans_count', header: 'الأيتام', render: (row) => <span className="font-numeral">{row.orphans_count}</span> },
        { key: 'status', header: 'الحالة', render: (row) => (
            <StatusBadge
                tone={row.status === 'active' ? 'active' : 'warning'}
                label={row.status === 'active' ? 'نشطة' : 'منتهية الاستفادة'}
            />
        ) },
        { key: 'actions', header: 'إجراءات', render: (row) => (
            <Button type="button" variant="outline" size="sm" onClick={() => router.visit(`/families/${row.id}`)}>
                <Eye className="h-3.5 w-3.5" />
                عرض
            </Button>
        ) },
    ];

    return (
        <AppShell title="الأسر" activeNavId="families">
            <Head title="الأسر" />
            <PageHeader
                title="إدارة الأسر"
                subtitle="سجل الأسر والأبناء المستقلين مع البحث المتعدد."
                breadcrumb="الرئيسية / الأسر"
                action={canCreate ? (
                    <Button type="button" variant="primary" onClick={openCreate}>
                        <Plus className="h-4 w-4" />
                        أسرة جديدة
                    </Button>
                ) : undefined}
            />

            <Card className="theme-card p-5 space-y-5">
                <form onSubmit={handleSearch} className="grid grid-cols-1 sm:grid-cols-4 gap-3 items-center">
                    <div className="relative sm:col-span-2">
                        <Search className="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="بحث بالاسم، الأب المتوفى، رقم العائلة، الهاتف، المنطقة..."
                            className="ps-9"
                        />
                    </div>
                    <Select
                        value={status}
                        onChange={(e) => setStatus(e.target.value)}
                        options={[
                            { value: '', label: 'جميع الحالات' },
                            { value: 'active', label: 'نشطة' },
                            { value: 'benefit_ended', label: 'منتهية الاستفادة' },
                        ]}
                    />
                    <Button type="submit" variant="secondary">بحث</Button>
                </form>

                {families.data.length === 0 ? (
                    <EmptyState
                        title="لا توجد أسر مطابقة"
                        description="جرّب تعديل معايير البحث أو سجّل أسرة جديدة."
                    />
                ) : (
                    <>
                        <DataTable columns={columns} data={families.data} rowKey={(row) => String(row.id)} />
                        <Pagination
                            page={families.current_page}
                            totalPages={families.last_page}
                            totalItems={families.total}
                            onPageChange={(page) => router.get('/families', { search, status, page }, { preserveState: true })}
                        />
                    </>
                )}
            </Card>

            <Dialog
                open={dialogOpen}
                onClose={() => setDialogOpen(false)}
                title="تسجيل أسرة جديدة"
                className="max-w-3xl"
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setDialogOpen(false)}>إلغاء</Button>
                        <Button type="submit" form="create-family-form" variant="primary" disabled={form.processing}>
                            {form.processing ? 'جارٍ الحفظ...' : 'حفظ الأسرة'}
                        </Button>
                    </div>
                }
            >
                <form id="create-family-form" onSubmit={handleSubmit} className="space-y-5 max-h-[70vh] overflow-y-auto px-1">
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <FormField label="اسم الأسرة" htmlFor="family-name" required error={form.errors.family_name}>
                            <Input id="family-name" value={form.data.family_name} onChange={(e) => form.setData('family_name', e.target.value)} />
                        </FormField>
                        <FormField label="رقم العائلة (الكتيّب)" htmlFor="family-book" error={form.errors.family_book_number}>
                            <Input id="family-book" value={form.data.family_book_number} onChange={(e) => form.setData('family_book_number', e.target.value)} />
                        </FormField>
                        <FormField label="اسم الأب المتوفى" htmlFor="father-name" error={form.errors.deceased_father_name}>
                            <Input id="father-name" value={form.data.deceased_father_name} onChange={(e) => form.setData('deceased_father_name', e.target.value)} />
                        </FormField>
                        <FormField label="اسم الأم" htmlFor="mother-name" error={form.errors.mother_name}>
                            <Input id="mother-name" value={form.data.mother_name} onChange={(e) => form.setData('mother_name', e.target.value)} />
                        </FormField>
                        <FormField label="الهاتف الأساسي" htmlFor="primary-phone" error={form.errors.primary_phone}>
                            <Input id="primary-phone" value={form.data.primary_phone} onChange={(e) => form.setData('primary_phone', e.target.value)} />
                        </FormField>
                        <FormField label="المنطقة" htmlFor="area" error={form.errors.area}>
                            <Input id="area" value={form.data.area} onChange={(e) => form.setData('area', e.target.value)} />
                        </FormField>
                        <FormField label="عدد أفراد الأسرة" htmlFor="members-count" error={form.errors.members_count}>
                            <Input id="members-count" type="number" min={1} value={form.data.members_count} onChange={(e) => form.setData('members_count', e.target.value)} />
                        </FormField>
                        <FormField label="العنوان" htmlFor="address" error={form.errors.address}>
                            <Input id="address" value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} />
                        </FormField>
                    </div>

                    {canSetNotes && (
                        <FormField label="ملاحظات الأسرة (خاصة)" htmlFor="family-notes" error={form.errors.notes}>
                            <Textarea id="family-notes" value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} rows={2} />
                        </FormField>
                    )}

                    <div className="pt-3 border-t border-border space-y-3">
                        <div className="flex items-center justify-between">
                            <p className="text-sm font-bold text-foreground">الأبناء (الأيتام)</p>
                            <Button type="button" variant="outline" size="sm" onClick={addChild}>
                                <Plus className="h-3.5 w-3.5" />
                                إضافة يتيم
                            </Button>
                        </div>

                        {form.data.children.map((child, index) => (
                            <div key={index} className="p-4 border border-border bg-card/40 space-y-3">
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-bold text-muted-foreground font-numeral">#{index + 1}</span>
                                    <Button type="button" variant="ghost" size="sm" onClick={() => removeChild(index)}>
                                        <Trash2 className="h-3.5 w-3.5" />
                                        إزالة
                                    </Button>
                                </div>
                                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                    <FormField label="الاسم الكامل" required>
                                        <Input value={child.full_name} onChange={(e) => updateChild(index, 'full_name', e.target.value)} />
                                    </FormField>
                                    <FormField label="الجنس" required>
                                        <Select
                                            value={child.gender}
                                            onChange={(e) => updateChild(index, 'gender', e.target.value as 'male' | 'female')}
                                            options={[
                                                { value: 'male', label: 'ذكر' },
                                                { value: 'female', label: 'أنثى' },
                                            ]}
                                        />
                                    </FormField>
                                    <FormField label="تاريخ الميلاد" required>
                                        <Input type="date" value={child.birth_date} onChange={(e) => updateChild(index, 'birth_date', e.target.value)} />
                                    </FormField>
                                    <FormField label="نوع اليتم">
                                        <Select
                                            value={child.orphan_type}
                                            onChange={(e) => updateChild(index, 'orphan_type', e.target.value as 'father_deceased' | 'both_parents_deceased')}
                                            options={[
                                                { value: 'father_deceased', label: 'يتيم الأب' },
                                                { value: 'both_parents_deceased', label: 'يتيم الأبوين' },
                                            ]}
                                        />
                                    </FormField>
                                    <FormField label="تاريخ بدء الاستفادة" required>
                                        <Input type="date" value={child.benefit_start_date} onChange={(e) => updateChild(index, 'benefit_start_date', e.target.value)} />
                                    </FormField>
                                    <FormField label="ترتيب الولادة">
                                        <Input type="number" min={1} value={child.birth_order} onChange={(e) => updateChild(index, 'birth_order', e.target.value)} />
                                    </FormField>
                                </div>
                                <Checkbox
                                    checked={child.is_foreign}
                                    onChange={(checked) => updateChild(index, 'is_foreign', checked)}
                                    label="غير مواطن (أجنبي)"
                                />
                            </div>
                        ))}
                    </div>
                </form>
            </Dialog>
        </AppShell>
    );
}

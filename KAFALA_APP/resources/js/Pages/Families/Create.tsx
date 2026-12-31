import { type FormEvent } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { ArrowRight, Plus, Trash2 } from 'lucide-react';
import {
    Button,
    Card,
    Checkbox,
    DatePicker,
    FormField,
    Input,
    PageHeader,
    Textarea,
    cn,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';

interface ChildDraft {
    full_name: string;
    gender: 'male' | 'female';
    birth_date: string;
    is_foreign: boolean;
    birth_order: string;
    benefit_start_date: string;
}

interface FamilyCreateProps {
    canSetNotes: boolean;
}

function emptyChild(): ChildDraft {
    return {
        full_name: '',
        gender: 'male',
        birth_date: '',
        is_foreign: false,
        birth_order: '',
        benefit_start_date: new Date().toISOString().slice(0, 10),
    };
}

export default function FamilyCreate({ canSetNotes }: FamilyCreateProps) {
    const form = useForm({
        family_name: '',
        family_book_number: '',
        deceased_father_name: '',
        father_death_date: '',
        mother_name: '',
        mother_status: '',
        orphan_type: 'father_deceased' as 'father_deceased' | 'both_parents_deceased',
        members_count: '',
        primary_phone: '',
        secondary_phone: '',
        area: '',
        address: '',
        notes: '',
        children: [] as ChildDraft[],
    });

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

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        form.transform((data) => {
            const payload: Record<string, unknown> = {
                family_name: data.family_name,
                family_book_number: data.family_book_number || null,
                deceased_father_name: data.deceased_father_name || null,
                father_death_date: data.father_death_date || null,
                mother_name: data.mother_name || null,
                mother_status: data.mother_status || null,
                orphan_type: data.orphan_type,
                members_count: data.members_count ? Number(data.members_count) : null,
                primary_phone: data.primary_phone || null,
                secondary_phone: data.secondary_phone || null,
                area: data.area || null,
                address: data.address || null,
                children: data.children.map((child) => ({
                    full_name: child.full_name,
                    gender: child.gender,
                    birth_date: child.birth_date,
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

        form.post('/families');
    };

    const getError = (key: string): string | undefined =>
        (form.errors as Record<string, string | undefined>)[key];

    return (
        <AppShell title="تسجيل أسرة جديدة" activeNavId="families">
            <Head title="تسجيل أسرة جديدة" />
            <PageHeader
                title="تسجيل أسرة جديدة"
                subtitle="أدخل البيانات الأساسية للأسرة ويمكنك استكمال البيانات الاختيارية أو إضافة الأبناء لاحقاً."
                breadcrumb="الرئيسية / الأسر / أسرة جديدة"
                action={
                    <Button type="button" variant="outline" size="md" onClick={() => router.visit('/families')}>
                        <ArrowRight className="h-4 w-4" />
                        العودة إلى الأسر
                    </Button>
                }
            />

            <form onSubmit={handleSubmit} className="space-y-6">
                {/* Section 1: Core family info */}
                <Card className="theme-card p-6 space-y-5">
                    <div className="pb-3 border-b border-border">
                        <h2 className="text-base font-bold text-foreground">البيانات الأساسية للأسرة</h2>
                        <p className="text-xs text-muted-foreground mt-0.5">
                            يُنشأ رمز الأسرة تلقائياً عند الحفظ ولا يمكن تغييره لاحقاً.
                        </p>
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                        <FormField label="اسم الأسرة" htmlFor="family-name" required error={form.errors.family_name}>
                            <Input id="family-name" value={form.data.family_name} onChange={(e) => form.setData('family_name', e.target.value)} />
                        </FormField>
                        <FormField label="رقم العائلة (الكتيّب)" htmlFor="family-book" error={form.errors.family_book_number}>
                            <Input id="family-book" value={form.data.family_book_number} onChange={(e) => form.setData('family_book_number', e.target.value)} />
                        </FormField>
                        <FormField label="عدد أفراد الأسرة" htmlFor="members-count" error={form.errors.members_count}>
                            <Input id="members-count" type="number" min={1} className="font-numeral" value={form.data.members_count} onChange={(e) => form.setData('members_count', e.target.value)} />
                        </FormField>
                        <FormField label="اسم الأب المتوفى" htmlFor="father-name" error={form.errors.deceased_father_name} className="lg:col-span-2">
                            <Input id="father-name" value={form.data.deceased_father_name} onChange={(e) => form.setData('deceased_father_name', e.target.value)} />
                        </FormField>
                        <FormField label="تاريخ وفاة الأب" htmlFor="father-death" error={form.errors.father_death_date}>
                            <DatePicker
                                id="father-death"
                                value={form.data.father_death_date}
                                onChange={(val) => form.setData('father_death_date', val)}
                                error={Boolean(form.errors.father_death_date)}
                            />
                        </FormField>
                        <FormField label="اسم الأم" htmlFor="mother-name" error={form.errors.mother_name}>
                            <Input id="mother-name" value={form.data.mother_name} onChange={(e) => form.setData('mother_name', e.target.value)} />
                        </FormField>
                        <FormField label="حالة الأم" htmlFor="mother-status" error={form.errors.mother_status}>
                            <Input id="mother-status" value={form.data.mother_status} onChange={(e) => form.setData('mother_status', e.target.value)} placeholder="أرملة / ..." />
                        </FormField>
                        <FormField label="نوع اليتم (يُطبَّق على الأبناء)" required error={form.errors.orphan_type}>
                            <div className="grid grid-cols-2 gap-2" role="group" aria-label="نوع اليتم">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="md"
                                    aria-pressed={form.data.orphan_type === 'father_deceased'}
                                    onClick={() => form.setData('orphan_type', 'father_deceased')}
                                    className={cn(
                                        'w-full',
                                        form.data.orphan_type === 'father_deceased'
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
                                    aria-pressed={form.data.orphan_type === 'both_parents_deceased'}
                                    onClick={() => form.setData('orphan_type', 'both_parents_deceased')}
                                    className={cn(
                                        'w-full',
                                        form.data.orphan_type === 'both_parents_deceased'
                                            ? 'bg-primary/20 text-primary-subtle-foreground border-primary/60 hover:bg-primary/25 hover:border-primary/70 hover:text-primary-subtle-foreground'
                                            : 'bg-card/40 text-muted-foreground border-border hover:border-[hsl(var(--primary-border))] hover:text-foreground hover:bg-card/60',
                                    )}
                                >
                                    يتيم الأبوين
                                </Button>
                            </div>
                        </FormField>
                        <FormField label="الهاتف الأساسي" htmlFor="primary-phone" error={form.errors.primary_phone}>
                            <Input id="primary-phone" className="font-numeral" value={form.data.primary_phone} onChange={(e) => form.setData('primary_phone', e.target.value)} />
                        </FormField>
                        <FormField label="الهاتف البديل" htmlFor="secondary-phone" error={form.errors.secondary_phone}>
                            <Input id="secondary-phone" className="font-numeral" value={form.data.secondary_phone} onChange={(e) => form.setData('secondary_phone', e.target.value)} />
                        </FormField>
                        <FormField label="المنطقة" htmlFor="area" error={form.errors.area}>
                            <Input id="area" value={form.data.area} onChange={(e) => form.setData('area', e.target.value)} />
                        </FormField>
                        <FormField label="العنوان التفصيلي" htmlFor="address" error={form.errors.address} className="md:col-span-1 lg:col-span-3">
                            <Input id="address" value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} />
                        </FormField>
                    </div>
                </Card>

                {/* Section 2: Restricted social notes */}
                {canSetNotes && (
                    <Card className="theme-card p-6 space-y-4">
                        <div className="pb-3 border-b border-border">
                            <h2 className="text-base font-bold text-foreground">ملاحظات الأسرة (خاصة)</h2>
                            <p className="text-xs text-muted-foreground mt-0.5">
                                مرئية فقط للأدوار المخوّلة بإدارة ملفات الأسر والأيتام.
                            </p>
                        </div>
                        <FormField label="الملاحظات" htmlFor="family-notes" error={form.errors.notes}>
                            <Textarea
                                id="family-notes"
                                value={form.data.notes}
                                onChange={(e) => form.setData('notes', e.target.value)}
                                rows={3}
                            />
                        </FormField>
                    </Card>
                )}

                {/* Section 3: Optional multi-child registration */}
                <Card className="theme-card p-6 space-y-5">
                    <div className="pb-3 border-b border-border">
                        <h2 className="text-base font-bold text-foreground">الأبناء (الأيتام)</h2>
                        <p className="text-xs text-muted-foreground mt-0.5">
                            اختياري — يمكنك إضافة الأيتام الآن أو من صفحة تفاصيل الأسرة لاحقاً.
                        </p>
                    </div>

                    {form.data.children.length === 0 ? (
                        <p className="text-sm text-muted-foreground py-4 text-center">
                            لم تتم إضافة أي يتيم بعد. اضغط على «إضافة يتيم» بالأسفل عند الحاجة.
                        </p>
                    ) : (
                        <div className="space-y-4">
                            {form.data.children.map((child, index) => (
                                <div key={index} className="p-5 border border-border bg-card/30 space-y-5">
                                    <div className="flex items-center justify-between gap-3 pb-3 border-b border-border">
                                        <span className="text-sm font-bold text-foreground font-numeral">
                                            اليتيم #{index + 1}
                                        </span>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() => removeChild(index)}
                                            className="border-[hsl(var(--destructive-border))] bg-destructive-subtle/60 text-destructive-subtle-foreground hover:bg-destructive-subtle hover:border-destructive/50 hover:text-destructive-subtle-foreground"
                                        >
                                            <Trash2 className="h-3.5 w-3.5" />
                                            إزالة اليتيم
                                        </Button>
                                    </div>

                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-5">
                                        <FormField
                                            label="الاسم الكامل"
                                            required
                                            error={getError(`children.${index}.full_name`)}
                                        >
                                            <Input
                                                value={child.full_name}
                                                onChange={(e) => updateChild(index, 'full_name', e.target.value)}
                                            />
                                        </FormField>

                                        <FormField
                                            label="تاريخ الميلاد"
                                            required
                                            error={getError(`children.${index}.birth_date`)}
                                        >
                                            <DatePicker
                                                value={child.birth_date}
                                                onChange={(val) => updateChild(index, 'birth_date', val)}
                                                error={Boolean(getError(`children.${index}.birth_date`))}
                                            />
                                        </FormField>

                                        <FormField
                                            label="الجنس"
                                            required
                                            error={getError(`children.${index}.gender`)}
                                        >
                                            <div className="grid grid-cols-2 gap-2" role="group" aria-label="الجنس">
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="md"
                                                    aria-pressed={child.gender === 'male'}
                                                    onClick={() => updateChild(index, 'gender', 'male')}
                                                    className={cn(
                                                        'w-full',
                                                        child.gender === 'male'
                                                            ? 'bg-primary/20 text-primary-subtle-foreground border-primary/60 hover:bg-primary/25 hover:border-primary/70 hover:text-primary-subtle-foreground'
                                                            : 'bg-card/40 text-muted-foreground border-border hover:border-[hsl(var(--primary-border))] hover:text-foreground hover:bg-card/60',
                                                    )}
                                                >
                                                    ذكر
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="md"
                                                    aria-pressed={child.gender === 'female'}
                                                    onClick={() => updateChild(index, 'gender', 'female')}
                                                    className={cn(
                                                        'w-full',
                                                        child.gender === 'female'
                                                            ? 'bg-primary/20 text-primary-subtle-foreground border-primary/60 hover:bg-primary/25 hover:border-primary/70 hover:text-primary-subtle-foreground'
                                                            : 'bg-card/40 text-muted-foreground border-border hover:border-[hsl(var(--primary-border))] hover:text-foreground hover:bg-card/60',
                                                    )}
                                                >
                                                    أنثى
                                                </Button>
                                            </div>
                                        </FormField>

                                        <FormField
                                            label="تاريخ بدء الاستفادة"
                                            required
                                            error={getError(`children.${index}.benefit_start_date`)}
                                        >
                                            <DatePicker
                                                value={child.benefit_start_date}
                                                onChange={(val) => updateChild(index, 'benefit_start_date', val)}
                                                error={Boolean(getError(`children.${index}.benefit_start_date`))}
                                            />
                                        </FormField>

                                        <FormField
                                            label="ترتيب الولادة"
                                            error={getError(`children.${index}.birth_order`)}
                                        >
                                            <Input
                                                type="number"
                                                min={1}
                                                className="font-numeral"
                                                value={child.birth_order}
                                                onChange={(e) => updateChild(index, 'birth_order', e.target.value)}
                                            />
                                        </FormField>

                                        <div className="flex items-end pb-2">
                                            <Checkbox
                                                checked={child.is_foreign}
                                                onChange={(checked) => updateChild(index, 'is_foreign', checked)}
                                                label="غير مواطن (أجنبي)"
                                            />
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}

                    <div className="pt-4 border-t border-border flex items-center justify-center sm:justify-start">
                        <Button type="button" variant="outline" size="md" onClick={addChild}>
                            <Plus className="h-4 w-4" />
                            {form.data.children.length === 0 ? 'إضافة يتيم' : 'إضافة يتيم آخر'}
                        </Button>
                    </div>
                </Card>

                {/* Form actions */}
                <div className="pt-5 border-t border-border grid grid-cols-1 sm:grid-cols-2 gap-3 sm:max-w-md sm:ms-auto">
                    <Button type="button" variant="outline" size="lg" className="w-full" onClick={() => router.visit('/families')}>
                        إلغاء
                    </Button>
                    <Button type="submit" variant="primary" size="lg" className="w-full" disabled={form.processing}>
                        {form.processing ? 'جارٍ الحفظ...' : 'حفظ الأسرة'}
                    </Button>
                </div>
            </form>
        </AppShell>
    );
}

import { useMemo, useState, type FormEvent } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Pause, Play, Plus, Search, Square } from 'lucide-react';
import {
    Button,
    Card,
    Checkbox,
    DataTable,
    DatePicker,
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
import type { Paginated } from '@/types/families-orphans';
import type { SponsorshipListItem, SponsorshipOptions, SponsorshipType } from '@/types/sponsorships';

interface SponsorshipsIndexProps {
    sponsorships: Paginated<SponsorshipListItem>;
    options: SponsorshipOptions;
    filters: {
        search: string;
        status: string;
        sponsorship_type: string;
    };
}

export default function SponsorshipsIndex({ sponsorships, options, filters }: SponsorshipsIndexProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const permissions = auth.user?.permissions ?? [];
    const hasPerm = (p: string) => permissions.includes('*') || permissions.includes(p);

    const canCreate = hasPerm('sponsorships.create');
    const canUpdate = hasPerm('sponsorships.update');
    const canOverride = hasPerm('sponsorships.override');
    const canViewOrphans = hasPerm('orphans.view');
    const canViewSponsors = hasPerm('sponsors.view');

    const [search, setSearch] = useState(filters.search ?? '');
    const [statusFilter, setStatusFilter] = useState(filters.status ?? '');
    const [typeFilter, setTypeFilter] = useState(filters.sponsorship_type ?? '');

    const [createOpen, setCreateOpen] = useState(false);
    const [pauseTarget, setPauseTarget] = useState<SponsorshipListItem | null>(null);
    const [endTarget, setEndTarget] = useState<SponsorshipListItem | null>(null);

    const createForm = useForm({
        orphan_id: options.orphans[0] ? String(options.orphans[0].id) : '',
        sponsor_id: options.sponsors[0] ? String(options.sponsors[0].id) : '',
        age_bracket_id: options.ageBrackets[0] ? String(options.ageBrackets[0].id) : '',
        sponsorship_rate_id: '',
        sponsorship_type: 'private' as SponsorshipType,
        duration_label: '',
        start_date: new Date().toISOString().slice(0, 10),
        end_date: '',
        override_overlap: false,
        notes: '',
    });

    const pauseForm = useForm({ reason: '' });
    const endForm = useForm({
        end_date: new Date().toISOString().slice(0, 10),
        end_reason: '',
    });

    const availableRates = useMemo(() => {
        const bracketId = Number(createForm.data.age_bracket_id);
        return options.approvedRates.filter((r) => r.age_bracket_id === bracketId);
    }, [options.approvedRates, createForm.data.age_bracket_id]);

    const handleSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/sponsorships',
            { search, status: statusFilter, sponsorship_type: typeFilter },
            { preserveState: true, replace: true },
        );
    };

    const handleCreate = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        createForm.transform((data) => ({
            orphan_id: Number(data.orphan_id),
            sponsor_id: Number(data.sponsor_id),
            age_bracket_id: Number(data.age_bracket_id),
            sponsorship_rate_id: Number(data.sponsorship_rate_id),
            sponsorship_type: data.sponsorship_type,
            duration_label: data.duration_label || null,
            start_date: data.start_date,
            end_date: data.end_date || null,
            ...(canOverride && data.override_overlap ? { override_overlap: true } : {}),
            notes: data.notes || null,
        }));

        createForm.post('/sponsorships', {
            preserveScroll: true,
            onSuccess: () => {
                setCreateOpen(false);
                createForm.reset();
            },
        });
    };

    const handlePause = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!pauseTarget) return;
        pauseForm.post(`/sponsorships/${pauseTarget.id}/pause`, {
            preserveScroll: true,
            onSuccess: () => {
                setPauseTarget(null);
                pauseForm.reset();
            },
        });
    };

    const handleResume = (row: SponsorshipListItem) => {
        router.post(`/sponsorships/${row.id}/resume`, {}, { preserveScroll: true });
    };

    const handleEnd = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!endTarget) return;
        endForm.post(`/sponsorships/${endTarget.id}/end`, {
            preserveScroll: true,
            onSuccess: () => {
                setEndTarget(null);
                endForm.reset();
            },
        });
    };

    const columns: Column<SponsorshipListItem>[] = [
        {
            key: 'orphan',
            header: 'اليتيم',
            render: (row) => (
                <div className="space-y-0.5">
                    {row.orphan && canViewOrphans ? (
                        <button
                            type="button"
                            onClick={() => router.visit(`/orphans/${row.orphan!.id}`)}
                            className="font-bold text-primary hover:underline cursor-pointer text-start"
                        >
                            {row.orphan.full_name}
                        </button>
                    ) : (
                        <p className="font-bold text-foreground">{row.orphan?.full_name ?? '—'}</p>
                    )}
                    <p className="text-[11px] text-muted-foreground font-numeral" dir="ltr">{row.orphan?.orphan_code ?? ''}</p>
                </div>
            ),
        },
        {
            key: 'sponsor',
            header: 'الكفيل',
            render: (row) => (
                <div className="space-y-0.5">
                    {row.sponsor && canViewSponsors ? (
                        <button
                            type="button"
                            onClick={() => router.visit(`/sponsors/${row.sponsor!.id}`)}
                            className="font-bold text-primary hover:underline cursor-pointer text-start"
                        >
                            {row.sponsor.full_name}
                        </button>
                    ) : (
                        <p className="font-bold text-foreground">{row.sponsor?.full_name ?? '—'}</p>
                    )}
                    <p className="text-[11px] text-muted-foreground font-numeral" dir="ltr">{row.sponsor?.sponsor_code ?? ''}</p>
                </div>
            ),
        },
        { key: 'type', header: 'النوع', render: (row) => (row.sponsorship_type === 'private' ? 'خاصة' : 'عامة') },
        { key: 'rate', header: 'القيمة', render: (row) => <span className="font-numeral font-bold" dir="ltr">{row.rate_total ?? '—'}</span> },
        {
            key: 'period',
            header: 'الفترة',
            render: (row) => (
                <span className="font-numeral text-xs" dir="ltr">
                    {row.start_date ?? '—'} → {row.end_date ?? 'مفتوح'}
                </span>
            ),
        },
        {
            key: 'status',
            header: 'الحالة',
            render: (row) => (
                <StatusBadge
                    tone={row.status === 'active' ? 'active' : row.status === 'paused' ? 'warning' : 'error'}
                    label={row.status === 'active' ? 'نشطة' : row.status === 'paused' ? 'موقوفة' : 'منتهية'}
                />
            ),
        },
        {
            key: 'actions',
            header: 'إجراءات',
            render: (row) => (
                <div className="flex flex-wrap gap-1.5">
                    {canUpdate && row.status === 'active' && (
                        <Button type="button" variant="outline" size="sm" onClick={() => setPauseTarget(row)}>
                            <Pause className="h-3.5 w-3.5" />
                            إيقاف
                        </Button>
                    )}
                    {canUpdate && row.status === 'paused' && (
                        <Button type="button" variant="outline" size="sm" onClick={() => handleResume(row)}>
                            <Play className="h-3.5 w-3.5" />
                            استئناف
                        </Button>
                    )}
                    {canUpdate && row.status !== 'ended' && (
                        <Button type="button" variant="destructive" size="sm" onClick={() => setEndTarget(row)}>
                            <Square className="h-3.5 w-3.5" />
                            إنهاء
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AppShell title="الكفالات" activeNavId="sponsorships">
            <Head title="الكفالات" />
            <PageHeader
                title="عقود الكفالة"
                subtitle="إدارة دورة حياة الكفالة مع حماية التداخل وحفظ التاريخ الكامل."
                breadcrumb="الرئيسية / الكفالات"
                action={
                    canCreate ? (
                        <Button type="button" variant="primary" onClick={() => setCreateOpen(true)}>
                            <Plus className="h-4 w-4" />
                            عقد كفالة جديد
                        </Button>
                    ) : undefined
                }
            />

            <Card className="theme-card p-5 space-y-5">
                <form onSubmit={handleSearch} className="grid grid-cols-1 sm:grid-cols-5 gap-3 items-center">
                    <div className="relative sm:col-span-2">
                        <Search className="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="بحث باسم أو رمز اليتيم أو الكفيل..."
                            className="ps-9"
                        />
                    </div>
                    <Select
                        value={statusFilter}
                        onChange={(e) => setStatusFilter(e.target.value)}
                        options={[
                            { value: '', label: 'جميع الحالات' },
                            { value: 'active', label: 'نشطة' },
                            { value: 'paused', label: 'موقوفة' },
                            { value: 'ended', label: 'منتهية' },
                        ]}
                    />
                    <Select
                        value={typeFilter}
                        onChange={(e) => setTypeFilter(e.target.value)}
                        options={[
                            { value: '', label: 'جميع الأنواع' },
                            { value: 'private', label: 'خاصة' },
                            { value: 'general', label: 'عامة' },
                        ]}
                    />
                    <Button type="submit" variant="secondary">بحث</Button>
                </form>

                {sponsorships.data.length === 0 ? (
                    <EmptyState title="لا توجد عقود كفالة" description="أنشئ عقد كفالة جديداً لربط يتيم بكفيل." />
                ) : (
                    <>
                        <DataTable columns={columns} data={sponsorships.data} rowKey={(row) => String(row.id)} />
                        <Pagination
                            page={sponsorships.current_page}
                            totalPages={sponsorships.last_page}
                            totalItems={sponsorships.total}
                            onPageChange={(page) =>
                                router.get(
                                    '/sponsorships',
                                    { search, status: statusFilter, sponsorship_type: typeFilter, page },
                                    { preserveState: true },
                                )
                            }
                        />
                    </>
                )}
            </Card>

            <Dialog
                open={createOpen}
                onClose={() => setCreateOpen(false)}
                title="إنشاء عقد كفالة جديد"
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>إلغاء</Button>
                        <Button type="submit" form="create-sponsorship-form" variant="primary" disabled={createForm.processing}>
                            {createForm.processing ? 'جارٍ الحفظ...' : 'حفظ العقد'}
                        </Button>
                    </div>
                }
            >
                <form id="create-sponsorship-form" onSubmit={handleCreate} className="space-y-4">
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <FormField label="اليتيم" required error={createForm.errors.orphan_id}>
                            <Select
                                value={createForm.data.orphan_id}
                                onChange={(e) => createForm.setData('orphan_id', e.target.value)}
                                options={options.orphans.map((o) => ({ value: String(o.id), label: `${o.full_name} (${o.orphan_code})` }))}
                            />
                        </FormField>
                        <FormField label="الكفيل" required error={createForm.errors.sponsor_id}>
                            <Select
                                value={createForm.data.sponsor_id}
                                onChange={(e) => createForm.setData('sponsor_id', e.target.value)}
                                options={options.sponsors.map((s) => ({ value: String(s.id), label: `${s.full_name} (${s.sponsor_code})` }))}
                            />
                        </FormField>
                        <FormField label="الفئة العمرية" required error={createForm.errors.age_bracket_id}>
                            <Select
                                value={createForm.data.age_bracket_id}
                                onChange={(e) => {
                                    createForm.setData('age_bracket_id', e.target.value);
                                    createForm.setData('sponsorship_rate_id', '');
                                }}
                                options={options.ageBrackets.map((b) => ({ value: String(b.id), label: b.name }))}
                            />
                        </FormField>
                        <FormField label="التسعيرة المعتمدة" required error={createForm.errors.sponsorship_rate_id}>
                            <Select
                                value={createForm.data.sponsorship_rate_id}
                                onChange={(e) => createForm.setData('sponsorship_rate_id', e.target.value)}
                                options={availableRates.map((r) => ({
                                    value: String(r.id),
                                    label: `${r.total_amount} (من ${r.effective_from})`,
                                }))}
                            />
                        </FormField>
                        <FormField label="نوع الكفالة" required error={createForm.errors.sponsorship_type}>
                            <Select
                                value={createForm.data.sponsorship_type}
                                onChange={(e) => createForm.setData('sponsorship_type', e.target.value as SponsorshipType)}
                                options={[
                                    { value: 'private', label: 'خاصة' },
                                    { value: 'general', label: 'عامة' },
                                ]}
                            />
                        </FormField>
                        <FormField label="وصف المدة (اختياري)" error={createForm.errors.duration_label}>
                            <Input value={createForm.data.duration_label} onChange={(e) => createForm.setData('duration_label', e.target.value)} placeholder="سنة / مستمرة..." />
                        </FormField>
                        <FormField label="تاريخ البداية" required error={createForm.errors.start_date}>
                            <DatePicker value={createForm.data.start_date} onChange={(val) => createForm.setData('start_date', val)} />
                        </FormField>
                        <FormField label="تاريخ النهاية (اختياري)" error={createForm.errors.end_date}>
                            <DatePicker value={createForm.data.end_date} onChange={(val) => createForm.setData('end_date', val)} />
                        </FormField>
                    </div>
                    {canOverride && (
                        <Checkbox
                            checked={createForm.data.override_overlap}
                            onChange={(checked) => createForm.setData('override_overlap', checked)}
                            label="تجاوز تداخل كفالة نشطة (يتطلب ذكر السبب في الملاحظات)"
                        />
                    )}
                    <FormField label="ملاحظات / سبب التجاوز" error={createForm.errors.notes}>
                        <Textarea value={createForm.data.notes} onChange={(e) => createForm.setData('notes', e.target.value)} rows={2} />
                    </FormField>
                </form>
            </Dialog>

            <Dialog
                open={pauseTarget !== null}
                onClose={() => setPauseTarget(null)}
                title="إيقاف الكفالة مؤقتاً"
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setPauseTarget(null)}>إلغاء</Button>
                        <Button type="submit" form="pause-sponsorship-form" variant="primary" disabled={pauseForm.processing}>تأكيد الإيقاف</Button>
                    </div>
                }
            >
                <form id="pause-sponsorship-form" onSubmit={handlePause} className="space-y-4">
                    <FormField label="سبب الإيقاف" required error={pauseForm.errors.reason}>
                        <Textarea value={pauseForm.data.reason} onChange={(e) => pauseForm.setData('reason', e.target.value)} rows={3} />
                    </FormField>
                </form>
            </Dialog>

            <Dialog
                open={endTarget !== null}
                onClose={() => setEndTarget(null)}
                title="إنهاء عقد الكفالة"
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setEndTarget(null)}>إلغاء</Button>
                        <Button type="submit" form="end-sponsorship-form" variant="destructive" disabled={endForm.processing}>تأكيد الإنهاء</Button>
                    </div>
                }
            >
                <form id="end-sponsorship-form" onSubmit={handleEnd} className="space-y-4">
                    <FormField label="تاريخ الإنهاء" required error={endForm.errors.end_date}>
                        <DatePicker value={endForm.data.end_date} onChange={(val) => endForm.setData('end_date', val)} />
                    </FormField>
                    <FormField label="سبب الإنهاء" required error={endForm.errors.end_reason}>
                        <Textarea value={endForm.data.end_reason} onChange={(e) => endForm.setData('end_reason', e.target.value)} rows={3} />
                    </FormField>
                </form>
            </Dialog>
        </AppShell>
    );
}

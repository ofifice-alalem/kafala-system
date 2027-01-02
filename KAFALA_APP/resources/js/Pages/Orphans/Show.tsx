import { useMemo, useState, type FormEvent } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Ban, Eye, Pencil, Plus, Printer, UserPlus } from 'lucide-react';
import {
    Alert,
    AnnualPaymentTimeline,
    Button,
    Card,
    Checkbox,
    ConnectedKpiBar,
    DataTable,
    Dialog,
    EmptyState,
    FormField,
    IconButton,
    InfoCard,
    Input,
    Select,
    StatusBadge,
    Tabs,
    Textarea,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import { formatDecimal } from '@/lib/format';
import {
    LEGACY_FIRST_BILLING_MONTH_LABEL,
    ORPHAN_SPONSORSHIP_STATUS_META,
    PHASE_03_LIVE_COVERAGE_NOTICE,
    PHASE_03_TIMELINE_NOTICE,
    SPONSORSHIP_STATUS_META,
    buildLiveMonthlyItems,
    buildNeutralMonthlyItems,
    extractSponsorshipYears,
    filterSponsorshipsByYear,
    formatContractValueSummary,
    formatFirstBillingMonth,
    formatLiveCoverageSummary,
    selectPrimaryOrphanSponsorship,
    sortSponsorshipsChronologically,
} from '@/lib/sponsorship-timeline';
import type { SharedPageProps } from '@/types';
import type { PaymentMethodOption, SponsorshipCoverageTimeline } from '@/types/collections';
import type { GuardianItem, OrphanDetail } from '@/types/families-orphans';

interface OrphanEntitlements {
    allocated_total: string;
    disbursed_total: string;
    available_restricted_balance: string;
}

interface OrphanDisbursementRow {
    id: number;
    disbursement_number: string;
    guardian_name: string | null;
    guardian_is_current: boolean | null;
    payment_method_name: string | null;
    disbursement_date: string | null;
    total_amount: string;
    status: 'posted' | 'reversed';
    reversed_disbursement_id: number | null;
    reversed_disbursement_number: string | null;
    reversal_disbursement_number: string | null;
    created_by_name: string | null;
}

interface OrphanInKindAidRow {
    id: number;
    aid_type_name: string | null;
    aid_type_unit: string | null;
    orphan_id: number | null;
    orphan_name: string | null;
    quantity: string;
    disbursement_date: string | null;
    creator_name: string | null;
    notes: string | null;
}

interface OrphanShowProps {
    orphan: OrphanDetail;
    canViewFamilyNotes: boolean;
    canTerminateBenefit: boolean;
    canViewSponsorships: boolean;
    canViewCoverageTimeline?: boolean;
    coverageTimelines?: SponsorshipCoverageTimeline[];
    canViewDisbursements?: boolean;
    canCreateDisbursement?: boolean;
    canPrintDisbursement?: boolean;
    canApproveDisbursementException?: boolean;
    entitlements?: OrphanEntitlements | null;
    disbursements?: OrphanDisbursementRow[];
    paymentMethods?: PaymentMethodOption[];
    canViewInKindAid?: boolean;
    inKindAid?: OrphanInKindAidRow[];
}

export default function OrphanShow({
    orphan,
    canViewFamilyNotes,
    canTerminateBenefit,
    canViewSponsorships,
    canViewCoverageTimeline = false,
    coverageTimelines = [],
    canViewDisbursements = false,
    canCreateDisbursement = false,
    canPrintDisbursement = false,
    canApproveDisbursementException = false,
    entitlements = null,
    disbursements = [],
    paymentMethods = [],
    canViewInKindAid = false,
    inKindAid = [],
}: OrphanShowProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const permissions = auth.user?.permissions ?? [];
    const hasPerm = (p: string) => permissions.includes('*') || permissions.includes(p);

    const canUpdateOrphan = hasPerm('orphans.update');
    const canAssignGuardian = hasPerm('guardians.create');
    const canUpdateGuardian = hasPerm('guardians.update');
    const canViewSponsors = hasPerm('sponsors.view');
    const isTerminated = orphan.benefit_status === 'terminated';

    const [activeTab, setActiveTab] = useState('profile');
    const [editOpen, setEditOpen] = useState(false);
    const [terminateOpen, setTerminateOpen] = useState(false);
    const [guardianOpen, setGuardianOpen] = useState(false);
    const [editingGuardian, setEditingGuardian] = useState<GuardianItem | null>(null);
    const [disburseOpen, setDisburseOpen] = useState(false);

    const selectableGuardians = useMemo(
        () =>
            canApproveDisbursementException
                ? orphan.guardians
                : orphan.guardians.filter((g) => g.is_current),
        [orphan.guardians, canApproveDisbursementException],
    );

    const defaultGuardianId = orphan.current_guardian?.id
        ? String(orphan.current_guardian.id)
        : selectableGuardians[0]?.id
          ? String(selectableGuardians[0].id)
          : '';

    const disburseForm = useForm({
        orphan_id: orphan.id,
        guardian_id: defaultGuardianId,
        payment_method_id: paymentMethods[0]?.id ? String(paymentMethods[0].id) : '',
        disbursement_date: new Date().toISOString().slice(0, 10),
        total_amount: '',
        exception_note: '',
        notes: '',
    });

    const selectedDisburseGuardian = useMemo(
        () => orphan.guardians.find((g) => String(g.id) === disburseForm.data.guardian_id) ?? null,
        [orphan.guardians, disburseForm.data.guardian_id],
    );
    const requiresExceptionNote = selectedDisburseGuardian !== null && !selectedDisburseGuardian.is_current;

    const handleDisburseSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        disburseForm.transform((data) => ({
            orphan_id: orphan.id,
            guardian_id: Number(data.guardian_id),
            payment_method_id: Number(data.payment_method_id),
            disbursement_date: data.disbursement_date,
            total_amount: data.total_amount.trim(),
            exception_note: requiresExceptionNote ? data.exception_note.trim() : null,
            notes: data.notes.trim() || null,
        }));

        disburseForm.post('/disbursements', {
            preserveScroll: true,
            onSuccess: () => {
                setDisburseOpen(false);
                disburseForm.reset('total_amount', 'exception_note', 'notes');
            },
        });
    };

    const sortedSponsorships = useMemo(
        () => sortSponsorshipsChronologically(orphan.sponsorships ?? []),
        [orphan.sponsorships],
    );
    const availableYears = useMemo(
        () => extractSponsorshipYears(sortedSponsorships),
        [sortedSponsorships],
    );
    const [selectedYear, setSelectedYear] = useState<string>(() => availableYears[0] ?? String(new Date().getFullYear()));
    const effectiveYear = availableYears.includes(selectedYear) ? selectedYear : availableYears[0];
    const yearSponsorships = useMemo(
        () => filterSponsorshipsByYear(sortedSponsorships, effectiveYear),
        [sortedSponsorships, effectiveYear],
    );
    const primarySponsorship = useMemo(
        () => selectPrimaryOrphanSponsorship(yearSponsorships),
        [yearSponsorships],
    );
    const primaryCoverageTimeline = useMemo(
        () =>
            primarySponsorship
                ? coverageTimelines.find((t) => t.sponsorship_id === primarySponsorship.id)
                : undefined,
        [primarySponsorship, coverageTimelines],
    );
    const liveMonthly = useMemo(
        () =>
            canViewCoverageTimeline
                ? buildLiveMonthlyItems(primaryCoverageTimeline, effectiveYear)
                : null,
        [canViewCoverageTimeline, primaryCoverageTimeline, effectiveYear],
    );
    const neutralMonths = useMemo(() => buildNeutralMonthlyItems(), []);
    const orphanSponsorshipStatusMeta = ORPHAN_SPONSORSHIP_STATUS_META[orphan.sponsorship_status];

    const editForm = useForm({
        family_id: orphan.family_id,
        full_name: orphan.full_name,
        national_id: orphan.national_id ?? '',
        legacy_serial: orphan.legacy_serial ? String(orphan.legacy_serial) : '',
        is_foreign: orphan.is_foreign,
        gender: orphan.gender,
        birth_date: orphan.birth_date ?? '',
        birth_order: orphan.birth_order ? String(orphan.birth_order) : '',
        benefit_start_date: orphan.benefit_start_date ?? '',
        benefit_status: isTerminated ? '' : orphan.benefit_status,
        notes: orphan.notes ?? '',
        exception_notes: orphan.exception_notes ?? '',
    });

    const terminateForm = useForm({
        benefit_end_date: new Date().toISOString().slice(0, 10),
        benefit_end_reason: '',
    });

    const guardianForm = useForm({
        full_name: '',
        relationship: 'mother',
        national_id: '',
        phone: '',
        address: '',
        effective_from: new Date().toISOString().slice(0, 10),
        notes: '',
    });

    const editGuardianForm = useForm({
        full_name: '',
        relationship: '',
        national_id: '',
        phone: '',
        address: '',
        notes: '',
    });

    const handleEditSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        editForm.transform((data) => {
            const payload: Record<string, unknown> = {
                family_id: data.family_id,
                full_name: data.full_name,
                national_id: data.national_id || null,
                legacy_serial: data.legacy_serial ? Number(data.legacy_serial) : null,
                is_foreign: data.is_foreign,
                gender: data.gender,
                birth_date: data.birth_date,
                birth_order: data.birth_order ? Number(data.birth_order) : null,
                benefit_start_date: data.benefit_start_date,
                notes: data.notes || null,
                exception_notes: data.exception_notes || null,
            };
            // Never send benefit_status on an already-terminated orphan
            if (!isTerminated && (data.benefit_status === 'active' || data.benefit_status === 'paused')) {
                payload.benefit_status = data.benefit_status;
            }
            return payload;
        });

        editForm.patch(`/orphans/${orphan.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditOpen(false),
        });
    };

    const handleTerminateSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        terminateForm.post(`/orphans/${orphan.id}/terminate-benefit`, {
            preserveScroll: true,
            onSuccess: () => setTerminateOpen(false),
        });
    };

    const handleGuardianSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        guardianForm.post(`/orphans/${orphan.id}/guardians`, {
            preserveScroll: true,
            onSuccess: () => {
                setGuardianOpen(false);
                guardianForm.reset();
            },
        });
    };

    const openEditGuardian = (guardian: GuardianItem) => {
        setEditingGuardian(guardian);
        editGuardianForm.clearErrors();
        editGuardianForm.setData({
            full_name: guardian.full_name,
            relationship: guardian.relationship,
            national_id: guardian.national_id ?? '',
            phone: guardian.phone ?? '',
            address: guardian.address ?? '',
            notes: guardian.notes ?? '',
        });
    };

    const handleEditGuardianSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!editingGuardian) return;
        editGuardianForm.patch(`/orphans/${orphan.id}/guardians/${editingGuardian.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditingGuardian(null),
        });
    };

    const guardianColumns: Column<GuardianItem>[] = [
        { key: 'name', header: 'الاسم', render: (row) => <span className="font-bold">{row.full_name}</span> },
        { key: 'relationship', header: 'صلة القرابة', render: (row) => row.relationship },
        { key: 'phone', header: 'الهاتف', render: (row) => <span className="font-numeral" dir="ltr">{row.phone ?? '—'}</span> },
        { key: 'period', header: 'الفترة', render: (row) => (
            <span className="font-numeral text-xs" dir="ltr">
                {row.effective_from ?? '—'} → {row.effective_to ?? 'حالي'}
            </span>
        ) },
        { key: 'status', header: 'الحالة', render: (row) => (
            <StatusBadge tone={row.is_current ? 'active' : 'info'} label={row.is_current ? 'حالي' : 'سابق'} />
        ) },
        { key: 'actions', header: 'إجراءات', render: (row) => canUpdateGuardian ? (
            <IconButton
                variant="outline"
                size="sm"
                label={`تعديل بيانات ${row.full_name}`}
                onClick={() => openEditGuardian(row)}
            >
                <Pencil className="h-4 w-4" />
            </IconButton>
        ) : null },
    ];

    return (
        <AppShell title={orphan.full_name} activeNavId="orphans">
            <Head title={orphan.full_name} />
            <header className="flex flex-wrap items-end justify-between gap-4 pb-6 border-b border-border mb-6">
                <div className="space-y-1.5">
                    <p className="text-xs text-muted-foreground">
                        الرئيسية / الأيتام / <span className="font-numeral" dir="ltr">{orphan.orphan_code}</span>
                    </p>
                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-bold text-foreground tracking-tight">
                            {orphan.full_name}
                        </h1>
                        <span
                            dir="ltr"
                            className="font-numeral text-xs font-semibold tracking-wider text-muted-foreground border border-border bg-secondary/40 px-2.5 py-1 rounded-[var(--radius-badge)]"
                        >
                            {orphan.orphan_code}
                        </span>
                    </div>
                </div>
                <div className="flex flex-wrap gap-2">
                    {canUpdateOrphan && (
                        <Button type="button" variant="outline" onClick={() => setEditOpen(true)}>
                            <Pencil className="h-4 w-4" />
                            تعديل
                        </Button>
                    )}
                    {canAssignGuardian && (
                        <Button type="button" variant="secondary" onClick={() => setGuardianOpen(true)}>
                            <UserPlus className="h-4 w-4" />
                            تعيين / استبدال مسؤول
                        </Button>
                    )}
                    {canTerminateBenefit && !isTerminated && (
                        <Button type="button" variant="destructive" onClick={() => setTerminateOpen(true)}>
                            <Ban className="h-4 w-4" />
                            إنهاء الاستفادة
                        </Button>
                    )}
                </div>
            </header>

            <Tabs
                activeId={activeTab}
                onChange={setActiveTab}
                items={[
                    {
                        id: 'profile',
                        label: 'البيانات الأساسية',
                        content: (
                            <div className="space-y-6">
                                <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-stretch">
                                    {/* Right (RTL first): Open hairline KPI grid, 2 per row, equal height */}
                                    <div className="lg:col-span-6 grid grid-cols-2 grid-rows-3 border-t border-border/70 lg:border-t-0">
                                        <div className="p-5 border-b border-border/70 flex flex-col justify-center gap-2">
                                            <p className="text-xs font-medium text-muted-foreground">حالة الاستفادة</p>
                                            <p className="text-xl font-bold text-foreground">
                                                {orphan.benefit_status === 'active'
                                                    ? 'نشط'
                                                    : orphan.benefit_status === 'paused'
                                                      ? 'موقوف'
                                                      : 'منتهٍ'}
                                            </p>
                                        </div>
                                        <div className="p-5 border-b border-r border-border/70 flex flex-col justify-center gap-2">
                                            <p className="text-xs font-medium text-muted-foreground">حالة الكفالة</p>
                                            <p className="text-xl font-bold text-foreground">
                                                {orphanSponsorshipStatusMeta.label}
                                            </p>
                                        </div>
                                        <div className="p-5 border-b border-border/70 flex flex-col justify-center gap-2">
                                            <p className="text-xs font-medium text-muted-foreground">العمر</p>
                                            <p dir="ltr" className="font-numeral text-3xl leading-none text-foreground text-right">
                                                {orphan.age ?? '—'}
                                            </p>
                                        </div>
                                        <div className="p-5 border-b border-r border-border/70 flex flex-col justify-center gap-2">
                                            <p className="text-xs font-medium text-muted-foreground">الرصيد المتبقي</p>
                                            <p dir="ltr" className="font-numeral text-3xl leading-none text-foreground text-right">
                                                {orphan.remaining_balance}
                                            </p>
                                        </div>
                                        <div className="p-5 flex flex-col justify-center gap-2">
                                            <p className="text-xs font-medium text-muted-foreground">ترتيب الولادة</p>
                                            <p dir="ltr" className="font-numeral text-2xl leading-none text-foreground text-right">
                                                {orphan.birth_order ?? '—'}
                                            </p>
                                        </div>
                                        <div className="p-5 border-r border-border/70 flex flex-col justify-center gap-2">
                                            <p className="text-xs font-medium text-muted-foreground">الجنسية</p>
                                            <p className="text-base font-semibold text-foreground">
                                                {orphan.is_foreign ? 'أجنبي' : 'مواطن'}
                                            </p>
                                        </div>
                                    </div>

                                    {/* Left (RTL second): InfoCard */}
                                    <div className="lg:col-span-6 flex">
                                        <InfoCard
                                            className="w-full h-full flex flex-col justify-center"
                                            title="بيانات اليتيم"
                                            items={[
                                                {
                                                    label: 'الجنس',
                                                    value: orphan.gender === 'male' ? 'ذكر' : 'أنثى',
                                                },
                                                {
                                                    label: 'تاريخ الميلاد',
                                                    value: <span className="font-numeral" dir="ltr">{orphan.birth_date ?? '—'}</span>,
                                                },
                                                {
                                                    label: 'تاريخ بدء الاستفادة',
                                                    value: <span className="font-numeral" dir="ltr">{orphan.benefit_start_date ?? '—'}</span>,
                                                },
                                                {
                                                    label: 'الرقم الوطني',
                                                    value: <span className="font-numeral" dir="ltr">{orphan.national_id ?? '—'}</span>,
                                                },
                                                {
                                                    label: 'الرقم التسلسلي السابق',
                                                    value: <span className="font-numeral" dir="ltr">{orphan.legacy_serial ?? '—'}</span>,
                                                },
                                                {
                                                    label: 'نوع اليتم',
                                                    value: orphan.family
                                                        ? orphan.family.orphan_type === 'both_parents_deceased'
                                                            ? 'يتيم الأبوين'
                                                            : 'يتيم الأب'
                                                        : '—',
                                                },
                                                {
                                                    label: 'المسؤول الحالي',
                                                    value: orphan.current_guardian?.full_name ?? '—',
                                                },
                                            ]}
                                        />
                                    </div>
                                </div>

                                {(orphan.notes || orphan.exception_notes || isTerminated) && (
                                    <Card className="theme-card divide-y divide-border">
                                        {orphan.notes && (
                                            <div className="p-5 space-y-1.5">
                                                <p className="text-xs font-bold text-muted-foreground">ملاحظات</p>
                                                <p className="text-sm text-foreground whitespace-pre-line">{orphan.notes}</p>
                                            </div>
                                        )}
                                        {orphan.exception_notes && (
                                            <div className="p-5 space-y-1.5">
                                                <p className="text-xs font-bold text-muted-foreground">ملاحظات استثنائية</p>
                                                <p className="text-sm text-foreground whitespace-pre-line">{orphan.exception_notes}</p>
                                            </div>
                                        )}
                                        {isTerminated && (
                                            <div className="p-5 space-y-1">
                                                <p className="text-xs font-bold text-muted-foreground">تفاصيل إنهاء الاستفادة</p>
                                                <p className="font-numeral text-xs text-muted-foreground" dir="ltr">{orphan.benefit_end_date ?? '—'}</p>
                                                <p className="text-sm text-foreground">{orphan.benefit_end_reason ?? '—'}</p>
                                            </div>
                                        )}
                                    </Card>
                                )}
                            </div>
                        ),
                    },
                    {
                        id: 'family',
                        label: 'الأسرة',
                        content: orphan.family ? (
                            <div className="space-y-6">
                                <div className="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-border">
                                    <div className="flex flex-wrap items-center gap-3">
                                        <h2 className="text-lg font-bold text-foreground">
                                            {orphan.family.family_name}
                                        </h2>
                                        <span
                                            dir="ltr"
                                            className="font-numeral text-xs font-semibold tracking-wider text-muted-foreground border border-border bg-secondary/40 px-2.5 py-1 rounded-[var(--radius-badge)]"
                                        >
                                            {orphan.family.family_code}
                                        </span>
                                    </div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => router.visit(`/families/${orphan.family!.id}`)}
                                    >
                                        فتح ملف الأسرة
                                    </Button>
                                </div>

                                <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-stretch">
                                    <div className="lg:col-span-6 grid grid-cols-2 grid-rows-3 border-t border-border/70 lg:border-t-0">
                                        <div className="p-5 border-b border-border/70 flex flex-col justify-center gap-2">
                                            <p className="text-xs font-medium text-muted-foreground">حالة الأسرة</p>
                                            <p className="text-xl font-bold text-foreground">
                                                {orphan.family.status === 'active' ? 'نشطة' : 'منتهية'}
                                            </p>
                                        </div>
                                        <div className="p-5 border-b border-r border-border/70 flex flex-col justify-center gap-2">
                                            <p className="text-xs font-medium text-muted-foreground">الأبناء المسجّلون</p>
                                            <p dir="ltr" className="font-numeral text-3xl leading-none text-foreground text-right">
                                                {orphan.family.orphans_count ?? '—'}
                                            </p>
                                        </div>
                                        <div className="p-5 border-b border-border/70 flex flex-col justify-center gap-2">
                                            <p className="text-xs font-medium text-muted-foreground">عدد أفراد الأسرة</p>
                                            <p dir="ltr" className="font-numeral text-3xl leading-none text-foreground text-right">
                                                {orphan.family.members_count ?? '—'}
                                            </p>
                                        </div>
                                        <div className="p-5 border-b border-r border-border/70 flex flex-col justify-center gap-2">
                                            <p className="text-xs font-medium text-muted-foreground">رقم العائلة</p>
                                            <p dir="ltr" className="font-numeral text-2xl leading-none text-foreground text-right">
                                                {orphan.family.family_book_number ?? '—'}
                                            </p>
                                        </div>
                                        <div className="p-5 flex flex-col justify-center gap-2">
                                            <p className="text-xs font-medium text-muted-foreground">المنطقة</p>
                                            <p className="text-base font-semibold text-foreground truncate">
                                                {orphan.family.area ?? '—'}
                                            </p>
                                        </div>
                                        <div className="p-5 border-r border-border/70 flex flex-col justify-center gap-2">
                                            <p className="text-xs font-medium text-muted-foreground">العنوان</p>
                                            <p className="text-base font-semibold text-foreground truncate">
                                                {orphan.family.address ?? '—'}
                                            </p>
                                        </div>
                                    </div>

                                    <div className="lg:col-span-6 flex">
                                        <InfoCard
                                            className="w-full h-full flex flex-col justify-center"
                                            title="بيانات الأسرة والتواصل"
                                            items={[
                                                {
                                                    label: 'نوع اليتم',
                                                    value:
                                                        orphan.family.orphan_type === 'both_parents_deceased'
                                                            ? 'يتيم الأبوين'
                                                            : 'يتيم الأب',
                                                },
                                                { label: 'الأب المتوفى', value: orphan.family.deceased_father_name ?? '—' },
                                                {
                                                    label: 'تاريخ وفاة الأب',
                                                    value: (
                                                        <span className="font-numeral" dir="ltr">
                                                            {orphan.family.father_death_date ?? '—'}
                                                        </span>
                                                    ),
                                                },
                                                { label: 'الأم', value: orphan.family.mother_name ?? '—' },
                                                { label: 'حالة الأم', value: orphan.family.mother_status ?? '—' },
                                                {
                                                    label: 'الهاتف الأساسي',
                                                    value: (
                                                        <span className="font-numeral" dir="ltr">
                                                            {orphan.family.primary_phone ?? '—'}
                                                        </span>
                                                    ),
                                                },
                                                {
                                                    label: 'الهاتف البديل',
                                                    value: (
                                                        <span className="font-numeral" dir="ltr">
                                                            {orphan.family.secondary_phone ?? '—'}
                                                        </span>
                                                    ),
                                                },
                                            ]}
                                        />
                                    </div>
                                </div>

                                {canViewFamilyNotes && (
                                    <Card className="theme-card p-5 space-y-2">
                                        <p className="text-xs font-bold text-muted-foreground tracking-wide">
                                            ملاحظات الأسرة (خاصة)
                                        </p>
                                        <p className="text-sm text-foreground leading-relaxed whitespace-pre-line">
                                            {orphan.family.notes ?? 'لا توجد ملاحظات مسجّلة لهذه الأسرة.'}
                                        </p>
                                    </Card>
                                )}
                            </div>
                        ) : (
                            <Card className="theme-card p-6"><EmptyState title="لا توجد أسرة مرتبطة" /></Card>
                        ),
                    },
                    {
                        id: 'guardians',
                        label: 'سجل المسؤولين',
                        count: orphan.guardians.length,
                        content: (
                            <Card className="theme-card p-5">
                                {orphan.guardians.length === 0 ? (
                                    <EmptyState title="لا يوجد مسؤول مسجّل" description="اضغط على تعيين / استبدال مسؤول لإضافة المسؤول الحالي." />
                                ) : (
                                    <DataTable columns={guardianColumns} data={orphan.guardians} rowKey={(row) => String(row.id)} />
                                )}
                            </Card>
                        ),
                    },
                    ...(canViewSponsorships
                        ? [
                              {
                                  id: 'sponsorships',
                                  label: 'سجل الكفالات',
                                  count: sortedSponsorships.length,
                                  content: (
                                      <div className="space-y-4">
                                          <Card className="theme-card p-5 space-y-4">
                                              <div className="flex flex-wrap items-center justify-between gap-3">
                                                  <h2 className="text-base font-bold text-foreground">
                                                      الخط الزمني للكفالة السنوية
                                                  </h2>
                                                  <div className="w-28">
                                                      <Select
                                                          aria-label="سنة الكفالة"
                                                          value={effectiveYear}
                                                          onChange={(e) => setSelectedYear(e.target.value)}
                                                          options={availableYears.map((y) => ({ value: y, label: y }))}
                                                      />
                                                  </div>
                                              </div>

                                              <Alert
                                                  variant="info"
                                                  title={
                                                      canViewCoverageTimeline
                                                          ? 'التغطية الشهرية الفعلية'
                                                          : 'هيكل العقد فقط — المرحلة 02'
                                                  }
                                              >
                                                  {canViewCoverageTimeline
                                                      ? PHASE_03_LIVE_COVERAGE_NOTICE
                                                      : PHASE_03_TIMELINE_NOTICE}
                                              </Alert>

                                              {primarySponsorship ? (
                                                  <AnnualPaymentTimeline
                                                      title={primarySponsorship.sponsor_name ?? '—'}
                                                      subtitle={
                                                          primarySponsorship.age_bracket_name
                                                              ? `${orphan.full_name} — ${primarySponsorship.age_bracket_name}`
                                                              : orphan.full_name
                                                      }
                                                      year={effectiveYear}
                                                      months={liveMonthly ? liveMonthly.months : neutralMonths}
                                                      summary={
                                                          liveMonthly
                                                              ? formatLiveCoverageSummary(
                                                                    primarySponsorship.rate_total,
                                                                    liveMonthly.coveredCount,
                                                                    liveMonthly.uncoveredCount,
                                                                    primaryCoverageTimeline?.last_covered_month ?? null,
                                                                    {
                                                                        shortfallCount: liveMonthly.shortfallCount,
                                                                        futurePaidCount: liveMonthly.futurePaidCount,
                                                                        surplusCount: liveMonthly.surplusCount,
                                                                    },
                                                                )
                                                              : formatContractValueSummary(primarySponsorship.rate_total)
                                                      }
                                                  />
                                              ) : (
                                                  <EmptyState
                                                      title="لا يوجد عقد كفالة في هذه السنة"
                                                      description="اختر سنة أخرى أو أضف عقد كفالة جديداً من صفحة الكفالات."
                                                  />
                                              )}
                                          </Card>

                                          <Card className="theme-card p-5 space-y-4">
                                              <h2 className="text-base font-bold text-foreground">
                                                  السجل التاريخي الكامل للكفالات ({sortedSponsorships.length})
                                              </h2>
                                              {sortedSponsorships.length === 0 ? (
                                                  <EmptyState
                                                      title="لا توجد عقود كفالة"
                                                      description="يمكن إضافة عقد كفالة جديد من صفحة الكفالات."
                                                  />
                                              ) : (
                                                  <DataTable
                                                      columns={[
                                                          {
                                                              key: 'sponsor',
                                                              header: 'الكفيل',
                                                              render: (r) => (
                                                                  <div className="space-y-0.5">
                                                                      {canViewSponsors ? (
                                                                          <button
                                                                              type="button"
                                                                              onClick={() => router.visit(`/sponsors/${r.sponsor_id}`)}
                                                                              className="font-bold text-primary hover:underline cursor-pointer text-start"
                                                                          >
                                                                              {r.sponsor_name ?? '—'}
                                                                          </button>
                                                                      ) : (
                                                                          <span className="font-bold">{r.sponsor_name ?? '—'}</span>
                                                                      )}
                                                                      <p className="text-[11px] text-muted-foreground font-numeral" dir="ltr">
                                                                          {r.sponsor_code ?? '—'}
                                                                      </p>
                                                                  </div>
                                                              ),
                                                          },
                                                          { key: 'bracket', header: 'الفئة العمرية', render: (r) => r.age_bracket_name ?? '—' },
                                                          { key: 'type', header: 'النوع', render: (r) => (r.sponsorship_type === 'private' ? 'خاصة' : 'عامة') },
                                                          { key: 'rate', header: 'قيمة العقد', render: (r) => <span className="font-numeral font-semibold" dir="ltr">{r.rate_total ?? '—'}</span> },
                                                          {
                                                              key: 'period',
                                                              header: 'فترة العقد',
                                                              render: (r) => (
                                                                  <span className="font-numeral text-xs" dir="ltr">
                                                                      {r.start_date ?? '—'} → {r.end_date ?? 'مفتوح'}
                                                                  </span>
                                                              ),
                                                          },
                                                          {
                                                              key: 'first_billing_month',
                                                              header: 'أول شهر فوترة',
                                                              render: (r) => {
                                                                  if (r.start_billing_year === null || r.start_billing_month === null) {
                                                                      return <StatusBadge tone="warning" label={LEGACY_FIRST_BILLING_MONTH_LABEL} />;
                                                                  }

                                                                  return (
                                                                      <span className="font-numeral text-xs font-semibold" dir="ltr">
                                                                          {formatFirstBillingMonth(r.start_billing_year, r.start_billing_month)}
                                                                      </span>
                                                                  );
                                                              },
                                                          },
                                                          {
                                                              key: 'status',
                                                              header: 'الحالة',
                                                              render: (r) => {
                                                                  const meta = SPONSORSHIP_STATUS_META[r.status];
                                                                  return <StatusBadge tone={meta.tone} label={meta.label} />;
                                                              },
                                                          },
                                                          {
                                                              key: 'details',
                                                              header: 'السبب / ملاحظات',
                                                              render: (r) => (
                                                                  <div className="max-w-xs space-y-0.5 text-xs text-muted-foreground">
                                                                      {r.end_reason && <p className="text-foreground">{r.end_reason}</p>}
                                                                      {r.notes && <p>{r.notes}</p>}
                                                                      {!r.end_reason && !r.notes && '—'}
                                                                  </div>
                                                              ),
                                                          },
                                                      ]}
                                                      data={sortedSponsorships}
                                                      rowKey={(r) => String(r.id)}
                                                  />
                                              )}
                                          </Card>
                                      </div>
                                  ),
                              },
                          ]
                        : []),
                    ...(canViewDisbursements
                        ? [
                              {
                                  id: 'disbursements',
                                  label: 'المستحقات والصرف',
                                  count: disbursements.length,
                                  content: (
                                      <div className="space-y-4">
                                          <ConnectedKpiBar
                                              className="lg:grid-cols-3"
                                              items={[
                                                  {
                                                      label: 'الاستحقاق المخصص صراحةً',
                                                      value: entitlements?.allocated_total ?? '0.00',
                                                      caption: 'مجموع حصة اليتيم من الأشهر المخصصة',
                                                  },
                                                  {
                                                      label: 'المسلّم',
                                                      value: entitlements?.disbursed_total ?? '0.00',
                                                      caption: 'إجمالي الصرف المرحَّل غير المعكوس',
                                                  },
                                                  {
                                                      label: 'الرصيد المقيّد المتاح',
                                                      value: entitlements?.available_restricted_balance ?? '0.00',
                                                      caption: 'الحد الأقصى المتاح للصرف حالياً',
                                                  },
                                              ]}
                                          />

                                          <Card className="theme-card p-5 space-y-4">
                                              <div className="flex flex-wrap items-center justify-between gap-3">
                                                  <h2 className="text-base font-bold text-foreground">
                                                      سجل صرف اليتيم ({disbursements.length})
                                                  </h2>
                                                  {canCreateDisbursement && (
                                                      <Button
                                                          type="button"
                                                          variant="primary"
                                                          onClick={() => setDisburseOpen(true)}
                                                          disabled={
                                                              selectableGuardians.length === 0 ||
                                                              paymentMethods.length === 0
                                                          }
                                                      >
                                                          <Plus className="h-4 w-4" />
                                                          تسجيل صرف جديد
                                                      </Button>
                                                  )}
                                              </div>

                                              {disbursements.length === 0 ? (
                                                  <EmptyState
                                                      title="لا توجد عمليات صرف مسجلة"
                                                      description="تظهر هنا عمليات الصرف المسجلة من الرصيد المقيّد المتاح لليتيم."
                                                  />
                                              ) : (
                                                  <DataTable
                                                      columns={[
                                                          {
                                                              key: 'number',
                                                              header: 'رقم الصرف',
                                                              render: (row) => (
                                                                  <button
                                                                      type="button"
                                                                      onClick={() =>
                                                                          router.visit(`/disbursements/${row.id}`)
                                                                      }
                                                                      className="font-numeral font-bold text-primary hover:underline cursor-pointer"
                                                                      dir="ltr"
                                                                  >
                                                                      {row.disbursement_number}
                                                                  </button>
                                                              ),
                                                          },
                                                          {
                                                              key: 'guardian',
                                                              header: 'المستلم',
                                                              render: (row) => row.guardian_name ?? '—',
                                                          },
                                                          {
                                                              key: 'date',
                                                              header: 'التاريخ',
                                                              render: (row) => (
                                                                  <span
                                                                      className="font-numeral text-xs tabular-nums"
                                                                      dir="ltr"
                                                                  >
                                                                      {row.disbursement_date ?? '—'}
                                                                  </span>
                                                              ),
                                                          },
                                                          {
                                                              key: 'method',
                                                              header: 'الوسيلة',
                                                              render: (row) => row.payment_method_name ?? '—',
                                                          },
                                                          {
                                                              key: 'amount',
                                                              header: 'المبلغ',
                                                              render: (row) => (
                                                                  <span
                                                                      className="font-numeral font-bold tabular-nums"
                                                                      dir="ltr"
                                                                  >
                                                                      {row.total_amount}
                                                                  </span>
                                                              ),
                                                          },
                                                          {
                                                              key: 'status',
                                                              header: 'الحالة',
                                                              render: (row) => {
                                                                  const tone =
                                                                      row.reversed_disbursement_id !== null
                                                                          ? 'warning'
                                                                          : row.status === 'reversed'
                                                                            ? 'error'
                                                                            : 'active';
                                                                  const label =
                                                                      row.reversed_disbursement_id !== null
                                                                          ? 'قيد عكس مرحَّل'
                                                                          : row.status === 'reversed'
                                                                            ? 'معكوس'
                                                                            : 'مرحَّل';
                                                                  return <StatusBadge tone={tone} label={label} />;
                                                              },
                                                          },
                                                          {
                                                              key: 'actions',
                                                              header: 'إجراءات',
                                                              render: (row) => (
                                                                  <div className="flex flex-wrap gap-2">
                                                                      <Button
                                                                          type="button"
                                                                          size="sm"
                                                                          variant="outline"
                                                                          onClick={() =>
                                                                              router.visit(`/disbursements/${row.id}`)
                                                                          }
                                                                      >
                                                                          <Eye className="h-3.5 w-3.5" />
                                                                          عرض
                                                                      </Button>
                                                                      {canPrintDisbursement && (
                                                                          <Button
                                                                              type="button"
                                                                              size="sm"
                                                                              variant="outline"
                                                                              onClick={() =>
                                                                                  router.visit(
                                                                                      `/disbursements/${row.id}/print`,
                                                                                  )
                                                                              }
                                                                          >
                                                                              <Printer className="h-3.5 w-3.5" />
                                                                              طباعة
                                                                          </Button>
                                                                      )}
                                                                  </div>
                                                              ),
                                                          },
                                                      ]}
                                                      data={disbursements}
                                                      rowKey={(row) => String(row.id)}
                                                  />
                                              )}
                                          </Card>
                                      </div>
                                  ),
                              },
                          ]
                        : []),
                    ...(canViewInKindAid
                        ? [
                              {
                                  id: 'in-kind-aid',
                                  label: `المساعدات العينية (${inKindAid.length})`,
                                  content: (
                                      <Card className="theme-card p-5 space-y-4">
                                          <h2 className="text-base font-bold text-foreground">
                                              سجل المساعدات العينية
                                          </h2>
                                          {inKindAid.length === 0 ? (
                                              <EmptyState
                                                  title="لا توجد مساعدات عينية مسجّلة"
                                                  description="لم يتم تسجيل مساعدات عينية لهذا اليتيم أو لأسرته بعد."
                                              />
                                          ) : (
                                              <DataTable
                                                  columns={[
                                                      {
                                                          key: 'date',
                                                          header: 'تاريخ التسليم',
                                                          render: (row: OrphanInKindAidRow) => (
                                                              <span className="font-mono text-xs">
                                                                  {row.disbursement_date ?? '—'}
                                                              </span>
                                                          ),
                                                      },
                                                      {
                                                          key: 'type',
                                                          header: 'الصنف',
                                                          render: (row: OrphanInKindAidRow) =>
                                                              row.aid_type_name ?? '—',
                                                      },
                                                      {
                                                          key: 'quantity',
                                                          header: 'الكمية',
                                                          render: (row: OrphanInKindAidRow) => (
                                                              <span className="font-mono font-semibold">
                                                                  {formatDecimal(row.quantity)}{' '}
                                                                  {row.aid_type_unit ?? ''}
                                                              </span>
                                                          ),
                                                      },
                                                      {
                                                          key: 'scope',
                                                          header: 'النطاق',
                                                          render: (row: OrphanInKindAidRow) =>
                                                              row.orphan_id ? 'لليتيم مباشرة' : 'للأسرة كاملة',
                                                      },
                                                      {
                                                          key: 'notes',
                                                          header: 'ملاحظات',
                                                          render: (row: OrphanInKindAidRow) => row.notes || '—',
                                                      },
                                                  ]}
                                                  data={inKindAid}
                                                  rowKey={(row) => String(row.id)}
                                              />
                                          )}
                                      </Card>
                                  ),
                              },
                          ]
                        : []),
                ]}
            />

            {/* Edit Orphan Dialog */}
            <Dialog
                open={editOpen}
                onClose={() => setEditOpen(false)}
                title="تعديل بيانات اليتيم"
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setEditOpen(false)}>إلغاء</Button>
                        <Button type="submit" form="edit-orphan-form" variant="primary" disabled={editForm.processing}>حفظ</Button>
                    </div>
                }
            >
                <form id="edit-orphan-form" onSubmit={handleEditSubmit} className="space-y-4">
                    <FormField label="الاسم الكامل" required error={editForm.errors.full_name}>
                        <Input value={editForm.data.full_name} onChange={(e) => editForm.setData('full_name', e.target.value)} />
                    </FormField>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <FormField label="الجنس" required error={editForm.errors.gender}>
                            <Select
                                value={editForm.data.gender}
                                onChange={(e) => editForm.setData('gender', e.target.value as 'male' | 'female')}
                                options={[
                                    { value: 'male', label: 'ذكر' },
                                    { value: 'female', label: 'أنثى' },
                                ]}
                            />
                        </FormField>
                        <FormField label="تاريخ الميلاد" required error={editForm.errors.birth_date}>
                            <Input type="date" value={editForm.data.birth_date} onChange={(e) => editForm.setData('birth_date', e.target.value)} />
                        </FormField>
                        <FormField label="تاريخ بدء الاستفادة" required error={editForm.errors.benefit_start_date}>
                            <Input type="date" value={editForm.data.benefit_start_date} onChange={(e) => editForm.setData('benefit_start_date', e.target.value)} />
                        </FormField>
                        <FormField label="الرقم الوطني" error={editForm.errors.national_id}>
                            <Input value={editForm.data.national_id} onChange={(e) => editForm.setData('national_id', e.target.value)} dir="ltr" />
                        </FormField>
                        <FormField label="ترتيب الولادة" error={editForm.errors.birth_order}>
                            <Input type="number" min={1} max={255} value={editForm.data.birth_order} onChange={(e) => editForm.setData('birth_order', e.target.value)} />
                        </FormField>
                        <FormField label="الرقم التسلسلي السابق" error={editForm.errors.legacy_serial}>
                            <Input type="number" min={1} value={editForm.data.legacy_serial} onChange={(e) => editForm.setData('legacy_serial', e.target.value)} />
                        </FormField>
                        {!isTerminated && (
                            <FormField label="حالة الاستفادة" error={editForm.errors.benefit_status} className="sm:col-span-2">
                                <Select
                                    value={editForm.data.benefit_status}
                                    onChange={(e) => editForm.setData('benefit_status', e.target.value)}
                                    options={[
                                        { value: 'active', label: 'نشط' },
                                        { value: 'paused', label: 'موقوف' },
                                    ]}
                                />
                            </FormField>
                        )}
                    </div>
                    <Checkbox
                        checked={editForm.data.is_foreign}
                        onChange={(checked) => editForm.setData('is_foreign', checked)}
                        label="غير مواطن (أجنبي)"
                    />
                    <FormField label="ملاحظات" error={editForm.errors.notes}>
                        <Textarea value={editForm.data.notes} onChange={(e) => editForm.setData('notes', e.target.value)} rows={2} />
                    </FormField>
                    <FormField label="ملاحظات استثنائية" error={editForm.errors.exception_notes}>
                        <Textarea value={editForm.data.exception_notes} onChange={(e) => editForm.setData('exception_notes', e.target.value)} rows={2} />
                    </FormField>
                </form>
            </Dialog>

            {/* Terminate Benefit Dialog */}
            <Dialog
                open={terminateOpen}
                onClose={() => setTerminateOpen(false)}
                title="إنهاء استفادة اليتيم"
                description="يبقى كامل سجل اليتيم والمسؤولين محفوظاً دون حذف."
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setTerminateOpen(false)}>إلغاء</Button>
                        <Button type="submit" form="terminate-form" variant="destructive" disabled={terminateForm.processing}>
                            تأكيد الإنهاء
                        </Button>
                    </div>
                }
            >
                <form id="terminate-form" onSubmit={handleTerminateSubmit} className="space-y-4">
                    <FormField label="تاريخ إنهاء الاستفادة" required error={terminateForm.errors.benefit_end_date}>
                        <Input type="date" value={terminateForm.data.benefit_end_date} onChange={(e) => terminateForm.setData('benefit_end_date', e.target.value)} />
                    </FormField>
                    <FormField label="سبب الإنهاء" required error={terminateForm.errors.benefit_end_reason}>
                        <Textarea value={terminateForm.data.benefit_end_reason} onChange={(e) => terminateForm.setData('benefit_end_reason', e.target.value)} rows={3} />
                    </FormField>
                </form>
            </Dialog>

            {/* Assign / Replace Guardian Dialog */}
            <Dialog
                open={guardianOpen}
                onClose={() => setGuardianOpen(false)}
                title="تعيين / استبدال مسؤول"
                description="يُغلق المسؤول الحالي تلقائياً مع حفظ كامل السجل التاريخي."
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setGuardianOpen(false)}>إلغاء</Button>
                        <Button type="submit" form="guardian-form" variant="primary" disabled={guardianForm.processing}>حفظ</Button>
                    </div>
                }
            >
                <form id="guardian-form" onSubmit={handleGuardianSubmit} className="space-y-4">
                    <FormField label="الاسم الكامل" required error={guardianForm.errors.full_name}>
                        <Input value={guardianForm.data.full_name} onChange={(e) => guardianForm.setData('full_name', e.target.value)} />
                    </FormField>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <FormField label="صلة القرابة" required error={guardianForm.errors.relationship}>
                            <Input value={guardianForm.data.relationship} onChange={(e) => guardianForm.setData('relationship', e.target.value)} />
                        </FormField>
                        <FormField label="الهاتف" error={guardianForm.errors.phone}>
                            <Input value={guardianForm.data.phone} onChange={(e) => guardianForm.setData('phone', e.target.value)} />
                        </FormField>
                        <FormField label="تاريخ البداية" required error={guardianForm.errors.effective_from}>
                            <Input type="date" value={guardianForm.data.effective_from} onChange={(e) => guardianForm.setData('effective_from', e.target.value)} />
                        </FormField>
                        <FormField label="الرقم الوطني" error={guardianForm.errors.national_id}>
                            <Input value={guardianForm.data.national_id} onChange={(e) => guardianForm.setData('national_id', e.target.value)} />
                        </FormField>
                    </div>
                    <FormField label="ملاحظات / سبب التغيير" error={guardianForm.errors.notes}>
                        <Textarea value={guardianForm.data.notes} onChange={(e) => guardianForm.setData('notes', e.target.value)} rows={2} />
                    </FormField>
                </form>
            </Dialog>

            {/* Edit Guardian Contact Info Dialog */}
            <Dialog
                open={editingGuardian !== null}
                onClose={() => setEditingGuardian(null)}
                title="تعديل بيانات المسؤول"
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setEditingGuardian(null)}>إلغاء</Button>
                        <Button type="submit" form="edit-guardian-form" variant="primary" disabled={editGuardianForm.processing}>حفظ</Button>
                    </div>
                }
            >
                <form id="edit-guardian-form" onSubmit={handleEditGuardianSubmit} className="space-y-4">
                    <FormField label="الاسم الكامل" required error={editGuardianForm.errors.full_name}>
                        <Input value={editGuardianForm.data.full_name} onChange={(e) => editGuardianForm.setData('full_name', e.target.value)} />
                    </FormField>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <FormField label="صلة القرابة" required error={editGuardianForm.errors.relationship}>
                            <Input value={editGuardianForm.data.relationship} onChange={(e) => editGuardianForm.setData('relationship', e.target.value)} />
                        </FormField>
                        <FormField label="الهاتف" error={editGuardianForm.errors.phone}>
                            <Input value={editGuardianForm.data.phone} onChange={(e) => editGuardianForm.setData('phone', e.target.value)} />
                        </FormField>
                    </div>
                    <FormField label="الرقم الوطني" error={editGuardianForm.errors.national_id}>
                        <Input value={editGuardianForm.data.national_id} onChange={(e) => editGuardianForm.setData('national_id', e.target.value)} />
                    </FormField>
                    <FormField label="العنوان" error={editGuardianForm.errors.address}>
                        <Input value={editGuardianForm.data.address} onChange={(e) => editGuardianForm.setData('address', e.target.value)} />
                    </FormField>
                    <FormField label="ملاحظات" error={editGuardianForm.errors.notes}>
                        <Textarea value={editGuardianForm.data.notes} onChange={(e) => editGuardianForm.setData('notes', e.target.value)} rows={2} />
                    </FormField>
                </form>
            </Dialog>

            {/* Create Disbursement Dialog */}
            <Dialog
                open={disburseOpen}
                onClose={() => setDisburseOpen(false)}
                title="تسجيل صرف جديد"
                description={`الرصيد المقيّد المتاح للصرف: ${entitlements?.available_restricted_balance ?? '0.00'}`}
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setDisburseOpen(false)}>
                            إلغاء
                        </Button>
                        <Button
                            type="submit"
                            form="create-disbursement-form"
                            variant="primary"
                            disabled={disburseForm.processing}
                        >
                            تأكيد الصرف
                        </Button>
                    </div>
                }
            >
                <form id="create-disbursement-form" onSubmit={handleDisburseSubmit} className="space-y-4">
                    <FormField
                        label="المستلم (المسؤول)"
                        required
                        error={disburseForm.errors.guardian_id}
                    >
                        <Select
                            value={disburseForm.data.guardian_id}
                            onChange={(e) => disburseForm.setData('guardian_id', e.target.value)}
                            options={selectableGuardians.map((g) => ({
                                value: String(g.id),
                                label: `${g.full_name} — ${g.relationship}${g.is_current ? ' (حالي)' : ' (غير حالي — استثناء)'}`,
                            }))}
                        />
                    </FormField>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <FormField
                            label="وسيلة الدفع"
                            required
                            error={disburseForm.errors.payment_method_id}
                        >
                            <Select
                                value={disburseForm.data.payment_method_id}
                                onChange={(e) => disburseForm.setData('payment_method_id', e.target.value)}
                                options={paymentMethods.map((m) => ({
                                    value: String(m.id),
                                    label: m.name,
                                }))}
                            />
                        </FormField>
                        <FormField
                            label="تاريخ الصرف"
                            required
                            error={disburseForm.errors.disbursement_date}
                        >
                            <Input
                                type="date"
                                value={disburseForm.data.disbursement_date}
                                onChange={(e) => disburseForm.setData('disbursement_date', e.target.value)}
                            />
                        </FormField>
                    </div>
                    <FormField
                        label="المبلغ المصروف"
                        required
                        error={disburseForm.errors.total_amount}
                    >
                        <Input
                            type="text"
                            inputMode="decimal"
                            dir="ltr"
                            value={disburseForm.data.total_amount}
                            onChange={(e) => disburseForm.setData('total_amount', e.target.value)}
                            placeholder="0.00"
                        />
                    </FormField>
                    {requiresExceptionNote && (
                        <FormField
                            label="ملاحظة الاستثناء (مطلوبة لمسؤول غير حالي)"
                            required
                            error={disburseForm.errors.exception_note}
                        >
                            <Textarea
                                value={disburseForm.data.exception_note}
                                onChange={(e) => disburseForm.setData('exception_note', e.target.value)}
                                rows={2}
                                placeholder="سبب الصرف لمسؤول غير حالي..."
                            />
                        </FormField>
                    )}
                    <FormField label="ملاحظات" error={disburseForm.errors.notes}>
                        <Textarea
                            value={disburseForm.data.notes}
                            onChange={(e) => disburseForm.setData('notes', e.target.value)}
                            rows={2}
                        />
                    </FormField>
                </form>
            </Dialog>
        </AppShell>
    );
}

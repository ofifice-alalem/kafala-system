import { useMemo, useState, type FormEvent } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Ban, Pencil, UserPlus } from 'lucide-react';
import {
    Alert,
    AnnualPaymentTimeline,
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
    Tabs,
    Textarea,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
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
import type { SponsorshipCoverageTimeline } from '@/types/collections';
import type { GuardianItem, OrphanDetail } from '@/types/families-orphans';

interface OrphanShowProps {
    orphan: OrphanDetail;
    canViewFamilyNotes: boolean;
    canTerminateBenefit: boolean;
    canViewSponsorships: boolean;
    canViewCoverageTimeline?: boolean;
    coverageTimelines?: SponsorshipCoverageTimeline[];
}

export default function OrphanShow({
    orphan,
    canViewFamilyNotes,
    canTerminateBenefit,
    canViewSponsorships,
    canViewCoverageTimeline = false,
    coverageTimelines = [],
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
        is_foreign: orphan.is_foreign,
        gender: orphan.gender,
        birth_date: orphan.birth_date ?? '',
        birth_order: orphan.birth_order ? String(orphan.birth_order) : '',
        benefit_start_date: orphan.benefit_start_date ?? '',
        benefit_status: isTerminated ? '' : orphan.benefit_status,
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
                is_foreign: data.is_foreign,
                gender: data.gender,
                birth_date: data.birth_date,
                birth_order: data.birth_order ? Number(data.birth_order) : null,
                benefit_start_date: data.benefit_start_date,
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
            <Button type="button" variant="outline" size="sm" onClick={() => openEditGuardian(row)}>
                <Pencil className="h-3.5 w-3.5" />
                تعديل
            </Button>
        ) : null },
    ];

    return (
        <AppShell title={orphan.full_name} activeNavId="orphans">
            <Head title={orphan.full_name} />
            <PageHeader
                title={orphan.full_name}
                subtitle={`رمز اليتيم: ${orphan.orphan_code}`}
                breadcrumb="الرئيسية / الأيتام / الملف"
                action={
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
                }
            />

            <Tabs
                activeId={activeTab}
                onChange={setActiveTab}
                items={[
                    {
                        id: 'profile',
                        label: 'البيانات الأساسية',
                        content: (
                            <Card className="theme-card p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 text-sm">
                                <div>
                                    <p className="text-xs text-muted-foreground">العمر (محسوب تلقائياً)</p>
                                    <p className="font-numeral font-bold mt-1">{orphan.age ?? '—'}</p>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">الرصيد المتبقي</p>
                                    <p className="font-numeral font-bold mt-1" dir="ltr">{orphan.remaining_balance}</p>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">حالة الاستفادة</p>
                                    <div className="mt-1">
                                        <StatusBadge
                                            tone={orphan.benefit_status === 'active' ? 'active' : orphan.benefit_status === 'paused' ? 'warning' : 'error'}
                                            label={orphan.benefit_status === 'active' ? 'نشط' : orphan.benefit_status === 'paused' ? 'موقوف' : 'منتهٍ'}
                                        />
                                    </div>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">حالة الكفالة</p>
                                    <div className="mt-1">
                                        <StatusBadge
                                            tone={orphanSponsorshipStatusMeta.tone}
                                            label={orphanSponsorshipStatusMeta.label}
                                        />
                                    </div>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">نوع اليتم (من الأسرة)</p>
                                    <p className="mt-1">
                                        {orphan.family
                                            ? orphan.family.orphan_type === 'both_parents_deceased'
                                                ? 'يتيم الأبوين'
                                                : 'يتيم الأب'
                                            : '—'}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">تاريخ الميلاد</p>
                                    <p className="font-numeral mt-1" dir="ltr">{orphan.birth_date ?? '—'}</p>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">الرقم الوطني</p>
                                    <p className="font-numeral mt-1" dir="ltr">{orphan.national_id ?? '—'}</p>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">ترتيب الولادة</p>
                                    <p className="font-numeral mt-1">{orphan.birth_order ?? '—'}</p>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">الجنسية</p>
                                    <p className="mt-1">{orphan.is_foreign ? 'أجنبي' : 'مواطن'}</p>
                                </div>
                                {isTerminated && (
                                    <div className="sm:col-span-2 lg:col-span-4 pt-4 border-t border-border space-y-1">
                                        <p className="text-xs text-muted-foreground">تفاصيل إنهاء الاستفادة</p>
                                        <p className="font-numeral text-xs" dir="ltr">{orphan.benefit_end_date ?? '—'}</p>
                                        <p className="text-foreground">{orphan.benefit_end_reason ?? '—'}</p>
                                    </div>
                                )}
                            </Card>
                        ),
                    },
                    {
                        id: 'family',
                        label: 'الأسرة',
                        content: orphan.family ? (
                            <Card className="theme-card p-6 space-y-4">
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <h2 className="text-base font-bold">{orphan.family.family_name}</h2>
                                        <p className="text-xs text-muted-foreground font-numeral" dir="ltr">{orphan.family.family_code}</p>
                                    </div>
                                    <Button type="button" variant="outline" size="sm" onClick={() => router.visit(`/families/${orphan.family!.id}`)}>
                                        فتح ملف الأسرة
                                    </Button>
                                </div>
                                <div className="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
                                    <div>
                                        <p className="text-xs text-muted-foreground">الأب المتوفى</p>
                                        <p className="mt-1">{orphan.family.deceased_father_name ?? '—'}</p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-muted-foreground">الأم</p>
                                        <p className="mt-1">{orphan.family.mother_name ?? '—'}</p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-muted-foreground">الهاتف</p>
                                        <p className="font-numeral mt-1" dir="ltr">{orphan.family.primary_phone ?? '—'}</p>
                                    </div>
                                </div>
                                {canViewFamilyNotes && (
                                    <div className="pt-4 border-t border-border">
                                        <p className="text-xs text-muted-foreground">ملاحظات الأسرة (خاصة)</p>
                                        <p className="mt-1 text-sm">{orphan.family.notes ?? 'لا توجد ملاحظات'}</p>
                                    </div>
                                )}
                            </Card>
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
                        <FormField label="الرقم الوطني" error={editForm.errors.national_id}>
                            <Input value={editForm.data.national_id} onChange={(e) => editForm.setData('national_id', e.target.value)} />
                        </FormField>
                        <FormField label="تاريخ الميلاد" required error={editForm.errors.birth_date}>
                            <Input type="date" value={editForm.data.birth_date} onChange={(e) => editForm.setData('birth_date', e.target.value)} />
                        </FormField>
                        {!isTerminated && (
                            <FormField label="حالة الاستفادة" error={editForm.errors.benefit_status}>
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
                        <FormField label="ترتيب الولادة" error={editForm.errors.birth_order}>
                            <Input type="number" min={1} value={editForm.data.birth_order} onChange={(e) => editForm.setData('birth_order', e.target.value)} />
                        </FormField>
                    </div>
                    <Checkbox
                        checked={editForm.data.is_foreign}
                        onChange={(checked) => editForm.setData('is_foreign', checked)}
                        label="غير مواطن (أجنبي)"
                    />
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
        </AppShell>
    );
}

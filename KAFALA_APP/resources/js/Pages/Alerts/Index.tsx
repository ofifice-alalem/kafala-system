import { useState, type FormEvent } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { Check, CheckCheck, RefreshCw } from 'lucide-react';
import {
    Button,
    Card,
    DataTable,
    EmptyState,
    PageHeader,
    Pagination,
    Select,
    StatusBadge,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';
import type { SharedPageProps } from '@/types';
import type { AlertItem, AlertStatus, AlertType } from '@/types/alerts';
import type { Paginated } from '@/types/families-orphans';

interface AlertsIndexProps {
    alerts: Paginated<AlertItem>;
    filters: {
        status: string;
        alert_type: string;
    };
}

const ALERT_TYPE_LABELS: Record<AlertType, string> = {
    age_transition: 'انتقال فئة عمرية',
    sponsorship_end: 'نهاية سن الكفالة',
};

const ALERT_STATUS_LABELS: Record<AlertStatus, string> = {
    open: 'مفتوح',
    acknowledged: 'تم الاطلاع',
    resolved: 'مُعالَج',
};

export default function AlertsIndex({ alerts, filters }: AlertsIndexProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const permissions = auth.user?.permissions ?? [];
    const canManage = permissions.includes('*') || permissions.includes('alerts.manage');
    const canViewOrphans = permissions.includes('*') || permissions.includes('orphans.view');

    const [statusFilter, setStatusFilter] = useState(filters.status ?? '');
    const [typeFilter, setTypeFilter] = useState(filters.alert_type ?? '');

    const handleFilter = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get('/alerts', { status: statusFilter, alert_type: typeFilter }, { preserveState: true, replace: true });
    };

    const handleGenerate = () => {
        router.post('/alerts/generate', {}, { preserveScroll: true });
    };

    const handleTransition = (alert: AlertItem, status: 'acknowledged' | 'resolved') => {
        router.patch(`/alerts/${alert.id}/status`, { status }, { preserveScroll: true });
    };

    const columns: Column<AlertItem>[] = [
        {
            key: 'type',
            header: 'النوع',
            render: (row) => (
                <StatusBadge
                    tone={row.alert_type === 'sponsorship_end' ? 'warning' : 'info'}
                    label={ALERT_TYPE_LABELS[row.alert_type] ?? row.alert_type}
                />
            ),
        },
        {
            key: 'details',
            header: 'التفاصيل',
            render: (row) => (
                <div className="space-y-0.5 max-w-md">
                    <p className="font-bold text-foreground">{row.title}</p>
                    <p className="text-xs text-muted-foreground">{row.message}</p>
                </div>
            ),
        },
        {
            key: 'orphan',
            header: 'اليتيم',
            render: (row) => row.orphan ? (
                <div className="space-y-0.5">
                    {canViewOrphans ? (
                        <button
                            type="button"
                            onClick={() => router.visit(`/orphans/${row.orphan!.id}`)}
                            className="font-semibold text-primary hover:underline cursor-pointer text-start"
                        >
                            {row.orphan.full_name}
                        </button>
                    ) : (
                        <p className="font-semibold">{row.orphan.full_name}</p>
                    )}
                    <p className="text-[11px] text-muted-foreground font-numeral" dir="ltr">{row.orphan.orphan_code}</p>
                </div>
            ) : '—',
        },
        {
            key: 'due_date',
            header: 'تاريخ الاستحقاق',
            render: (row) => <span className="font-numeral text-xs" dir="ltr">{row.due_date ?? '—'}</span>,
        },
        {
            key: 'status',
            header: 'الحالة',
            render: (row) => (
                <StatusBadge
                    tone={row.status === 'open' ? 'error' : row.status === 'acknowledged' ? 'warning' : 'active'}
                    label={ALERT_STATUS_LABELS[row.status]}
                />
            ),
        },
        ...(canManage
            ? [
                  {
                      key: 'actions',
                      header: 'إجراءات',
                      render: (row: AlertItem) => (
                          <div className="flex flex-wrap gap-1.5">
                              {row.status === 'open' && (
                                  <Button type="button" variant="outline" size="sm" onClick={() => handleTransition(row, 'acknowledged')}>
                                      <Check className="h-3.5 w-3.5" />
                                      اطّلاع
                                  </Button>
                              )}
                              {(row.status === 'open' || row.status === 'acknowledged') && (
                                  <Button type="button" variant="primary" size="sm" onClick={() => handleTransition(row, 'resolved')}>
                                      <CheckCheck className="h-3.5 w-3.5" />
                                      معالجة
                                  </Button>
                              )}
                          </div>
                      ),
                  },
              ]
            : []),
    ];

    return (
        <AppShell title="التنبيهات" activeNavId="alerts">
            <Head title="التنبيهات" />
            <PageHeader
                title="تنبيهات انتقال الفئات العمرية"
                subtitle="تنبيهات استباقية قابلة للضبط حسب إعدادات الفئات العمرية مع منع التكرار."
                breadcrumb="الرئيسية / التنبيهات"
                action={
                    canManage ? (
                        <Button type="button" variant="primary" onClick={handleGenerate}>
                            <RefreshCw className="h-4 w-4" />
                            فحص وتوليد التنبيهات
                        </Button>
                    ) : undefined
                }
            />

            <Card className="theme-card p-5 space-y-5">
                <form onSubmit={handleFilter} className="grid grid-cols-1 sm:grid-cols-3 gap-3 items-center">
                    <Select
                        value={statusFilter}
                        onChange={(e) => setStatusFilter(e.target.value)}
                        options={[
                            { value: '', label: 'جميع الحالات' },
                            { value: 'open', label: 'مفتوح' },
                            { value: 'acknowledged', label: 'تم الاطلاع' },
                            { value: 'resolved', label: 'مُعالَج' },
                        ]}
                    />
                    <Select
                        value={typeFilter}
                        onChange={(e) => setTypeFilter(e.target.value)}
                        options={[
                            { value: '', label: 'جميع الأنواع' },
                            { value: 'age_transition', label: 'انتقال فئة عمرية' },
                            { value: 'sponsorship_end', label: 'نهاية سن الكفالة' },
                        ]}
                    />
                    <Button type="submit" variant="secondary">تطبيق التصفية</Button>
                </form>

                {alerts.data.length === 0 ? (
                    <EmptyState
                        title="لا توجد تنبيهات مطابقة"
                        description="ستظهر هنا تنبيهات انتقال الفئات العمرية أو نهاية سن الكفالة."
                    />
                ) : (
                    <>
                        <DataTable columns={columns} data={alerts.data} rowKey={(row) => String(row.id)} />
                        <Pagination
                            page={alerts.current_page}
                            totalPages={alerts.last_page}
                            totalItems={alerts.total}
                            onPageChange={(page) =>
                                router.get('/alerts', { status: statusFilter, alert_type: typeFilter, page }, { preserveState: true })
                            }
                        />
                    </>
                )}
            </Card>
        </AppShell>
    );
}

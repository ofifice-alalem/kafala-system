import { useState, type FormEvent } from 'react';
import { Head, router } from '@inertiajs/react';
import { Eye, Search } from 'lucide-react';
import {
    Badge,
    Button,
    Card,
    DataTable,
    Dialog,
    EmptyState,
    Input,
    PageHeader,
    Pagination,
    Select,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';

interface AuditLogRow {
    id: number;
    user_id: number | null;
    action: string;
    entity_type: string;
    entity_id: number | null;
    old_values: Record<string, unknown> | null;
    new_values: Record<string, unknown> | null;
    reason: string | null;
    ip_address: string | null;
    created_at: string;
    user?: { id: number; name: string; email: string } | null;
}

interface AuditLogsIndexProps {
    logs: {
        data: AuditLogRow[];
        current_page: number;
        last_page: number;
        total: number;
    };
    users: Array<{ id: number; name: string }>;
    filters: {
        action: string;
        entity_type: string;
        user_id: string;
    };
}

export default function AuditLogsIndex({ logs, users, filters }: AuditLogsIndexProps) {
    const [action, setAction] = useState(filters.action ?? '');
    const [entityType, setEntityType] = useState(filters.entity_type ?? '');
    const [userId, setUserId] = useState(filters.user_id ?? '');
    const [selectedLog, setSelectedLog] = useState<AuditLogRow | null>(null);

    const handleFilter = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get('/audit-logs', { action, entity_type: entityType, user_id: userId }, { preserveState: true, replace: true });
    };

    const columns: Column<AuditLogRow>[] = [
        { key: 'action', header: 'الحدث', render: (row) => <Badge variant="outline" className="font-numeral">{row.action}</Badge> },
        { key: 'entity', header: 'الكيان', render: (row) => (
            <span className="font-numeral text-xs" dir="ltr">
                {row.entity_type}{row.entity_id ? ` #${row.entity_id}` : ''}
            </span>
        ) },
        { key: 'user', header: 'المستخدم', render: (row) => row.user?.name ?? 'النظام' },
        { key: 'ip', header: 'IP', render: (row) => <span className="font-numeral text-xs" dir="ltr">{row.ip_address ?? '—'}</span> },
        { key: 'created_at', header: 'التاريخ', render: (row) => <span className="font-numeral text-xs" dir="ltr">{row.created_at}</span> },
        { key: 'actions', header: 'التفاصيل', render: (row) => (
            <Button type="button" variant="outline" size="sm" onClick={() => setSelectedLog(row)}>
                <Eye className="h-3.5 w-3.5" />
                عرض
            </Button>
        ) },
    ];

    return (
        <AppShell title="سجل المراجعة" activeNavId="audit-logs">
            <Head title="سجل المراجعة" />
            <PageHeader
                title="سجل المراجعة"
                subtitle="عرض للقراءة فقط لجميع العمليات الحساسة والتغييرات في النظام."
                breadcrumb="الإدارة / سجل المراجعة"
            />

            <Card className="theme-card p-5 space-y-5">
                <form onSubmit={handleFilter} className="grid grid-cols-1 sm:grid-cols-4 gap-3 items-center">
                    <div className="relative">
                        <Search className="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
                        <Input value={action} onChange={(e) => setAction(e.target.value)} placeholder="الحدث (مثل user.updated)" className="ps-9" />
                    </div>
                    <Input value={entityType} onChange={(e) => setEntityType(e.target.value)} placeholder="الكيان (مثل role)" />
                    <Select
                        value={userId}
                        onChange={(e) => setUserId(e.target.value)}
                        options={[
                            { value: '', label: 'جميع المستخدمين' },
                            ...users.map((u) => ({ value: String(u.id), label: u.name })),
                        ]}
                    />
                    <Button type="submit" variant="secondary">تصفية</Button>
                </form>

                {logs.data.length === 0 ? (
                    <EmptyState
                        title="لا توجد سجلات مراجعة مطابقة"
                        description="جرّب إزالة بعض الفلاتر لعرض جميع الأحداث المسجّلة."
                    />
                ) : (
                    <>
                        <DataTable columns={columns} data={logs.data} rowKey={(row) => String(row.id)} />
                        <Pagination
                            page={logs.current_page}
                            totalPages={logs.last_page}
                            totalItems={logs.total}
                            onPageChange={(page) => router.get('/audit-logs', { action, entity_type: entityType, user_id: userId, page }, { preserveState: true })}
                        />
                    </>
                )}
            </Card>

            <Dialog
                open={selectedLog !== null}
                onClose={() => setSelectedLog(null)}
                title={`تفاصيل السجل: ${selectedLog?.action ?? ''}`}
                className="max-w-2xl"
                footer={<Button type="button" variant="outline" onClick={() => setSelectedLog(null)}>إغلاق</Button>}
            >
                {selectedLog && (
                    <div className="space-y-4 text-xs">
                        <div>
                            <p className="font-bold text-foreground mb-1">القيم السابقة (old_values)</p>
                            <pre className="p-3 bg-muted border border-border overflow-x-auto font-numeral" dir="ltr">
                                {JSON.stringify(selectedLog.old_values, null, 2)}
                            </pre>
                        </div>
                        <div>
                            <p className="font-bold text-foreground mb-1">القيم الجديدة (new_values)</p>
                            <pre className="p-3 bg-muted border border-border overflow-x-auto font-numeral" dir="ltr">
                                {JSON.stringify(selectedLog.new_values, null, 2)}
                            </pre>
                        </div>
                    </div>
                )}
            </Dialog>
        </AppShell>
    );
}

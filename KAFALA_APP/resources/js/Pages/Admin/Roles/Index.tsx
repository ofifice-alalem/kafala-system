import { useState, type FormEvent } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import {
    Badge,
    Button,
    Card,
    Checkbox,
    ConfirmationDialog,
    DataTable,
    Dialog,
    EmptyState,
    FormField,
    Input,
    PageHeader,
    StatusBadge,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';

interface RoleRow {
    id: number;
    code: string;
    name: string;
    description: string | null;
    permissions: string[];
    is_system: boolean;
    users_count: number;
}

interface RolesIndexProps {
    roles: RoleRow[];
    availablePermissions: string[];
}

export default function RolesIndex({ roles, availablePermissions }: RolesIndexProps) {
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<RoleRow | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<RoleRow | null>(null);

    const form = useForm({
        code: '',
        name: '',
        description: '',
        permissions: ['view'] as string[],
    });

    const openCreate = () => {
        setEditing(null);
        form.clearErrors();
        form.setData({ code: '', name: '', description: '', permissions: ['view'] });
        setDialogOpen(true);
    };

    const openEdit = (role: RoleRow) => {
        setEditing(role);
        form.clearErrors();
        form.setData({
            code: role.code,
            name: role.name,
            description: role.description ?? '',
            permissions: [...role.permissions],
        });
        setDialogOpen(true);
    };

    const togglePermission = (perm: string, checked: boolean) => {
        const next = checked
            ? Array.from(new Set([...form.data.permissions, perm]))
            : form.data.permissions.filter((p) => p !== perm);
        form.setData('permissions', next);
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (editing) {
            form.patch(`/roles/${editing.id}`, {
                preserveScroll: true,
                onSuccess: () => setDialogOpen(false),
            });
        } else {
            form.post('/roles', {
                preserveScroll: true,
                onSuccess: () => setDialogOpen(false),
            });
        }
    };

    const handleConfirmDelete = () => {
        if (!deleteTarget) return;
        router.delete(`/roles/${deleteTarget.id}`, {
            preserveScroll: true,
            onFinish: () => setDeleteTarget(null),
        });
    };

    const columns: Column<RoleRow>[] = [
        { key: 'name', header: 'الدور', render: (row) => (
            <div className="space-y-0.5">
                <p className="font-bold text-foreground">{row.name}</p>
                <p className="text-[11px] text-muted-foreground font-numeral" dir="ltr">{row.code}</p>
            </div>
        ) },
        { key: 'type', header: 'النوع', render: (row) => (
            <StatusBadge tone={row.is_system ? 'info' : 'active'} label={row.is_system ? 'نظامي' : 'مخصّص'} />
        ) },
        { key: 'permissions', header: 'الصلاحيات', render: (row) => (
            <div className="flex flex-wrap gap-1.5">
                {row.permissions.map((perm) => (
                    <Badge key={perm} variant="outline" className="font-numeral">{perm}</Badge>
                ))}
            </div>
        ) },
        { key: 'users', header: 'المستخدمون', render: (row) => <span className="font-numeral">{row.users_count}</span> },
        { key: 'actions', header: 'إجراءات', render: (row) => (
            <div className="flex items-center gap-2">
                <Button type="button" variant="outline" size="sm" onClick={() => openEdit(row)}>
                    <Pencil className="h-3.5 w-3.5" />
                    تعديل
                </Button>
                {!row.is_system && (
                    <Button type="button" variant="destructive" size="sm" onClick={() => setDeleteTarget(row)}>
                        <Trash2 className="h-3.5 w-3.5" />
                        حذف
                    </Button>
                )}
            </div>
        ) },
    ];

    return (
        <AppShell title="الأدوار والصلاحيات" activeNavId="roles">
            <Head title="الأدوار والصلاحيات" />
            <PageHeader
                title="الأدوار والصلاحيات"
                subtitle="إدارة الأدوار النظامية والمخصّصة وقوائم الصلاحيات المعتمدة."
                breadcrumb="الإدارة / الأدوار والصلاحيات"
                action={
                    <Button type="button" variant="primary" onClick={openCreate}>
                        <Plus className="h-4 w-4" />
                        دور جديد
                    </Button>
                }
            />

            <Card className="theme-card p-5">
                {roles.length === 0 ? (
                    <EmptyState title="لا توجد أدوار مسجّلة" description="أضف دوراً جديداً لبدء تنظيم الصلاحيات." />
                ) : (
                    <DataTable columns={columns} data={roles} rowKey={(row) => String(row.id)} />
                )}
            </Card>

            <Dialog
                open={dialogOpen}
                onClose={() => setDialogOpen(false)}
                title={editing ? 'تعديل دور' : 'دور جديد'}
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setDialogOpen(false)}>إلغاء</Button>
                        <Button type="submit" form="role-form" variant="primary" disabled={form.processing}>
                            {form.processing ? 'جارٍ الحفظ...' : 'حفظ'}
                        </Button>
                    </div>
                }
            >
                <form id="role-form" onSubmit={handleSubmit} className="space-y-4">
                    {!editing && (
                        <FormField label="رمز الدور (code)" htmlFor="role-code" required error={form.errors.code}>
                            <Input id="role-code" value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} placeholder="finance_viewer" />
                        </FormField>
                    )}
                    <FormField label="اسم الدور" htmlFor="role-name" required error={form.errors.name}>
                        <Input id="role-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    </FormField>
                    <FormField label="الوصف" htmlFor="role-desc" error={form.errors.description}>
                        <Input id="role-desc" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                    </FormField>
                    <FormField label="الصلاحيات" required error={form.errors.permissions}>
                        <div className="grid grid-cols-2 gap-3 pt-1">
                            {availablePermissions.map((perm) => (
                                <Checkbox
                                    key={perm}
                                    checked={form.data.permissions.includes(perm)}
                                    onChange={(checked) => togglePermission(perm, checked)}
                                    label={perm}
                                />
                            ))}
                        </div>
                    </FormField>
                </form>
            </Dialog>

            <ConfirmationDialog
                open={deleteTarget !== null}
                onClose={() => setDeleteTarget(null)}
                onConfirm={handleConfirmDelete}
                title="حذف الدور"
                message={`هل أنت متأكد من حذف الدور "${deleteTarget?.name ?? ''}"؟`}
                confirmLabel="حذف"
                destructive
            />
        </AppShell>
    );
}

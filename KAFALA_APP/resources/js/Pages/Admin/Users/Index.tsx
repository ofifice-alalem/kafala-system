import { useState, type FormEvent } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { Plus, Pencil, Search } from 'lucide-react';
import {
    Button,
    Card,
    DataTable,
    Dialog,
    EmptyState,
    FormField,
    Input,
    PageHeader,
    Pagination,
    Select,
    StatusBadge,
    Switch,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';

interface RoleOption {
    id: number;
    code: string;
    name: string;
}

interface AdminUserRow {
    id: number;
    role_id: number;
    name: string;
    username: string | null;
    email: string;
    phone: string | null;
    is_active: boolean;
    last_login_at: string | null;
    role?: RoleOption | null;
}

interface PaginatedUsers {
    data: AdminUserRow[];
    current_page: number;
    last_page: number;
    total: number;
}

interface UsersIndexProps {
    users: PaginatedUsers;
    roles: RoleOption[];
    filters: {
        search: string;
    };
}

export default function UsersIndex({ users, roles, filters }: UsersIndexProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<AdminUserRow | null>(null);

    const form = useForm({
        role_id: roles[0] ? String(roles[0].id) : '',
        name: '',
        username: '',
        email: '',
        password: '',
        phone: '',
        is_active: true,
    });

    const openCreate = () => {
        setEditing(null);
        form.reset();
        form.clearErrors();
        form.setData({
            role_id: roles[0] ? String(roles[0].id) : '',
            name: '',
            username: '',
            email: '',
            password: '',
            phone: '',
            is_active: true,
        });
        setDialogOpen(true);
    };

    const openEdit = (row: AdminUserRow) => {
        setEditing(row);
        form.clearErrors();
        form.setData({
            role_id: String(row.role_id),
            name: row.name,
            username: row.username ?? '',
            email: row.email,
            password: '',
            phone: row.phone ?? '',
            is_active: row.is_active,
        });
        setDialogOpen(true);
    };

    const handleSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get('/users', { search }, { preserveState: true, replace: true });
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (editing) {
            form.patch(`/users/${editing.id}`, {
                preserveScroll: true,
                onSuccess: () => setDialogOpen(false),
            });
        } else {
            form.post('/users', {
                preserveScroll: true,
                onSuccess: () => setDialogOpen(false),
            });
        }
    };

    const columns: Column<AdminUserRow>[] = [
        { key: 'name', header: 'الاسم', render: (row) => <span className="font-bold text-foreground">{row.name}</span> },
        { key: 'email', header: 'البريد / اسم المستخدم', render: (row) => (
            <div className="space-y-0.5">
                <p className="text-xs text-foreground" dir="ltr">{row.email}</p>
                {row.username && <p className="text-[11px] text-muted-foreground font-numeral" dir="ltr">{row.username}</p>}
            </div>
        ) },
        { key: 'role', header: 'الدور', render: (row) => row.role?.name ?? '—' },
        { key: 'status', header: 'الحالة', render: (row) => (
            <StatusBadge tone={row.is_active ? 'active' : 'error'} label={row.is_active ? 'نشط' : 'معطّل'} />
        ) },
        { key: 'actions', header: 'إجراءات', render: (row) => (
            <Button type="button" variant="outline" size="sm" onClick={() => openEdit(row)}>
                <Pencil className="h-3.5 w-3.5" />
                تعديل
            </Button>
        ) },
    ];

    return (
        <AppShell title="المستخدمون" activeNavId="users">
            <Head title="المستخدمون" />
            <PageHeader
                title="إدارة المستخدمين"
                subtitle="إنشاء وتعديل حسابات الموظفين والأدوار وحالة التفعيل."
                breadcrumb="الإدارة / المستخدمون"
                action={
                    <Button type="button" variant="primary" onClick={openCreate}>
                        <Plus className="h-4 w-4" />
                        مستخدم جديد
                    </Button>
                }
            />

            <Card className="theme-card p-5 space-y-5">
                <form onSubmit={handleSearch} className="flex flex-wrap items-center gap-3">
                    <div className="relative flex-1 min-w-[220px] max-w-sm">
                        <Search className="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="بحث بالاسم أو البريد أو اسم المستخدم..."
                            className="ps-9"
                        />
                    </div>
                    <Button type="submit" variant="secondary">بحث</Button>
                </form>

                {users.data.length === 0 ? (
                    <EmptyState
                        title="لا يوجد مستخدمون مطابقون"
                        description="جرّب تغيير عبارة البحث أو أضف مستخدماً جديداً."
                    />
                ) : (
                    <>
                        <DataTable columns={columns} data={users.data} rowKey={(row) => String(row.id)} />
                        <Pagination
                            page={users.current_page}
                            totalPages={users.last_page}
                            totalItems={users.total}
                            onPageChange={(page) => router.get('/users', { search, page }, { preserveState: true })}
                        />
                    </>
                )}
            </Card>

            <Dialog
                open={dialogOpen}
                onClose={() => setDialogOpen(false)}
                title={editing ? 'تعديل مستخدم' : 'مستخدم جديد'}
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setDialogOpen(false)}>إلغاء</Button>
                        <Button type="submit" form="user-form" variant="primary" disabled={form.processing}>
                            {form.processing ? 'جارٍ الحفظ...' : 'حفظ'}
                        </Button>
                    </div>
                }
            >
                <form id="user-form" onSubmit={handleSubmit} className="space-y-4">
                    <FormField label="الاسم الكامل" htmlFor="user-name" required error={form.errors.name}>
                        <Input id="user-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    </FormField>
                    <FormField label="البريد الإلكتروني" htmlFor="user-email" required error={form.errors.email}>
                        <Input id="user-email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                    </FormField>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <FormField label="اسم المستخدم" htmlFor="user-username" error={form.errors.username}>
                            <Input id="user-username" value={form.data.username} onChange={(e) => form.setData('username', e.target.value)} />
                        </FormField>
                        <FormField label="رقم الهاتف" htmlFor="user-phone" error={form.errors.phone}>
                            <Input id="user-phone" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} />
                        </FormField>
                    </div>
                    <FormField label="الدور" htmlFor="user-role" required error={form.errors.role_id}>
                        <Select
                            value={form.data.role_id}
                            onChange={(e) => form.setData('role_id', e.target.value)}
                            options={roles.map((r) => ({ value: String(r.id), label: r.name }))}
                        />
                    </FormField>
                    <FormField
                        label={editing ? 'كلمة مرور جديدة (اختياري)' : 'كلمة المرور'}
                        htmlFor="user-password"
                        required={!editing}
                        error={form.errors.password}
                    >
                        <Input id="user-password" type="password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
                    </FormField>
                    <FormField label="حالة الحساب" error={form.errors.is_active}>
                        <div className="pt-1">
                            <Switch
                                checked={form.data.is_active}
                                onChange={(checked) => form.setData('is_active', checked)}
                                label={form.data.is_active ? 'نشط' : 'معطّل'}
                            />
                        </div>
                    </FormField>
                </form>
            </Dialog>
        </AppShell>
    );
}

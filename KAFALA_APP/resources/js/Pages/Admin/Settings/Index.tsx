import { useState, type FormEvent } from 'react';
import { Head, useForm } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';
import {
    Button,
    Card,
    DataTable,
    Dialog,
    EmptyState,
    FormField,
    Input,
    PageHeader,
    StatusBadge,
    Switch,
    Tabs,
    type Column,
} from '@/Components/Mirage';
import { AppShell } from '@/Layouts/AppShell';

interface SettingRow {
    id: number;
    key: string;
    value: unknown;
    description: string | null;
}

interface PaymentMethodRow {
    id: number;
    name: string;
    is_active: boolean;
}

interface SettingsIndexProps {
    settings: SettingRow[];
    paymentMethods: PaymentMethodRow[];
}

export default function SettingsIndex({ settings, paymentMethods }: SettingsIndexProps) {
    const [activeTab, setActiveTab] = useState('general');
    const [editingSetting, setEditingSetting] = useState<SettingRow | null>(null);
    const [methodDialogOpen, setMethodDialogOpen] = useState(false);
    const [editingMethod, setEditingMethod] = useState<PaymentMethodRow | null>(null);

    const settingForm = useForm<{ value: string; code: string; symbol: string; description: string }>({
        value: '',
        code: '',
        symbol: '',
        description: '',
    });

    const methodForm = useForm({
        name: '',
        is_active: true,
    });

    const openEditSetting = (row: SettingRow) => {
        setEditingSetting(row);
        settingForm.clearErrors();
        if (row.key === 'currency' && typeof row.value === 'object' && row.value !== null) {
            const obj = row.value as { code?: string; symbol?: string };
            settingForm.setData({
                value: '',
                code: obj.code ?? '',
                symbol: obj.symbol ?? '',
                description: row.description ?? '',
            });
        } else {
            settingForm.setData({
                value: row.value !== null && row.value !== undefined ? String(row.value) : '',
                code: '',
                symbol: '',
                description: row.description ?? '',
            });
        }
    };

    const handleSettingSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!editingSetting) return;

        const payloadValue = editingSetting.key === 'currency'
            ? { code: settingForm.data.code, symbol: settingForm.data.symbol }
            : editingSetting.key === 'alert_months_before'
                ? Number(settingForm.data.value)
                : settingForm.data.value;

        settingForm.transform(() => ({
            value: payloadValue,
            description: settingForm.data.description,
        }));

        settingForm.patch(`/settings/${editingSetting.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditingSetting(null),
        });
    };

    const openCreateMethod = () => {
        setEditingMethod(null);
        methodForm.clearErrors();
        methodForm.setData({ name: '', is_active: true });
        setMethodDialogOpen(true);
    };

    const openEditMethod = (row: PaymentMethodRow) => {
        setEditingMethod(row);
        methodForm.clearErrors();
        methodForm.setData({ name: row.name, is_active: row.is_active });
        setMethodDialogOpen(true);
    };

    const handleMethodSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (editingMethod) {
            methodForm.patch(`/payment-methods/${editingMethod.id}`, {
                preserveScroll: true,
                onSuccess: () => setMethodDialogOpen(false),
            });
        } else {
            methodForm.post('/payment-methods', {
                preserveScroll: true,
                onSuccess: () => setMethodDialogOpen(false),
            });
        }
    };

    const settingColumns: Column<SettingRow>[] = [
        { key: 'key', header: 'المفتاح', render: (row) => <span className="font-numeral font-bold" dir="ltr">{row.key}</span> },
        { key: 'description', header: 'الوصف', render: (row) => row.description ?? '—' },
        { key: 'value', header: 'القيمة', render: (row) => (
            <span className="font-numeral text-xs" dir="ltr">
                {typeof row.value === 'object' ? JSON.stringify(row.value) : String(row.value)}
            </span>
        ) },
        { key: 'actions', header: 'إجراءات', render: (row) => (
            <Button type="button" variant="outline" size="sm" onClick={() => openEditSetting(row)}>
                <Pencil className="h-3.5 w-3.5" />
                تعديل
            </Button>
        ) },
    ];

    const methodColumns: Column<PaymentMethodRow>[] = [
        { key: 'name', header: 'الاسم', render: (row) => <span className="font-bold">{row.name}</span> },
        { key: 'status', header: 'الحالة', render: (row) => (
            <StatusBadge tone={row.is_active ? 'active' : 'error'} label={row.is_active ? 'نشطة' : 'معطّلة'} />
        ) },
        { key: 'actions', header: 'إجراءات', render: (row) => (
            <Button type="button" variant="outline" size="sm" onClick={() => openEditMethod(row)}>
                <Pencil className="h-3.5 w-3.5" />
                تعديل
            </Button>
        ) },
    ];

    return (
        <AppShell title="الإعدادات" activeNavId="settings">
            <Head title="الإعدادات" />
            <PageHeader
                title="الإعدادات العامة وطرق الدفع"
                subtitle="إدارة سياسات النظام وإعدادات الإيصالات وطرق الدفع المعتمدة."
                breadcrumb="الإدارة / الإعدادات"
                action={activeTab === 'payment-methods' ? (
                    <Button type="button" variant="primary" onClick={openCreateMethod}>
                        <Plus className="h-4 w-4" />
                        طريقة دفع جديدة
                    </Button>
                ) : undefined}
            />

            <Tabs
                activeId={activeTab}
                onChange={setActiveTab}
                items={[
                    {
                        id: 'general',
                        label: 'الإعدادات العامة',
                        content: (
                            <Card className="theme-card p-5 mt-4">
                                {settings.length === 0 ? (
                                    <EmptyState title="لا توجد إعدادات" />
                                ) : (
                                    <DataTable columns={settingColumns} data={settings} rowKey={(row) => String(row.id)} />
                                )}
                            </Card>
                        ),
                    },
                    {
                        id: 'payment-methods',
                        label: 'طرق الدفع',
                        content: (
                            <Card className="theme-card p-5 mt-4">
                                {paymentMethods.length === 0 ? (
                                    <EmptyState title="لا توجد طرق دفع" />
                                ) : (
                                    <DataTable columns={methodColumns} data={paymentMethods} rowKey={(row) => String(row.id)} />
                                )}
                            </Card>
                        ),
                    },
                ]}
            />

            <Dialog
                open={editingSetting !== null}
                onClose={() => setEditingSetting(null)}
                title={`تعديل الإعداد: ${editingSetting?.key ?? ''}`}
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setEditingSetting(null)}>إلغاء</Button>
                        <Button type="submit" form="setting-form" variant="primary" disabled={settingForm.processing}>
                            حفظ
                        </Button>
                    </div>
                }
            >
                <form id="setting-form" onSubmit={handleSettingSubmit} className="space-y-4">
                    {editingSetting?.key === 'currency' ? (
                        <div className="grid grid-cols-2 gap-4">
                            <FormField label="رمز العملة (ISO)" htmlFor="curr-code" required>
                                <Input id="curr-code" value={settingForm.data.code} onChange={(e) => settingForm.setData('code', e.target.value)} />
                            </FormField>
                            <FormField label="الرمز" htmlFor="curr-symbol" required>
                                <Input id="curr-symbol" value={settingForm.data.symbol} onChange={(e) => settingForm.setData('symbol', e.target.value)} />
                            </FormField>
                        </div>
                    ) : (
                        <FormField label="القيمة" htmlFor="setting-value" required error={settingForm.errors.value}>
                            <Input
                                id="setting-value"
                                type={editingSetting?.key === 'alert_months_before' ? 'number' : 'text'}
                                value={settingForm.data.value}
                                onChange={(e) => settingForm.setData('value', e.target.value)}
                            />
                        </FormField>
                    )}
                    <FormField label="الوصف" htmlFor="setting-desc" error={settingForm.errors.description}>
                        <Input id="setting-desc" value={settingForm.data.description} onChange={(e) => settingForm.setData('description', e.target.value)} />
                    </FormField>
                </form>
            </Dialog>

            <Dialog
                open={methodDialogOpen}
                onClose={() => setMethodDialogOpen(false)}
                title={editingMethod ? 'تعديل طريقة دفع' : 'طريقة دفع جديدة'}
                footer={
                    <div className="grid grid-cols-2 gap-3 w-full">
                        <Button type="button" variant="outline" onClick={() => setMethodDialogOpen(false)}>إلغاء</Button>
                        <Button type="submit" form="method-form" variant="primary" disabled={methodForm.processing}>
                            حفظ
                        </Button>
                    </div>
                }
            >
                <form id="method-form" onSubmit={handleMethodSubmit} className="space-y-4">
                    <FormField label="اسم طريقة الدفع" htmlFor="method-name" required error={methodForm.errors.name}>
                        <Input id="method-name" value={methodForm.data.name} onChange={(e) => methodForm.setData('name', e.target.value)} />
                    </FormField>
                    <FormField label="الحالة">
                        <div className="pt-1">
                            <Switch
                                checked={methodForm.data.is_active}
                                onChange={(checked) => methodForm.setData('is_active', checked)}
                                label={methodForm.data.is_active ? 'نشطة' : 'معطّلة'}
                            />
                        </div>
                    </FormField>
                </form>
            </Dialog>
        </AppShell>
    );
}

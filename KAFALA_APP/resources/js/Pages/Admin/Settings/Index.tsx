import { useEffect, useState, type FormEvent } from 'react';
import { Head, useForm } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';
import {
    ACCENT_PRESETS,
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
import {
    applyAccentById,
    applyTheme,
    applyVisualTheme,
    getInitialAccentId,
    getInitialDark,
    getInitialVisualTheme,
    onThemeChange,
    type VisualTheme,
} from '@/lib/theme';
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
    const [visualTheme, setVisualTheme] = useState<VisualTheme>(() => getInitialVisualTheme());
    const [accentId, setAccentId] = useState<string>(() => getInitialAccentId());
    const [isDark, setIsDark] = useState<boolean>(() => getInitialDark());

    useEffect(() => {
        return onThemeChange((nextDark) => {
            setIsDark((prev) => (prev === nextDark ? prev : nextDark));
        });
    }, []);

    const handleSelectVisualTheme = (next: VisualTheme) => {
        setVisualTheme(next);
        applyVisualTheme(next);
    };

    const handleSelectAccent = (id: string) => {
        setAccentId(id);
        applyAccentById(id, getInitialDark());
    };

    const handleSelectMode = (darkMode: boolean) => {
        setIsDark(darkMode);
        applyTheme(darkMode);
    };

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
                    {
                        id: 'appearance',
                        label: 'المظهر',
                        content: (
                            <Card className="theme-card p-6 mt-4 space-y-8">
                                <div className="space-y-3">
                                    <h3 className="text-sm font-bold text-foreground">الوضع اللوني</h3>
                                    <div className="flex flex-wrap gap-3">
                                        <Button
                                            type="button"
                                            variant={!isDark ? 'primary' : 'outline'}
                                            onClick={() => handleSelectMode(false)}
                                        >
                                            Light Editorial
                                        </Button>
                                        <Button
                                            type="button"
                                            variant={isDark ? 'primary' : 'outline'}
                                            onClick={() => handleSelectMode(true)}
                                        >
                                            Dark Obsidian
                                        </Button>
                                    </div>
                                </div>

                                <div className="space-y-3 pt-4 border-t border-border">
                                    <h3 className="text-sm font-bold text-foreground">الطراز البصري (الحواف)</h3>
                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 max-w-xl">
                                        <button
                                            type="button"
                                            onClick={() => handleSelectVisualTheme('modern')}
                                            className={`p-4 text-start border transition-colors cursor-pointer rounded-[var(--radius-control)] ${
                                                visualTheme === 'modern'
                                                    ? 'border-primary bg-primary-subtle text-foreground'
                                                    : 'border-border bg-card/50 text-muted-foreground hover:text-foreground'
                                            }`}
                                        >
                                            <p className="text-sm font-bold">Modern</p>
                                            <p className="text-xs mt-1">حواف حادة (0px) وطابع معماري مسطّح.</p>
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => handleSelectVisualTheme('legacy')}
                                            className={`p-4 text-start border transition-colors cursor-pointer rounded-[var(--radius-control)] ${
                                                visualTheme === 'legacy'
                                                    ? 'border-primary bg-primary-subtle text-foreground'
                                                    : 'border-border bg-card/50 text-muted-foreground hover:text-foreground'
                                            }`}
                                        >
                                            <p className="text-sm font-bold">Legacy</p>
                                            <p className="text-xs mt-1">حواف دائرية ناعمة وطابع زجاجي.</p>
                                        </button>
                                    </div>
                                </div>

                                <div className="space-y-3 pt-4 border-t border-border">
                                    <h3 className="text-sm font-bold text-foreground">اللون الأساسي</h3>
                                    <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                        {ACCENT_PRESETS.map((preset) => {
                                            const active = accentId === preset.id;
                                            return (
                                                <button
                                                    key={preset.id}
                                                    type="button"
                                                    onClick={() => handleSelectAccent(preset.id)}
                                                    className={`flex items-center gap-3 p-3 border text-start transition-colors cursor-pointer rounded-[var(--radius-control)] ${
                                                        active
                                                            ? 'border-primary bg-primary-subtle text-foreground'
                                                            : 'border-border bg-card/50 text-foreground hover:border-primary/50'
                                                    }`}
                                                >
                                                    <span
                                                        className="h-5 w-5 shrink-0 border border-border rounded-[var(--radius-badge)]"
                                                        style={{ backgroundColor: preset.hex }}
                                                    />
                                                    <span className="text-xs font-medium truncate">{preset.label}</span>
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>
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
                            <FormField
                                label="رمز العملة (ISO)"
                                htmlFor="curr-code"
                                required
                                error={(settingForm.errors as Record<string, string | undefined>)['value.code']}
                            >
                                <Input id="curr-code" value={settingForm.data.code} onChange={(e) => settingForm.setData('code', e.target.value)} />
                            </FormField>
                            <FormField
                                label="الرمز"
                                htmlFor="curr-symbol"
                                required
                                error={(settingForm.errors as Record<string, string | undefined>)['value.symbol']}
                            >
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

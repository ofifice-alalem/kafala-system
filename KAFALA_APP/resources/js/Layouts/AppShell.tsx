import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import {
    Baby,
    Bell,
    BarChart3,
    Coins,
    FileSignature,
    FileSpreadsheet,
    FileText,
    FolderKanban,
    Gift,
    HandHeart,
    Home,
    Landmark,
    Layers,
    LayoutDashboard,
    LogOut,
    Moon,
    Package,
    Receipt,
    ReceiptText,
    Settings,
    Shield,
    Split,
    Sun,
    Users,
    Wallet,
} from 'lucide-react';
import {
    AppLayout,
    Avatar,
    DropdownMenu,
    Footer,
    Header,
    IconButton,
    ToastContainer,
    type AlertVariant,
    type NavItem,
    type ToastItem,
} from '@/Components/Mirage';
import { GroupedSidebar, type NavGroup } from '@/Components/GroupedSidebar';
import {
    applyAccentById,
    applyTheme,
    applyVisualTheme,
    getInitialAccentId,
    getInitialDark,
    getInitialVisualTheme,
    onThemeChange,
} from '@/lib/theme';
import type { SharedPageProps } from '@/types';

interface ShellNavItem extends NavItem {
    href: string;
    group: string;
    adminOnly?: boolean;
    permission?: string;
}

const NAV_GROUP_ORDER: Array<{ id: string; label: string }> = [
    { id: 'general', label: 'عام' },
    { id: 'beneficiaries', label: 'الأسر والأيتام' },
    { id: 'sponsorships', label: 'الكفالات والكفلاء' },
    { id: 'finance', label: 'المالية والتحصيل والصرف' },
    { id: 'expenses', label: 'المصروفات التشغيلية' },
    { id: 'aid', label: 'المساعدات العينية' },
    { id: 'reports', label: 'التقارير' },
    { id: 'admin', label: 'الإدارة' },
];

const DEFAULT_NAV: ShellNavItem[] = [
    {
        id: 'dashboard',
        label: 'لوحة التحكم',
        href: '/dashboard',
        group: 'general',
        icon: <LayoutDashboard className="h-4 w-4" />,
    },
    {
        id: 'families',
        label: 'الأسر',
        href: '/families',
        group: 'beneficiaries',
        icon: <Home className="h-4 w-4" />,
        permission: 'families.view',
    },
    {
        id: 'orphans',
        label: 'الأيتام',
        href: '/orphans',
        group: 'beneficiaries',
        icon: <Baby className="h-4 w-4" />,
        permission: 'orphans.view',
    },
    {
        id: 'sponsors',
        label: 'الكفلاء',
        href: '/sponsors',
        group: 'sponsorships',
        icon: <HandHeart className="h-4 w-4" />,
        permission: 'sponsors.view',
    },
    {
        id: 'sponsorships',
        label: 'الكفالات',
        href: '/sponsorships',
        group: 'sponsorships',
        icon: <FileSignature className="h-4 w-4" />,
        permission: 'sponsorships.view',
    },
    {
        id: 'age-brackets',
        label: 'الفئات العمرية',
        href: '/age-brackets',
        group: 'sponsorships',
        icon: <Layers className="h-4 w-4" />,
        permission: 'age_brackets.view',
    },
    {
        id: 'sponsorship-rates',
        label: 'التسعيرات',
        href: '/sponsorship-rates',
        group: 'sponsorships',
        icon: <Coins className="h-4 w-4" />,
        permission: 'rates.view',
    },
    {
        id: 'alerts',
        label: 'التنبيهات',
        href: '/alerts',
        group: 'sponsorships',
        icon: <Bell className="h-4 w-4" />,
        permission: 'alerts.view',
    },
    {
        id: 'receipts',
        label: 'الإيصالات',
        href: '/receipts',
        group: 'finance',
        icon: <Receipt className="h-4 w-4" />,
        permission: 'receipts.view',
    },
    {
        id: 'allocations',
        label: 'التخصيصات',
        href: '/allocations',
        group: 'finance',
        icon: <Split className="h-4 w-4" />,
        permission: 'allocations.view',
    },
    {
        id: 'disbursements',
        label: 'الصرف',
        href: '/disbursements',
        group: 'finance',
        icon: <Wallet className="h-4 w-4" />,
        permission: 'disbursements.view',
    },
    {
        id: 'treasury',
        label: 'الخزينة',
        href: '/treasury',
        group: 'finance',
        icon: <Landmark className="h-4 w-4" />,
        permission: 'treasury.view',
    },
    {
        id: 'expense-categories',
        label: 'بنود المصروفات',
        href: '/expense-categories',
        group: 'expenses',
        icon: <FolderKanban className="h-4 w-4" />,
        permission: 'expense_categories.view',
    },
    {
        id: 'association-expenses',
        label: 'المصروفات',
        href: '/association-expenses',
        group: 'expenses',
        icon: <ReceiptText className="h-4 w-4" />,
        permission: 'expenses.view',
    },
    {
        id: 'expense-reports',
        label: 'تقارير المصروفات',
        href: '/association-expenses/reports',
        group: 'expenses',
        icon: <BarChart3 className="h-4 w-4" />,
        permission: 'expenses.view',
    },
    {
        id: 'in-kind-aid-types',
        label: 'أصناف المساعدات',
        href: '/in-kind-aid-types',
        group: 'aid',
        icon: <Package className="h-4 w-4" />,
        permission: 'aid.view',
    },
    {
        id: 'in-kind-aid',
        label: 'المساعدات العينية',
        href: '/in-kind-aid',
        group: 'aid',
        icon: <Gift className="h-4 w-4" />,
        permission: 'aid.view',
    },
    {
        id: 'reports',
        label: 'التقارير',
        href: '/reports/orphans',
        group: 'reports',
        icon: <FileSpreadsheet className="h-4 w-4" />,
        permission: 'reports.view',
    },
    {
        id: 'users',
        label: 'المستخدمون',
        href: '/users',
        group: 'admin',
        icon: <Users className="h-4 w-4" />,
        adminOnly: true,
    },
    {
        id: 'roles',
        label: 'الأدوار والصلاحيات',
        href: '/roles',
        group: 'admin',
        icon: <Shield className="h-4 w-4" />,
        adminOnly: true,
    },
    {
        id: 'settings',
        label: 'الإعدادات',
        href: '/settings',
        group: 'admin',
        icon: <Settings className="h-4 w-4" />,
        adminOnly: true,
    },
    {
        id: 'audit-logs',
        label: 'سجل المراجعة',
        href: '/audit-logs',
        group: 'admin',
        icon: <FileText className="h-4 w-4" />,
        adminOnly: true,
    },
];

const TOAST_DURATION_MS = 3600;

export interface AppShellProps {
    title: string;
    appName?: string;
    activeNavId?: string;
    headerActions?: React.ReactNode;
    children: React.ReactNode;
}

export const AppShell: React.FC<AppShellProps> = ({
    title,
    appName = 'KAFALA',
    activeNavId = 'dashboard',
    headerActions,
    children,
}) => {
    const { props } = usePage<SharedPageProps>();
    const user = props.auth?.user ?? null;
    const flash = props.flash ?? {};
    const isSystemAdmin = user?.role?.code === 'system_admin';

    const [mobileOpen, setMobileOpen] = useState(false);
    const [dark, setDark] = useState<boolean>(() => getInitialDark());
    const [toasts, setToasts] = useState<ToastItem[]>([]);

    const timersRef = useRef<Map<string, ReturnType<typeof setTimeout>>>(new Map());
    const lastFlashSignatureRef = useRef<string>('');
    const toastSeqRef = useRef<number>(0);

    useEffect(() => {
        applyTheme(dark);
        applyVisualTheme(getInitialVisualTheme());
        applyAccentById(getInitialAccentId(), dark);
    }, [dark]);

    useEffect(() => {
        return onThemeChange((nextDark) => {
            setDark((prev) => (prev === nextDark ? prev : nextDark));
        });
    }, []);

    const dismissToast = useCallback((id: string) => {
        const timer = timersRef.current.get(id);
        if (timer !== undefined) {
            clearTimeout(timer);
            timersRef.current.delete(id);
        }
        setToasts((prev) => prev.filter((item) => item.id !== id));
    }, []);

    useEffect(() => {
        const entries: Array<{ title: string; variant: AlertVariant }> = [];

        if (flash.success) {
            entries.push({ title: flash.success, variant: 'success' });
        }
        if (flash.error) {
            entries.push({ title: flash.error, variant: 'destructive' });
        }
        if (flash.warning) {
            entries.push({ title: flash.warning, variant: 'warning' });
        }
        if (flash.info) {
            entries.push({ title: flash.info, variant: 'info' });
        }

        if (entries.length === 0) {
            lastFlashSignatureRef.current = '';
            return;
        }

        const signature = JSON.stringify(entries);
        if (signature === lastFlashSignatureRef.current) {
            return;
        }
        lastFlashSignatureRef.current = signature;

        const created: ToastItem[] = entries.map((entry) => {
            toastSeqRef.current += 1;
            return {
                id: `toast-${toastSeqRef.current}`,
                title: entry.title,
                variant: entry.variant,
                durationMs: TOAST_DURATION_MS,
            };
        });

        setToasts((prev) => [...prev, ...created]);

        created.forEach((toast) => {
            const timer = setTimeout(() => {
                dismissToast(toast.id);
            }, toast.durationMs ?? TOAST_DURATION_MS);
            timersRef.current.set(toast.id, timer);
        });
    }, [flash.success, flash.error, flash.warning, flash.info, dismissToast]);

    useEffect(() => {
        const timers = timersRef.current;
        return () => {
            timers.forEach((timer) => clearTimeout(timer));
            timers.clear();
        };
    }, []);

    const navItems = useMemo(() => {
        const permissions = user?.permissions ?? [];
        const hasPerm = (perm: string) =>
            permissions.includes('*') || permissions.includes(perm);

        return DEFAULT_NAV.filter((item) => {
            if (item.adminOnly && !isSystemAdmin) {
                return false;
            }
            if (item.permission && !hasPerm(item.permission)) {
                return false;
            }
            return true;
        });
    }, [isSystemAdmin, user?.permissions]);

    const navGroups = useMemo<NavGroup[]>(() => {
        return NAV_GROUP_ORDER.map((group) => ({
            id: group.id,
            label: group.label,
            items: navItems
                .filter((item) => item.group === group.id)
                .map(({ id, label, href, icon }) => ({ id, label, href, icon })),
        })).filter((group) => group.items.length > 0);
    }, [navItems]);

    const handleSelectNav = (id: string) => {
        const target = navItems.find((item) => item.id === id);
        if (target) {
            router.visit(target.href);
        }
    };

    const handlePrefetchNav = (href: string) => {
        router.prefetch(href, { method: 'get' });
    };

    const userMenu = user ? (
        <DropdownMenu
            align="end"
            trigger={
                <button
                    type="button"
                    aria-label="قائمة الحساب"
                    className="inline-flex items-center gap-2 rounded-[var(--radius-control)] p-1 hover:bg-secondary/60 transition-colors cursor-pointer"
                >
                    <Avatar name={user.name} size="sm" />
                </button>
            }
            header={
                <div className="px-3 py-2 border-b border-border">
                    <p className="text-xs font-bold text-foreground truncate">{user.name}</p>
                    <p className="text-[11px] text-muted-foreground truncate mt-0.5">
                        {user.role?.name ?? user.email}
                    </p>
                </div>
            }
            items={[
                {
                    id: 'logout',
                    label: 'تسجيل الخروج',
                    icon: <LogOut className="h-4 w-4" />,
                    destructive: true,
                    onSelect: () => router.post('/logout'),
                },
            ]}
        />
    ) : null;

    return (
        <>
            <AppLayout
                sidebar={
                    <GroupedSidebar
                        brand={appName}
                        subtitle="منظومة كفالة الأيتام"
                        groups={navGroups}
                        activeId={activeNavId}
                        onSelect={handleSelectNav}
                        onPrefetch={handlePrefetchNav}
                        mobileOpen={mobileOpen}
                        onCloseMobile={() => setMobileOpen(false)}
                    />
                }
                header={
                    <Header
                        title={title}
                        onOpenMobileMenu={() => setMobileOpen(true)}
                        actions={
                            <>
                                {headerActions}
                                <IconButton
                                    variant="outline"
                                    size="sm"
                                    label={dark ? 'الوضع الفاتح' : 'الوضع الداكن'}
                                    onClick={() => setDark((prev) => !prev)}
                                >
                                    {dark ? <Sun className="h-4 w-4" /> : <Moon className="h-4 w-4" />}
                                </IconButton>
                                {userMenu}
                            </>
                        }
                    />
                }
                footer={<Footer text="منظومة كفالة الأيتام" />}
            >
                {children}
            </AppLayout>

            <ToastContainer toasts={toasts} onDismiss={dismissToast} />
        </>
    );
};

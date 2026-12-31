import React, { useEffect, useState } from 'react';
import { LayoutDashboard, Moon, Sun } from 'lucide-react';
import {
    AppLayout,
    Footer,
    Header,
    IconButton,
    Sidebar,
    type NavItem,
} from '@/Components/Mirage';

export interface AppShellProps {
    title: string;
    appName?: string;
    navItems?: NavItem[];
    activeNavId?: string;
    onSelectNav?: (id: string) => void;
    headerActions?: React.ReactNode;
    children: React.ReactNode;
}

const DEFAULT_NAV: NavItem[] = [
    {
        id: 'validation',
        label: 'التحقق من نظام التصميم',
        icon: <LayoutDashboard className="h-4 w-4" />,
    },
];

export const AppShell: React.FC<AppShellProps> = ({
    title,
    appName = 'KAFALA',
    navItems = DEFAULT_NAV,
    activeNavId = 'validation',
    onSelectNav,
    headerActions,
    children,
}) => {
    const [mobileOpen, setMobileOpen] = useState(false);
    const [dark, setDark] = useState(false);

    useEffect(() => {
        document.documentElement.classList.toggle('dark', dark);
    }, [dark]);

    return (
        <AppLayout
            sidebar={
                <Sidebar
                    brand={appName}
                    subtitle="منظومة كفالة الأيتام"
                    items={navItems}
                    activeId={activeNavId}
                    onSelect={(id) => onSelectNav?.(id)}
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
                                label="تبديل الوضع اللوني"
                                onClick={() => setDark((prev) => !prev)}
                            >
                                {dark ? <Sun className="h-4 w-4" /> : <Moon className="h-4 w-4" />}
                            </IconButton>
                        </>
                    }
                />
            }
            footer={<Footer text="منظومة كفالة الأيتام — بيئة التحضير والتحقق" />}
        >
            {children}
        </AppLayout>
    );
};

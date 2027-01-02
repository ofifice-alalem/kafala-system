import React, { useState } from 'react';
import { ChevronDown, X } from 'lucide-react';
import { cn, IconButton } from '@/Components/Mirage';

export interface GroupedNavItem {
    id: string;
    label: string;
    href: string;
    icon: React.ReactNode;
}

export interface NavGroup {
    id: string;
    label: string;
    items: GroupedNavItem[];
}

export interface GroupedSidebarProps {
    brand: string;
    subtitle?: string;
    groups: NavGroup[];
    activeId: string;
    onSelect: (id: string) => void;
    onPrefetch?: (href: string) => void;
    mobileOpen: boolean;
    onCloseMobile: () => void;
}

export const GroupedSidebar: React.FC<GroupedSidebarProps> = ({
    brand,
    subtitle,
    groups,
    activeId,
    onSelect,
    onPrefetch,
    mobileOpen,
    onCloseMobile,
}) => {
    const [collapsed, setCollapsed] = useState<Record<string, boolean>>({});

    const toggleGroup = (groupId: string) => {
        setCollapsed((prev) => ({
            ...prev,
            [groupId]: !prev[groupId],
        }));
    };

    const navContent = (
        <div className="flex flex-col h-full bg-sidebar text-sidebar-foreground border-l border-sidebar-border">
            <div className="px-5 py-5 border-b border-sidebar-border flex items-center justify-between">
                <div className="min-w-0">
                    <p className="font-numeral text-lg tracking-widest text-foreground truncate">
                        {brand}
                    </p>
                    {subtitle && (
                        <p className="text-[11px] text-muted-foreground mt-0.5 truncate">
                            {subtitle}
                        </p>
                    )}
                </div>
                <div className="lg:hidden">
                    <IconButton
                        variant="ghost"
                        size="sm"
                        label="إغلاق القائمة"
                        onClick={onCloseMobile}
                    >
                        <X className="h-4 w-4" />
                    </IconButton>
                </div>
            </div>

            <nav aria-label="القائمة الجانبية" className="flex-1 overflow-y-auto px-3 py-4 space-y-3">
                {groups.map((group, groupIndex) => {
                    const hasActive = group.items.some((item) => item.id === activeId);
                    const isCollapsed = Boolean(collapsed[group.id]) && !hasActive;

                    return (
                        <section
                            key={group.id}
                            aria-label={group.label}
                            className={cn(
                                'space-y-1',
                                groupIndex > 0 && 'border-t border-sidebar-border/60 pt-3',
                            )}
                        >
                            <button
                                type="button"
                                onClick={() => toggleGroup(group.id)}
                                aria-expanded={!isCollapsed}
                                className="w-full flex items-center justify-between px-3 py-1 text-[10.5px] font-bold tracking-wider text-muted-foreground/80 hover:text-foreground transition-colors cursor-pointer"
                            >
                                <span className="truncate">{group.label}</span>
                                <ChevronDown
                                    className={cn(
                                        'h-3.5 w-3.5 shrink-0 opacity-60 transition-transform duration-150',
                                        isCollapsed && 'rotate-90',
                                    )}
                                />
                            </button>

                            {!isCollapsed && (
                                <div className="space-y-0.5 pt-0.5">
                                    {group.items.map((item) => {
                                        const active = item.id === activeId;
                                        return (
                                            <button
                                                key={item.id}
                                                type="button"
                                                aria-current={active ? 'page' : undefined}
                                                onMouseEnter={() => onPrefetch?.(item.href)}
                                                onClick={() => {
                                                    onSelect(item.id);
                                                    onCloseMobile();
                                                }}
                                                className={cn(
                                                    'group relative w-full flex items-center gap-3 px-3 py-2 text-sm rounded-[var(--radius-control)] border transition-colors cursor-pointer text-start',
                                                    active
                                                        ? 'bg-primary-subtle text-primary-subtle-foreground border-primary-border font-semibold'
                                                        : 'border-transparent font-medium text-sidebar-foreground hover:bg-sidebar-accent/70 hover:text-foreground',
                                                )}
                                            >
                                                {active && (
                                                    <span
                                                        aria-hidden="true"
                                                        className="absolute start-0 top-0 bottom-0 w-0.5 bg-primary"
                                                    />
                                                )}
                                                <span
                                                    className={cn(
                                                        'shrink-0 transition-colors',
                                                        active
                                                            ? 'text-primary'
                                                            : 'text-muted-foreground group-hover:text-foreground',
                                                    )}
                                                >
                                                    {item.icon}
                                                </span>
                                                <span className="truncate">{item.label}</span>
                                            </button>
                                        );
                                    })}
                                </div>
                            )}
                        </section>
                    );
                })}
            </nav>
        </div>
    );

    return (
        <>
            <aside className="hidden lg:block w-64 shrink-0 sticky top-0 h-screen">
                {navContent}
            </aside>
            {mobileOpen && (
                <div className="fixed inset-0 z-50 lg:hidden flex">
                    <div className="fixed inset-0 bg-overlay/65" onClick={onCloseMobile} />
                    <aside className="relative z-10 w-64 h-full">{navContent}</aside>
                </div>
            )}
        </>
    );
};

import React from 'react';
import { Menu, X } from 'lucide-react';
import { cn } from '../../src/lib/utils';
import { IconButton } from '../ui';

/* ---------- Sidebar ---------- */
export interface NavItem {
  id: string;
  label: string;
  icon: React.ReactNode;
}

export interface SidebarProps {
  brand: string;
  subtitle?: string;
  items: NavItem[];
  activeId: string;
  onSelect: (id: string) => void;
  mobileOpen: boolean;
  onCloseMobile: () => void;
}

export const Sidebar: React.FC<SidebarProps> = ({
  brand,
  subtitle,
  items,
  activeId,
  onSelect,
  mobileOpen,
  onCloseMobile,
}) => {
  const navContent = (
    <div className="flex flex-col h-full bg-sidebar text-sidebar-foreground border-l border-sidebar-border">
      <div className="px-5 py-5 border-b border-sidebar-border flex items-center justify-between">
        <div>
          <p className="font-numeral text-lg tracking-widest text-foreground">{brand}</p>
          {subtitle && <p className="text-[11px] text-muted-foreground mt-0.5">{subtitle}</p>}
        </div>
        <div className="lg:hidden">
          <IconButton variant="ghost" size="sm" label="إغلاق القائمة" onClick={onCloseMobile}>
            <X className="h-4 w-4" />
          </IconButton>
        </div>
      </div>

      <nav className="flex-1 overflow-y-auto p-3 space-y-1">
        {items.map((item) => {
          const active = item.id === activeId;
          return (
            <button
              key={item.id}
              type="button"
              onClick={() => {
                onSelect(item.id);
                onCloseMobile();
              }}
              className={cn(
                'w-full flex items-center gap-3 px-3 py-2.5 text-sm font-medium rounded-[var(--radius-control)] transition-colors border',
                active
                  ? 'bg-primary-subtle text-primary-subtle-foreground border-primary-border'
                  : 'border-transparent text-sidebar-foreground hover:bg-sidebar-accent hover:text-foreground'
              )}
            >
              <span className="shrink-0">{item.icon}</span>
              <span className="truncate">{item.label}</span>
            </button>
          );
        })}
      </nav>
    </div>
  );

  return (
    <>
      <aside className="hidden lg:block w-64 shrink-0 sticky top-0 h-screen">{navContent}</aside>
      {mobileOpen && (
        <div className="fixed inset-0 z-50 lg:hidden flex">
          <div className="fixed inset-0 bg-overlay/65" onClick={onCloseMobile} />
          <aside className="relative z-10 w-64 h-full">{navContent}</aside>
        </div>
      )}
    </>
  );
};

/* ---------- Header ---------- */
export interface HeaderProps {
  onOpenMobileMenu: () => void;
  title: string;
  actions?: React.ReactNode;
}

export const Header: React.FC<HeaderProps> = ({ onOpenMobileMenu, title, actions }) => (
  <header className="sticky top-0 z-30 h-16 px-4 sm:px-6 border-b border-border bg-background/85 backdrop-blur-md flex items-center justify-between gap-4">
    <div className="flex items-center gap-3 min-w-0">
      <div className="lg:hidden">
        <IconButton variant="outline" size="sm" label="فتح القائمة" onClick={onOpenMobileMenu}>
          <Menu className="h-4 w-4" />
        </IconButton>
      </div>
      <p className="text-sm font-bold text-foreground truncate">{title}</p>
    </div>
    {actions && <div className="flex items-center gap-2 shrink-0">{actions}</div>}
  </header>
);

/* ---------- PageHeader ---------- */
export interface PageHeaderProps {
  title: string;
  subtitle?: string;
  breadcrumb?: string;
  action?: React.ReactNode;
}

export const PageHeader: React.FC<PageHeaderProps> = ({ title, subtitle, breadcrumb, action }) => (
  <div className="flex flex-wrap items-end justify-between gap-4 pb-6 border-b border-border mb-6">
    <div>
      {breadcrumb && <p className="text-xs text-muted-foreground mb-1">{breadcrumb}</p>}
      <h1 className="text-2xl font-bold text-foreground tracking-tight">{title}</h1>
      {subtitle && <p className="text-sm text-muted-foreground mt-1">{subtitle}</p>}
    </div>
    {action && <div className="flex items-center gap-2">{action}</div>}
  </div>
);

/* ---------- MainContent ---------- */
export const MainContent: React.FC<{ children: React.ReactNode; className?: string }> = ({ children, className }) => (
  <main className={cn('flex-1 w-full max-w-[1600px] mx-auto px-5 sm:px-8 py-6', className)}>{children}</main>
);

/* ---------- Footer ---------- */
export const Footer: React.FC<{ text: string }> = ({ text }) => (
  <footer className="border-t border-border px-6 py-4 text-xs text-muted-foreground flex flex-wrap items-center justify-between gap-2">
    <span>{text}</span>
    <span className="font-numeral">MIRAGE v0.1</span>
  </footer>
);

/* ---------- AppLayout ---------- */
export interface AppLayoutProps {
  sidebar: React.ReactNode;
  header: React.ReactNode;
  footer?: React.ReactNode;
  children: React.ReactNode;
}

export const AppLayout: React.FC<AppLayoutProps> = ({ sidebar, header, footer, children }) => (
  <div className="min-h-screen flex">
    {sidebar}
    <div className="flex-1 min-w-0 flex flex-col min-h-screen">
      {header}
      <MainContent>{children}</MainContent>
      {footer}
    </div>
  </div>
);

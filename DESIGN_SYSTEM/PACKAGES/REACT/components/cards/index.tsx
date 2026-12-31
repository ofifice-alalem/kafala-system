import React from 'react';
import { cn } from '../../src/lib/utils';
import { StatusBadge, type StatusTone } from '../data-display';

/* ---------- StatCard (KPI) ---------- */
export interface StatCardProps {
  label: string;
  value: string;
  delta?: string;
  deltaTone?: StatusTone;
  watermark?: string;
  className?: string;
}

export const StatCard: React.FC<StatCardProps> = ({
  label,
  value,
  delta,
  deltaTone = 'active',
  watermark,
  className,
}) => (
  <div className={cn('theme-card relative overflow-hidden p-6 flex flex-col justify-between min-h-[144px]', className)}>
    {watermark && (
      <span
        aria-hidden="true"
        className="hero-numeral absolute bottom-2 left-4 text-5xl leading-none select-none pointer-events-none opacity-75"
      >
        {watermark}
      </span>
    )}
    <div className="flex items-center justify-between gap-2 relative z-10">
      <p className="text-xs font-medium text-muted-foreground tracking-wide">{label}</p>
      {delta && <StatusBadge tone={deltaTone} label={delta} />}
    </div>
    <p dir="ltr" className="font-numeral text-4xl text-foreground mt-6 relative z-10 text-right leading-none">{value}</p>
  </div>
);

/* ---------- ConnectedKpiBar (single bar divided by hairline columns) ---------- */
export interface ConnectedKpiItem {
  label: string;
  value: string;
  caption?: string;
  delta?: string;
  deltaTone?: StatusTone;
}

export interface ConnectedKpiBarProps {
  items: ConnectedKpiItem[];
  className?: string;
}

export const ConnectedKpiBar: React.FC<ConnectedKpiBarProps> = ({ items, className }) => (
  <div
    className={cn(
      'theme-card grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 lg:divide-x lg:divide-x-reverse divide-border overflow-hidden',
      className
    )}
  >
    {items.map((item, idx) => (
      <div
        key={item.label}
        className={cn(
          'p-6 flex flex-col justify-between gap-4 min-h-[132px] transition-colors hover:bg-secondary/30',
          idx >= 2 && 'sm:border-t lg:border-t-0 border-border',
          idx % 2 === 1 && 'sm:border-r lg:border-r-0 border-border'
        )}
      >
        <div className="flex items-center justify-between gap-2">
          <p className="text-xs font-medium text-muted-foreground tracking-wide">{item.label}</p>
          {item.delta && <StatusBadge tone={item.deltaTone ?? 'active'} label={item.delta} />}
        </div>
        <p dir="ltr" className="font-numeral text-[2.15rem] leading-none text-foreground text-right">{item.value}</p>
        {item.caption && <p className="text-[11px] text-muted-foreground">{item.caption}</p>}
      </div>
    ))}
  </div>
);

/* ---------- OpenKpiStrip (borderless / unboxed directly on canvas) ---------- */
export const OpenKpiStrip: React.FC<ConnectedKpiBarProps> = ({ items, className }) => (
  <div
    className={cn(
      'grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 py-2 divide-y sm:divide-y-0 lg:divide-x lg:divide-x-reverse divide-border/70',
      className
    )}
  >
    {items.map((item, idx) => (
      <div
        key={item.label}
        className={cn(
          'py-5 px-6 first:pr-2 last:pl-2 flex flex-col justify-between gap-4 min-h-[120px]',
          idx >= 2 && 'sm:border-t lg:border-t-0 border-border/70',
          idx % 2 === 1 && 'sm:border-r lg:border-r-0 border-border/70'
        )}
      >
        <div className="flex items-center justify-between gap-2">
          <p className="text-xs font-medium text-muted-foreground tracking-wide">{item.label}</p>
          {item.delta && <StatusBadge tone={item.deltaTone ?? 'active'} label={item.delta} />}
        </div>
        <p dir="ltr" className="font-numeral text-4xl leading-none text-foreground text-right">{item.value}</p>
        {item.caption && <p className="text-[11px] text-muted-foreground">{item.caption}</p>}
      </div>
    ))}
  </div>
);

/* ---------- ContentCard ---------- */
export interface ContentCardProps {
  title: string;
  subtitle?: string;
  action?: React.ReactNode;
  children: React.ReactNode;
  className?: string;
}

export const ContentCard: React.FC<ContentCardProps> = ({ title, subtitle, action, children, className }) => (
  <section className={cn('theme-card overflow-hidden', className)}>
    <div className="flex flex-wrap items-center justify-between gap-3 px-5 py-4 border-b border-border">
      <div>
        <h3 className="text-sm font-bold text-foreground">{title}</h3>
        {subtitle && <p className="text-xs text-muted-foreground mt-0.5">{subtitle}</p>}
      </div>
      {action && <div>{action}</div>}
    </div>
    <div className="p-5">{children}</div>
  </section>
);

/* ---------- InfoCard ---------- */
export interface InfoCardProps {
  title: string;
  items: { label: string; value: React.ReactNode }[];
  className?: string;
}

export const InfoCard: React.FC<InfoCardProps> = ({ title, items, className }) => (
  <div className={cn('theme-card p-5 space-y-3', className)}>
    <h4 className="text-xs font-bold text-muted-foreground tracking-wide uppercase">{title}</h4>
    <dl className="divide-y divide-border">
      {items.map((item) => (
        <div key={item.label} className="flex items-center justify-between gap-4 py-2.5 text-sm">
          <dt className="text-muted-foreground">{item.label}</dt>
          <dd className="text-foreground font-medium text-left">{item.value}</dd>
        </div>
      ))}
    </dl>
  </div>
);

/* ---------- SummaryCard ---------- */
export interface SummaryCardProps {
  label: string;
  amount: string;
  caption?: string;
  className?: string;
}

export const SummaryCard: React.FC<SummaryCardProps> = ({ label, amount, caption, className }) => (
  <div className={cn('theme-card p-4 flex items-center justify-between gap-4', className)}>
    <div>
      <p className="text-xs text-muted-foreground">{label}</p>
      {caption && <p className="text-xs text-foreground/75 mt-1">{caption}</p>}
    </div>
    <p className="font-numeral text-xl text-foreground">{amount}</p>
  </div>
);

/* ---------- ServiceStatusCard ---------- */
export interface ServiceStatusCardProps {
  name: string;
  status: StatusTone;
  statusLabel: string;
  meta?: string;
}

export const ServiceStatusCard: React.FC<ServiceStatusCardProps> = ({ name, status, statusLabel, meta }) => (
  <div className="theme-card p-4 flex items-center justify-between gap-3">
    <div>
      <p className="text-sm font-bold text-foreground">{name}</p>
      {meta && <p className="text-xs text-muted-foreground font-numeral mt-0.5">{meta}</p>}
    </div>
    <StatusBadge tone={status} label={statusLabel} />
  </div>
);

/* ---------- MediaCard (title+body | image+title | image+title+body) ---------- */
export interface MediaCardProps {
  title: string;
  body?: React.ReactNode;
  image?: React.ReactNode;
  meta?: string;
  action?: React.ReactNode;
  className?: string;
}

export const MediaCard: React.FC<MediaCardProps> = ({ title, body, image, meta, action, className }) => (
  <article
    className={cn(
      'theme-card overflow-hidden flex flex-col h-full transition-colors hover:border-primary/40',
      className
    )}
  >
    {image && (
      <div className="aspect-[16/10] w-full overflow-hidden border-b border-border bg-secondary/40 shrink-0">
        {image}
      </div>
    )}
    <div className="p-6 flex-1 flex flex-col">
      <div className="flex items-start justify-between gap-3">
        <h3 className="text-[15px] font-bold text-foreground leading-snug">{title}</h3>
        {meta && (
          <span className="font-numeral text-xs text-muted-foreground shrink-0 pt-0.5" dir="ltr">
            {meta}
          </span>
        )}
      </div>
      {body && <div className="text-sm text-muted-foreground leading-relaxed mt-3">{body}</div>}
      {action && (
        <div className="mt-auto pt-4 mt-5 border-t border-border/60 flex items-center justify-between gap-3">
          {action}
        </div>
      )}
    </div>
  </article>
);

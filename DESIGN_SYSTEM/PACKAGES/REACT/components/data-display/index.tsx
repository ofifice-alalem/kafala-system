import React from 'react';
import { cn } from '../../src/lib/utils';
import { AlertCircle, Check, ChevronLeft, ChevronRight, Inbox, Loader2, Minus, X } from 'lucide-react';
import { Button } from '../ui';

/* ---------- StatusBadge (unboxed high-contrast ink by default) ---------- */
export type StatusTone = 'active' | 'warning' | 'info' | 'error';

export interface StatusBadgeProps {
  tone: StatusTone;
  label: string;
  boxed?: boolean;
  className?: string;
}

const unboxedTone: Record<StatusTone, string> = {
  active: 'text-status-active',
  warning: 'text-status-warning',
  info: 'text-status-info',
  error: 'text-status-error',
};

const boxedTone: Record<StatusTone, string> = {
  active: 'bg-success-subtle text-success-subtle-foreground border border-success-border',
  warning: 'bg-warning-subtle text-warning-subtle-foreground border border-warning-border',
  info: 'bg-info-subtle text-info-subtle-foreground border border-info-border',
  error: 'bg-destructive-subtle text-destructive-subtle-foreground border border-destructive-border',
};

export const StatusBadge: React.FC<StatusBadgeProps> = ({ tone, label, boxed = false, className }) => (
  <span
    className={cn(
      'inline-flex items-center gap-1.5 text-xs font-bold whitespace-nowrap',
      boxed ? cn('px-2 py-0.5 rounded-[var(--radius-badge)]', boxedTone[tone]) : unboxedTone[tone],
      className
    )}
  >
    <span className="h-1.5 w-1.5 rounded-[var(--radius-badge)] bg-current shrink-0" />
    <span dir="auto">{label}</span>
  </span>
);

/* ---------- DataTable ---------- */
export interface Column<T> {
  key: string;
  header: string;
  align?: 'start' | 'center' | 'end';
  render: (row: T) => React.ReactNode;
}

export interface DataTableProps<T> {
  columns: Column<T>[];
  data: T[];
  rowKey: (row: T) => string;
  loading?: boolean;
  emptyTitle?: string;
  emptyDescription?: string;
}

export function DataTable<T>({
  columns,
  data,
  rowKey,
  loading = false,
  emptyTitle = 'لا توجد بيانات',
  emptyDescription = 'لم يتم العثور على سجلات مطابقة.',
}: DataTableProps<T>) {
  if (loading) return <LoadingState label="جاري تحميل السجلات..." />;
  if (data.length === 0) return <EmptyState title={emptyTitle} description={emptyDescription} />;

  return (
    <div className="w-full overflow-x-auto">
      <table className="w-full border-collapse text-sm">
        <thead>
          <tr className="border-b border-border bg-transparent text-muted-foreground">
            {columns.map((col) => (
              <th
                key={col.key}
                className={cn(
                  'px-4 py-3 text-xs font-bold tracking-wide whitespace-nowrap',
                  col.align === 'center' ? 'text-center' : col.align === 'end' ? 'text-left' : 'text-right'
                )}
              >
                {col.header}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {data.map((row, idx) => (
            <tr
              key={rowKey(row)}
              className={cn(
                'border-b border-border transition-colors table-row-hover',
                idx % 2 === 1 && 'table-row-alt'
              )}
            >
              {columns.map((col) => (
                <td
                  key={col.key}
                  className={cn(
                    'px-4 py-3 text-foreground whitespace-nowrap',
                    col.align === 'center' ? 'text-center' : col.align === 'end' ? 'text-left' : 'text-right'
                  )}
                >
                  {col.render(row)}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

/* ---------- Pagination ---------- */
export interface PaginationProps {
  page: number;
  totalPages: number;
  totalItems: number;
  onPageChange: (page: number) => void;
}

export const Pagination: React.FC<PaginationProps> = ({ page, totalPages, totalItems, onPageChange }) => (
  <div className="flex flex-wrap items-center justify-between gap-3 pt-4 text-xs text-muted-foreground">
    <p>
      إجمالي السجلات: <span className="font-numeral text-foreground font-bold">{totalItems}</span>
    </p>
    <div className="flex items-center gap-1.5">
      <Button
        variant="outline"
        size="sm"
        disabled={page <= 1}
        onClick={() => onPageChange(page - 1)}
        aria-label="الصفحة السابقة"
      >
        <ChevronRight className="h-3.5 w-3.5" />
        السابق
      </Button>
      <span className="px-3 font-numeral text-foreground">
        {page} / {totalPages}
      </span>
      <Button
        variant="outline"
        size="sm"
        disabled={page >= totalPages}
        onClick={() => onPageChange(page + 1)}
        aria-label="الصفحة التالية"
      >
        التالي
        <ChevronLeft className="h-3.5 w-3.5" />
      </Button>
    </div>
  </div>
);

/* ---------- EmptyState ---------- */
export interface EmptyStateProps {
  title: string;
  description?: string;
  action?: React.ReactNode;
}

export const EmptyState: React.FC<EmptyStateProps> = ({ title, description, action }) => (
  <div className="flex flex-col items-center justify-center py-12 px-4 text-center border border-dashed border-border">
    <Inbox className="h-8 w-8 text-muted-foreground mb-3" />
    <p className="text-sm font-bold text-foreground">{title}</p>
    {description && <p className="text-xs text-muted-foreground mt-1 max-w-sm">{description}</p>}
    {action && <div className="mt-4">{action}</div>}
  </div>
);

/* ---------- LoadingState ---------- */
export const LoadingState: React.FC<{ label?: string }> = ({ label = 'جاري التحميل...' }) => (
  <div className="flex items-center justify-center gap-2.5 py-12 text-sm text-muted-foreground border border-border">
    <Loader2 className="h-4 w-4 animate-spin text-primary" />
    <span>{label}</span>
  </div>
);

/* ---------- SponsorLineTimeline (straight horizontal line with month circles, multi-orphan) ---------- */
export interface OrphanTimelineRow {
  id: string;
  orphanName: string;
  age: string;
  months: MonthlyTimelineItem[];
}

export interface SponsorLineTimelineProps {
  sponsorName: string;
  year: string;
  rows: OrphanTimelineRow[];
  className?: string;
}

const circleToneStyle: Record<MonthStatus, { circle: string; tint: string; icon: string }> = {
  paid: {
    circle: 'border-status-active text-status-active',
    tint: 'bg-status-active/15',
    icon: 'text-status-active',
  },
  missed: {
    circle: 'border-status-error text-status-error',
    tint: 'bg-status-error/15',
    icon: 'text-status-error',
  },
  partial: {
    circle: 'border-status-warning text-status-warning',
    tint: 'bg-status-warning/15',
    icon: 'text-status-warning',
  },
  upcoming: {
    circle: 'border-border border-dashed text-muted-foreground/60',
    tint: 'bg-transparent',
    icon: 'text-muted-foreground/50',
  },
};

export const SponsorLineTimeline: React.FC<SponsorLineTimelineProps> = ({
  sponsorName,
  year,
  rows,
  className,
}) => (
  <section className={cn('theme-card overflow-hidden', className)}>
    {/* Sponsor Header */}
    <div className="px-6 py-4 border-b border-border flex flex-wrap items-center justify-between gap-3">
      <div>
        <h3 className="text-base font-bold text-foreground">{sponsorName}</h3>
        <p className="text-xs text-muted-foreground mt-0.5">عدد الأيتام المكفولين: {rows.length}</p>
      </div>
      <span className="font-numeral text-xs border border-border px-2.5 py-1 text-foreground" dir="ltr">
        {year}
      </span>
    </div>

    {/* Orphan Rows — straight horizontal line cleanly behind opaque circle nodes */}
    <div className="divide-y divide-border overflow-x-auto">
      {rows.map((row) => (
        <div key={row.id} className="px-6 py-6 flex flex-col lg:flex-row lg:items-center gap-6 min-w-[860px]">
          {/* Orphan name & age */}
          <div className="lg:w-48 shrink-0 space-y-1">
            <p className="text-sm font-bold text-foreground">{row.orphanName}</p>
            <p className="text-xs text-muted-foreground">{row.age}</p>
          </div>

          {/* Straight line + 12 opaque circles */}
          <div className="relative flex-1 grid grid-cols-12 items-center">
            {/* Connecting straight line centered precisely with the circles */}
            <span
              aria-hidden="true"
              className="absolute right-[4.16%] left-[4.16%] top-1/2 -translate-y-1/2 h-[2px] bg-border z-0"
            />

            {row.months.map((m) => {
              const style = circleToneStyle[m.status];
              const { Icon } = monthMarkMeta[m.status];
              return (
                <div key={m.month} className="relative z-10 flex flex-col items-center gap-2">
                  <span dir="ltr" className="font-numeral text-[11px] font-medium text-muted-foreground">
                    {String(m.month).padStart(2, '0')}
                  </span>

                  {/* Opaque outer circle blocks the line cleanly in both Light & Dark */}
                  <span
                    className={cn(
                      'relative h-8 w-8 rounded-full border-2 bg-background overflow-hidden flex items-center justify-center transition-transform hover:scale-110',
                      style.circle
                    )}
                    title={`شهر ${m.month} — ${m.amount}`}
                  >
                    <span aria-hidden="true" className={cn('absolute inset-0', style.tint)} />
                    <Icon className={cn('relative z-10 h-3.5 w-3.5 stroke-[2.5]', style.icon)} />
                  </span>

                  <span
                    dir="ltr"
                    className={cn(
                      'font-numeral text-[11px] font-semibold',
                      m.status === 'upcoming' ? 'text-muted-foreground/50' : 'text-foreground'
                    )}
                  >
                    {m.amount}
                  </span>
                </div>
              );
            })}
          </div>
        </div>
      ))}
    </div>
  </section>
);

/* ---------- SponsorStemTimeline (Month name circle → vertical line → paid amount) ---------- */
const ARABIC_SHORT_MONTHS = [
  'يناير',
  'فبراير',
  'مارس',
  'أبريل',
  'مايو',
  'يونيو',
  'يوليو',
  'أغسطس',
  'سبتمبر',
  'أكتوبر',
  'نوفمبر',
  'ديسمبر',
];

const stemLineColor: Record<MonthStatus, string> = {
  paid: 'bg-status-active/55',
  missed: 'bg-status-error/55',
  partial: 'bg-status-warning/55',
  upcoming: 'bg-border',
};

const stemTextColor: Record<MonthStatus, string> = {
  paid: 'text-status-active',
  missed: 'text-status-error',
  partial: 'text-status-warning',
  upcoming: 'text-muted-foreground/55',
};

export const SponsorStemTimeline: React.FC<SponsorLineTimelineProps> = ({
  sponsorName,
  year,
  rows,
  className,
}) => (
  <section className={cn('theme-card overflow-hidden', className)}>
    {/* Sponsor Header */}
    <div className="px-6 py-4 border-b border-border flex flex-wrap items-center justify-between gap-3">
      <div>
        <h3 className="text-base font-bold text-foreground">{sponsorName}</h3>
        <p className="text-xs text-muted-foreground mt-0.5">عدد الأيتام المكفولين: {rows.length}</p>
      </div>
      <div className="flex flex-wrap items-center gap-4 text-[11px] text-muted-foreground">
        <span className="inline-flex items-center gap-1.5">
          <span className="h-2.5 w-2.5 rounded-full border-2 border-status-active bg-status-active/20" />
          مدفوع
        </span>
        <span className="inline-flex items-center gap-1.5">
          <span className="h-2.5 w-2.5 rounded-full border-2 border-status-warning bg-status-warning/20" />
          جزئي
        </span>
        <span className="inline-flex items-center gap-1.5">
          <span className="h-2.5 w-2.5 rounded-full border-2 border-status-error bg-status-error/20" />
          مفقود
        </span>
        <span className="inline-flex items-center gap-1.5">
          <span className="h-2.5 w-2.5 rounded-full border-2 border-dashed border-border" />
          لم يحن بعد
        </span>
        <span className="font-numeral text-xs border border-border px-2.5 py-1 text-foreground" dir="ltr">
          {year}
        </span>
      </div>
    </div>

    {/* Orphan Rows — month name in small circle, vertical stem line underneath, amount below */}
    <div className="divide-y divide-border overflow-x-auto">
      {rows.map((row) => (
        <div key={row.id} className="px-6 py-6 flex flex-col lg:flex-row lg:items-start gap-6 min-w-[900px]">
          <div className="lg:w-48 shrink-0 space-y-1.5 lg:pt-2">
            <p className="text-sm font-bold text-foreground">{row.orphanName}</p>
            <div className="flex items-center gap-2 text-xs text-muted-foreground">
              <span>{row.age}</span>
              <span className="h-1 w-1 rounded-full bg-border" aria-hidden="true" />
              <span dir="ltr" className="font-numeral text-foreground/85 font-semibold">
                {row.months.filter((x) => x.status === 'paid').length}/12
              </span>
            </div>
          </div>

          <div className="relative flex-1 grid grid-cols-12 items-start">
            {/* Subtle horizontal timeline connector behind the opaque month circles */}
            <span
              aria-hidden="true"
              className="absolute right-[4.16%] left-[4.16%] top-[22px] h-px bg-border z-0"
            />
            {row.months.map((m) => {
              const style = circleToneStyle[m.status];
              const monthNum = String(m.month).padStart(2, '0');
              const shortName = ARABIC_SHORT_MONTHS[(m.month - 1) % 12] ?? monthNum;
              return (
                <div key={m.month} className="relative z-10 flex flex-col items-center group">
                  {/* Small opaque circle containing month number */}
                  <span
                    className={cn(
                      'relative h-11 w-11 rounded-full border-2 bg-background overflow-hidden flex items-center justify-center font-numeral text-xs font-bold transition-transform duration-150 group-hover:scale-110',
                      style.circle
                    )}
                    title={`${shortName} ${year}`}
                    dir="ltr"
                  >
                    <span aria-hidden="true" className={cn('absolute inset-0', style.tint)} />
                    <span className="relative z-10 leading-none">{monthNum}</span>
                  </span>

                  {/* Connecting vertical stem */}
                  <span
                    aria-hidden="true"
                    className={cn(
                      'w-[2px] h-6 transition-all duration-150 group-hover:h-7',
                      m.status === 'upcoming'
                        ? 'border-r-2 border-dashed border-border bg-transparent'
                        : stemLineColor[m.status]
                    )}
                  />

                  {/* Small anchor dot */}
                  <span
                    aria-hidden="true"
                    className={cn(
                      'h-1.5 w-1.5 rounded-full',
                      m.status === 'upcoming' ? 'bg-border' : stemLineColor[m.status]
                    )}
                  />

                  {/* Price / status mark underneath */}
                  <div className="mt-2 flex flex-col items-center gap-1 leading-none">
                    {m.status === 'missed' ? (
                      <span
                        className="inline-flex items-center justify-center text-status-error"
                        title="لم يتم الدفع"
                        aria-label="لم يتم الدفع"
                      >
                        <X className="h-3.5 w-3.5 stroke-[2.75]" />
                      </span>
                    ) : m.status === 'paid' ? (
                      <span dir="ltr" className={cn('font-numeral text-xs font-bold', stemTextColor[m.status])}>
                        ${m.amount}
                      </span>
                    ) : m.status === 'partial' ? (
                      <>
                        <span dir="ltr" className={cn('font-numeral text-xs font-bold', stemTextColor[m.status])}>
                          ${m.amount}
                        </span>
                        {m.remaining && (
                          <span
                            className="inline-flex items-center justify-center text-status-warning/90"
                            title={`المتبقي: $${m.remaining}`}
                            aria-label={`المتبقي: $${m.remaining}`}
                          >
                            <AlertCircle className="h-3.5 w-3.5 stroke-[2.2]" />
                          </span>
                        )}
                      </>
                    ) : (
                      <span dir="ltr" className={cn('font-numeral text-xs font-bold', stemTextColor[m.status])}>
                        —
                      </span>
                    )}
                  </div>
                </div>
              );
            })}
          </div>
        </div>
      ))}
    </div>
  </section>
);

/* ---------- MonthlyTimeline (Compact 12-month horizontal payment row) ---------- */
export type MonthStatus = 'paid' | 'missed' | 'partial' | 'upcoming';

export interface MonthlyTimelineItem {
  month: number; // 1..12
  amount: string;
  status: MonthStatus;
  remaining?: string; // optional balance remaining for partial payments
}

export interface AnnualPaymentTimelineProps {
  title: string; // e.g., sponsor name
  subtitle?: string; // e.g., orphan name
  year: string;
  months: MonthlyTimelineItem[];
  summary?: string;
  className?: string;
}

const monthMarkMeta: Record<MonthStatus, { cls: string; Icon: React.FC<{ className?: string }> }> = {
  paid: { cls: 'text-status-active', Icon: Check },
  missed: { cls: 'text-status-error', Icon: X },
  partial: { cls: 'text-status-warning', Icon: Minus },
  upcoming: { cls: 'text-muted-foreground/50', Icon: Minus },
};

export const AnnualPaymentTimeline: React.FC<AnnualPaymentTimelineProps> = ({
  title,
  subtitle,
  year,
  months,
  summary,
  className,
}) => (
  <section className={cn('theme-card overflow-hidden', className)}>
    {/* Header: Sponsor name + Orphan name */}
    <div className="px-6 py-4 border-b border-border flex flex-wrap items-center justify-between gap-3">
      <div className="space-y-0.5">
        <h3 className="text-base font-bold text-foreground">{title}</h3>
        {subtitle && <p className="text-sm text-muted-foreground">{subtitle}</p>}
      </div>
      <div className="flex items-center gap-4 text-xs text-muted-foreground">
        {summary && <span className="font-numeral text-foreground font-semibold" dir="ltr">{summary}</span>}
        <span className="font-numeral border border-border px-2.5 py-1 text-foreground" dir="ltr">
          {year}
        </span>
      </div>
    </div>

    {/* Single full-width 12-month horizontal row */}
    <div className="overflow-x-auto">
      <div className="grid grid-cols-12 min-w-[780px] divide-x divide-x-reverse divide-border">
        {months.map((m) => {
          const { cls, Icon } = monthMarkMeta[m.status];
          return (
            <div
              key={m.month}
              className={cn(
                'py-4 px-2 flex flex-col items-center justify-between gap-3 text-center transition-colors hover:bg-secondary/40',
                m.status === 'missed' && 'bg-status-error/[0.04]',
                m.status === 'paid' && 'bg-status-active/[0.03]'
              )}
            >
              <span dir="ltr" className="font-numeral text-xs font-semibold text-muted-foreground">
                {String(m.month).padStart(2, '0')}
              </span>
              <span className={cn('flex items-center justify-center', cls)}>
                <Icon className="h-4 w-4 stroke-[2.5]" />
              </span>
              <span
                dir="ltr"
                className={cn(
                  'font-numeral text-xs font-semibold',
                  m.status === 'upcoming' ? 'text-muted-foreground/60' : 'text-foreground'
                )}
              >
                {m.amount}
              </span>
            </div>
          );
        })}
      </div>
    </div>
  </section>
);

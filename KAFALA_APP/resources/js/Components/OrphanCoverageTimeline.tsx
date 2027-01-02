import React from 'react';
import { AlertCircle, Check, Clock, X } from 'lucide-react';
import { cn } from '@/Components/Mirage';

export type CoverageNodeStatus = 'paid' | 'partial' | 'missed' | 'upcoming';

export type DisbursementBadgeState = 'none' | 'partial' | 'full';

export interface OrphanCoverageMonthNode {
    month: number;
    status: CoverageNodeStatus;
    paidAmount?: string | null;
    missingAmount?: string | null;
    disbursementState?: DisbursementBadgeState;
    disbursedAmount?: string | null;
    remainingToReceive?: string | null;
}

export interface OrphanCoverageTimelineProps {
    sponsorName: string;
    orphanName: string;
    subtitle: string;
    year: string;
    variant: 'stem' | 'line';
    months: OrphanCoverageMonthNode[];
}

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

const nodeStyles: Record<
    CoverageNodeStatus,
    { circle: string; tint: string; icon: string; stem: string; text: string }
> = {
    paid: {
        circle: 'border-status-active text-status-active',
        tint: 'bg-status-active/15',
        icon: 'text-status-active',
        stem: 'bg-status-active/55',
        text: 'text-status-active',
    },
    partial: {
        circle: 'border-status-warning text-status-warning',
        tint: 'bg-status-warning/15',
        icon: 'text-status-warning',
        stem: 'bg-status-warning/55',
        text: 'text-status-warning',
    },
    missed: {
        circle: 'border-status-error text-status-error',
        tint: 'bg-status-error/15',
        icon: 'text-status-error',
        stem: 'bg-status-error/55',
        text: 'text-status-error',
    },
    upcoming: {
        circle: 'border-border border-dashed text-muted-foreground/60',
        tint: 'bg-transparent',
        icon: 'text-muted-foreground/50',
        stem: 'bg-border',
        text: 'text-muted-foreground/60',
    },
};

const statusIcons: Record<CoverageNodeStatus, React.FC<{ className?: string }>> = {
    paid: Check,
    partial: AlertCircle,
    missed: X,
    upcoming: Clock,
};

function DisbursementBadge({ node }: { node: OrphanCoverageMonthNode }) {
    if (!node.disbursementState || node.disbursementState === 'none') {
        return null;
    }

    if (node.disbursementState === 'partial') {
        const tooltip = `استلم ${node.disbursedAmount ?? '0'} · بقي للاستلام ${node.remainingToReceive ?? '0'}`;
        return (
            <span
                aria-label={tooltip}
                title={tooltip}
                className="absolute -top-1.5 -end-1.5 z-20 h-4 w-4 rounded-full bg-status-warning text-primary-foreground border border-background flex items-center justify-center"
            >
                <Check className="h-2.5 w-2.5 stroke-[3]" />
            </span>
        );
    }

    return (
        <span
            aria-label="تم الاستلام بالكامل"
            title="تم استلام هذا الشهر بالكامل"
            className="absolute -top-1.5 -end-1.5 z-20 h-4 w-4 rounded-full bg-status-active text-primary-foreground border border-background flex items-center justify-center"
        >
            <Check className="h-2.5 w-2.5 stroke-[3]" />
        </span>
    );
}

function TopReceiptMeta({ node }: { node: OrphanCoverageMonthNode }) {
    if (node.disbursementState !== 'partial') {
        return <div className="h-10 mb-2" aria-hidden="true" />;
    }

    return (
        <div className="h-10 mb-2 flex flex-col items-center justify-end gap-0.5 leading-tight text-center">
            {node.disbursedAmount && (
                <span className="text-xs font-semibold text-status-active whitespace-nowrap">
                    استلم <span dir="ltr" className="font-numeral">{node.disbursedAmount}</span>
                </span>
            )}
            {node.remainingToReceive && (
                <span className="text-xs font-semibold text-status-warning whitespace-nowrap">
                    بقي <span dir="ltr" className="font-numeral">{node.remainingToReceive}</span>
                </span>
            )}
        </div>
    );
}

function MonthAmounts({ node }: { node: OrphanCoverageMonthNode }) {
    if (node.status === 'paid') {
        return (
            <div className="mt-2 flex flex-col items-center gap-0.5 leading-tight text-center">
                <span dir="ltr" className="font-numeral text-xs font-bold text-status-active">
                    {node.paidAmount ?? '—'}
                </span>
            </div>
        );
    }

    if (node.status === 'partial') {
        return (
            <div className="mt-2 flex flex-col items-center gap-0.5 leading-tight text-center">
                <span dir="ltr" className="font-numeral text-xs font-bold text-status-warning">
                    {node.paidAmount ?? '—'}
                </span>
                {node.missingAmount && (
                    <span className="text-xs font-semibold text-status-error whitespace-nowrap">
                        ناقص <span dir="ltr" className="font-numeral">{node.missingAmount}</span>
                    </span>
                )}
            </div>
        );
    }

    if (node.status === 'missed') {
        return (
            <div className="mt-2 flex flex-col items-center gap-0.5 leading-tight text-center">
                {node.missingAmount ? (
                    <span className="text-[11px] font-semibold text-status-error whitespace-nowrap">
                        ناقص <span dir="ltr" className="font-numeral">{node.missingAmount}</span>
                    </span>
                ) : (
                    <span className="text-[11px] font-semibold text-status-error">
                        غير مغطى
                    </span>
                )}
            </div>
        );
    }

    return (
        <div className="mt-2 flex flex-col items-center gap-0.5 leading-tight text-center">
            <span className="font-numeral text-xs text-muted-foreground/55">—</span>
        </div>
    );
}

export const OrphanCoverageTimeline: React.FC<OrphanCoverageTimelineProps> = ({
    sponsorName,
    orphanName,
    subtitle,
    year,
    variant,
    months,
}) => {
    const paidCount = months.filter((m) => m.status === 'paid').length;

    return (
        <section className="theme-card overflow-hidden">
            <div className="px-6 py-4 border-b border-border flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 className="text-base font-bold text-foreground">{sponsorName}</h3>
                    <p className="text-xs text-muted-foreground mt-0.5">
                        {orphanName} · {subtitle}
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-4 text-[11px] text-muted-foreground">
                    <span className="inline-flex items-center gap-1.5">
                        <span className="h-2.5 w-2.5 rounded-full border-2 border-status-active bg-status-active/20" />
                        مدفوع
                    </span>
                    <span className="inline-flex items-center gap-1.5">
                        <span className="h-2.5 w-2.5 rounded-full border-2 border-status-warning bg-status-warning/20" />
                        جزئي / فرق تسعيرة
                    </span>
                    <span className="inline-flex items-center gap-1.5">
                        <span className="h-2.5 w-2.5 rounded-full border-2 border-status-error bg-status-error/20" />
                        ناقص / غير مغطى
                    </span>
                    <span className="inline-flex items-center gap-1.5">
                        <span className="h-2.5 w-2.5 rounded-full border-2 border-dashed border-border" />
                        لم يحن بعد
                    </span>
                    <span className="inline-flex items-center gap-1.5">
                        <span className="h-3.5 w-3.5 rounded-full bg-status-active text-primary-foreground inline-flex items-center justify-center">
                            <Check className="h-2.5 w-2.5 stroke-[3]" />
                        </span>
                        تم الاستلام
                    </span>
                    <span className="inline-flex items-center gap-1.5">
                        <span className="h-3.5 w-3.5 rounded-full bg-status-warning text-primary-foreground inline-flex items-center justify-center">
                            <Check className="h-2.5 w-2.5 stroke-[3]" />
                        </span>
                        استلام جزئي
                    </span>
                    <span
                        dir="ltr"
                        className="font-numeral text-xs border border-border px-2.5 py-1 text-foreground"
                    >
                        {year} · {paidCount}/12
                    </span>
                </div>
            </div>

            <div className="overflow-x-auto">
                {variant === 'stem' ? (
                    <div className="px-6 py-6 min-w-[920px]">
                        <div className="relative grid grid-cols-12 items-start">
                            <span
                                aria-hidden="true"
                                className="absolute right-[4.16%] left-[4.16%] top-[70px] h-px bg-border z-0"
                            />
                            {months.map((node) => {
                                const style = nodeStyles[node.status];
                                const monthNum = String(node.month).padStart(2, '0');
                                const shortName = ARABIC_SHORT_MONTHS[(node.month - 1) % 12] ?? monthNum;

                                return (
                                    <div key={node.month} className="relative z-10 flex flex-col items-center">
                                        <TopReceiptMeta node={node} />
                                        <div className="relative">
                                            <span
                                                className={cn(
                                                    'relative h-11 w-11 rounded-full border-2 bg-background overflow-hidden flex items-center justify-center font-numeral text-xs font-bold',
                                                    style.circle,
                                                )}
                                                title={`${shortName} ${year}`}
                                                dir="ltr"
                                            >
                                                <span aria-hidden="true" className={cn('absolute inset-0', style.tint)} />
                                                <span className="relative z-10 leading-none">{monthNum}</span>
                                            </span>
                                            <DisbursementBadge node={node} />
                                        </div>

                                        <span
                                            aria-hidden="true"
                                            className={cn(
                                                'w-[2px] h-6',
                                                node.status === 'upcoming'
                                                    ? 'border-r-2 border-dashed border-border bg-transparent'
                                                    : style.stem,
                                            )}
                                        />

                                        <span
                                            aria-hidden="true"
                                            className={cn(
                                                'h-1.5 w-1.5 rounded-full',
                                                node.status === 'upcoming' ? 'bg-border' : style.stem,
                                            )}
                                        />

                                        <MonthAmounts node={node} />
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                ) : (
                    <div className="px-6 py-7 min-w-[920px]">
                        <div className="relative grid grid-cols-12 items-start">
                            <span
                                aria-hidden="true"
                                className="absolute right-[4.16%] left-[4.16%] top-[86px] h-[2px] bg-border z-0"
                            />
                            {months.map((node) => {
                                const style = nodeStyles[node.status];
                                const Icon = statusIcons[node.status];
                                const monthNum = String(node.month).padStart(2, '0');
                                const shortName = ARABIC_SHORT_MONTHS[(node.month - 1) % 12] ?? monthNum;

                                return (
                                    <div key={node.month} className="relative z-10 flex flex-col items-center">
                                        <TopReceiptMeta node={node} />
                                        <span
                                            dir="ltr"
                                            className="font-numeral text-[11px] font-medium text-muted-foreground mb-2"
                                        >
                                            {monthNum}
                                        </span>

                                        <div className="relative">
                                            <span
                                                className={cn(
                                                    'relative h-8 w-8 rounded-full border-2 bg-background overflow-hidden flex items-center justify-center',
                                                    style.circle,
                                                )}
                                                title={`${shortName} ${year}`}
                                            >
                                                <span aria-hidden="true" className={cn('absolute inset-0', style.tint)} />
                                                <Icon className={cn('relative z-10 h-3.5 w-3.5 stroke-[2.5]', style.icon)} />
                                            </span>
                                            <DisbursementBadge node={node} />
                                        </div>

                                        <MonthAmounts node={node} />
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                )}
            </div>
        </section>
    );
};

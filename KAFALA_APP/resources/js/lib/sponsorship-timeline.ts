import type { MonthlyTimelineItem, OrphanTimelineRow } from '@/Components/Mirage';
import type {
    OrphanSponsorshipRow,
    SponsorSponsorshipRow,
    SponsorshipStatus,
} from '@/types/sponsorships';

export type OrphanSponsorshipStatusValue = 'sponsored' | 'unsponsored' | 'ended';

export const ORPHAN_SPONSORSHIP_STATUS_META: Record<
    OrphanSponsorshipStatusValue,
    { label: string; tone: 'active' | 'warning' | 'error' | 'info' }
> = {
    sponsored: { label: 'مكفول', tone: 'active' },
    ended: { label: 'منتهية', tone: 'error' },
    unsponsored: { label: 'غير مكفول', tone: 'info' },
};

export const SPONSORSHIP_STATUS_META: Record<
    SponsorshipStatus,
    { label: string; tone: 'active' | 'warning' | 'error' }
> = {
    active: { label: 'نشطة', tone: 'active' },
    ended: { label: 'منتهية', tone: 'error' },
};

export const LEGACY_FIRST_BILLING_MONTH_LABEL = 'غير محدد (سجل قديم — يتطلب استكمالاً)';

export function formatFirstBillingMonth(year: number | null, month: number | null): string {
    if (year === null || month === null) {
        return LEGACY_FIRST_BILLING_MONTH_LABEL;
    }

    return `${year}-${String(month).padStart(2, '0')}`;
}

export const PHASE_03_TIMELINE_NOTICE =
    'تتبع الدفعات الشهرية الفعلية (مدفوع / جزئي / مفقود) سيُفعَّل في المرحلة 03. يعرض هذا الخط الزمني هيكل عقود الكفالة المسجَّلة حالياً فقط ولا يمثل مبالغ محصَّلة أو مدفوعة.';

interface DatedSponsorship {
    id: number;
    start_date: string | null;
    end_date: string | null;
    status: SponsorshipStatus;
}

function parseYear(date: string | null): number | null {
    if (!date) return null;
    const match = /^(\d{4})-\d{2}-\d{2}/.exec(date);
    return match ? Number(match[1]) : null;
}

/**
 * Deterministic chronological descending sort (start_date DESC, id DESC).
 */
export function sortSponsorshipsChronologically<T extends DatedSponsorship>(rows: T[]): T[] {
    return [...rows].sort((a, b) => {
        const aDate = a.start_date ?? '';
        const bDate = b.start_date ?? '';
        if (aDate !== bDate) {
            return bDate.localeCompare(aDate);
        }
        return b.id - a.id;
    });
}

/**
 * Extract sorted descending calendar years covered by the provided sponsorships.
 * Falls back to [fallbackYear] when no dated sponsorships exist.
 */
export function extractSponsorshipYears(
    rows: DatedSponsorship[],
    fallbackYear: number = new Date().getFullYear(),
): string[] {
    const years = new Set<number>();

    for (const row of rows) {
        const startYear = parseYear(row.start_date);
        if (startYear === null) continue;
        const endYear = parseYear(row.end_date) ?? Math.max(startYear, fallbackYear);
        const upper = Math.max(startYear, endYear);
        for (let y = startYear; y <= upper; y += 1) {
            years.add(y);
        }
    }

    if (years.size === 0) {
        return [String(fallbackYear)];
    }

    return Array.from(years)
        .sort((a, b) => b - a)
        .map(String);
}

/**
 * Filter sponsorships whose active period overlaps the specified calendar year.
 */
export function filterSponsorshipsByYear<T extends DatedSponsorship>(
    rows: T[],
    year: string,
): T[] {
    const numericYear = Number(year);
    if (!Number.isInteger(numericYear)) {
        return [];
    }

    const yearStart = `${numericYear}-01-01`;
    const yearEnd = `${numericYear}-12-31`;

    return sortSponsorshipsChronologically(
        rows.filter((row) => {
            if (!row.start_date) return false;
            const start = row.start_date.slice(0, 10);
            const end = row.end_date ? row.end_date.slice(0, 10) : null;
            if (start > yearEnd) return false;
            if (end !== null && end < yearStart) return false;
            return true;
        }),
    );
}

/**
 * Phase 02 safe monthly timeline items: ALWAYS 'upcoming' with '—'.
 * Never fabricates paid, partial, or missed payment states prior to Phase 03.
 */
export function buildNeutralMonthlyItems(): MonthlyTimelineItem[] {
    return Array.from({ length: 12 }, (_, idx) => ({
        month: idx + 1,
        amount: '—',
        status: 'upcoming' as const,
    }));
}

/**
 * Build MIRAGE OrphanTimelineRow entries for SponsorStemTimeline / SponsorLineTimeline.
 */
export function buildSponsorTimelineRows(
    rows: SponsorSponsorshipRow[],
    year: string,
): OrphanTimelineRow[] {
    const filtered = filterSponsorshipsByYear(rows, year);
    const months = buildNeutralMonthlyItems();

    return filtered.map((row) => {
        const agePart = row.orphan_age !== null ? `${row.orphan_age} سنة` : 'العمر غير متوفر';
        const codePart = row.orphan_code ?? '—';
        const statusLabel = SPONSORSHIP_STATUS_META[row.status]?.label ?? row.status;

        return {
            id: String(row.id),
            orphanName: row.orphan_name ?? '—',
            age: `${codePart} · ${agePart} · ${statusLabel}`,
            months,
        };
    });
}

/**
 * Select the primary sponsorship context for Orphan AnnualPaymentTimeline:
 * prefers active sponsorship, otherwise the chronologically latest sponsorship.
 */
export function selectPrimaryOrphanSponsorship(
    rows: OrphanSponsorshipRow[],
): OrphanSponsorshipRow | null {
    const sorted = sortSponsorshipsChronologically(rows);
    if (sorted.length === 0) return null;
    return sorted.find((row) => row.status === 'active') ?? sorted[0];
}

/**
 * Explicit non-misleading contract summary label for AnnualPaymentTimeline.
 */
export function formatContractValueSummary(rateTotal: string | null): string {
    return `قيمة العقد: ${rateTotal ?? '—'}`;
}

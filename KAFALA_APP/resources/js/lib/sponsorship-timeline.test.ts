import { describe, expect, it } from 'vitest';
import {
    LEGACY_FIRST_BILLING_MONTH_LABEL,
    buildNeutralMonthlyItems,
    buildSponsorTimelineRows,
    extractSponsorshipYears,
    filterSponsorshipsByYear,
    formatContractValueSummary,
    formatFirstBillingMonth,
    selectPrimaryOrphanSponsorship,
    sortSponsorshipsChronologically,
} from './sponsorship-timeline';
import type { OrphanSponsorshipRow, SponsorSponsorshipRow } from '@/types/sponsorships';

const sponsorRows: SponsorSponsorshipRow[] = [
    {
        id: 1,
        orphan_id: 10,
        orphan_code: 'ORP-0010',
        orphan_name: 'علي',
        orphan_age: 9,
        age_bracket_name: '6-12',
        rate_total: '150.00',
        sponsorship_type: 'private',
        duration_label: null,
        start_date: '2024-03-01',
        end_date: '2024-12-31',
        start_billing_year: 2024,
        start_billing_month: 3,
        status: 'ended',
        end_reason: 'انتهاء الفترة',
        notes: null,
    },
    {
        id: 2,
        orphan_id: 11,
        orphan_code: 'ORP-0011',
        orphan_name: 'سارة',
        orphan_age: 11,
        age_bracket_name: '6-12',
        rate_total: '175.50',
        sponsorship_type: 'general',
        duration_label: null,
        start_date: '2025-05-01',
        end_date: null,
        start_billing_year: 2025,
        start_billing_month: 5,
        status: 'active',
        end_reason: null,
        notes: 'ملاحظة',
    },
    {
        id: 3,
        orphan_id: 12,
        orphan_code: 'ORP-0012',
        orphan_name: 'عمر',
        orphan_age: null,
        age_bracket_name: '6-12',
        rate_total: '160.25',
        sponsorship_type: 'private',
        duration_label: null,
        start_date: '2025-05-01',
        end_date: null,
        start_billing_year: 2025,
        start_billing_month: 5,
        status: 'ended',
        end_reason: 'انتهاء الكفالة',
        notes: 'ملاحظة',
    },
];

describe('sponsorship-timeline helpers', () => {
    it('sorts sponsorships chronologically by start_date DESC then id DESC', () => {
        const sorted = sortSponsorshipsChronologically(sponsorRows);
        expect(sorted.map((r) => r.id)).toEqual([3, 2, 1]);
    });

    it('extracts descending years and falls back when empty', () => {
        expect(extractSponsorshipYears([], 2026)).toEqual(['2026']);
        expect(extractSponsorshipYears(sponsorRows, 2026)).toEqual(['2026', '2025', '2024']);
    });

    it('filters sponsorships overlapping the selected year', () => {
        expect(filterSponsorshipsByYear(sponsorRows, '2024').map((r) => r.id)).toEqual([1]);
        expect(filterSponsorshipsByYear(sponsorRows, '2025').map((r) => r.id)).toEqual([3, 2]);
        expect(filterSponsorshipsByYear(sponsorRows, '2023')).toEqual([]);
    });

    it('builds exactly 12 neutral upcoming monthly entries with no fabricated payment states', () => {
        const months = buildNeutralMonthlyItems();
        expect(months).toHaveLength(12);
        expect(months.every((m) => m.status === 'upcoming' && m.amount === '—')).toBe(true);
    });

    it('builds orphan timeline rows with code, age, and Arabic status label', () => {
        const rows = buildSponsorTimelineRows(sponsorRows, '2025');
        expect(rows).toHaveLength(2);
        expect(rows[0].orphanName).toBe('عمر');
        expect(rows[0].age).toContain('ORP-0012');
        expect(rows[0].age).toContain('العمر غير متوفر');
        expect(rows[0].age).toContain('منتهية');
        expect(rows[1].age).toContain('11 سنة');
        expect(rows[1].age).toContain('نشطة');
    });

    it('selects active sponsorship over newer ended one and preserves exact decimal summary', () => {
        const orphanRows: OrphanSponsorshipRow[] = [
            {
                id: 5,
                sponsor_id: 2,
                sponsor_code: 'SPN-0002',
                sponsor_name: 'ب',
                age_bracket_name: '6-12',
                rate_total: '200.00',
                sponsorship_type: 'private',
                duration_label: null,
                start_date: '2026-01-01',
                end_date: '2026-02-01',
                start_billing_year: 2026,
                start_billing_month: 1,
                status: 'ended',
                end_reason: 'إنهاء',
                notes: null,
            },
            {
                id: 4,
                sponsor_id: 1,
                sponsor_code: 'SPN-0001',
                sponsor_name: 'أ',
                age_bracket_name: '6-12',
                rate_total: '150.75',
                sponsorship_type: 'general',
                duration_label: null,
                start_date: '2025-01-01',
                end_date: null,
                start_billing_year: 2025,
                start_billing_month: 1,
                status: 'active',
                end_reason: null,
                notes: null,
            },
        ];

        expect(selectPrimaryOrphanSponsorship(orphanRows)?.id).toBe(4);
        expect(selectPrimaryOrphanSponsorship([])).toBeNull();
        expect(formatContractValueSummary('150.75')).toBe('قيمة العقد: 150.75');
        expect(formatContractValueSummary(null)).toBe('قيمة العقد: —');
        expect(formatFirstBillingMonth(2026, 2)).toBe('2026-02');
        expect(formatFirstBillingMonth(null, null)).toBe(LEGACY_FIRST_BILLING_MONTH_LABEL);
    });
});

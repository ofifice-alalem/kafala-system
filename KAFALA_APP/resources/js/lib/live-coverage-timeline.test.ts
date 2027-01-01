import { describe, expect, it } from 'vitest';
import {
    PHASE_03_LIVE_COVERAGE_NOTICE,
    buildLiveMonthlyItems,
    buildLiveSponsorTimelineRows,
    formatLiveCoverageSummary,
} from './sponsorship-timeline';
import type { SponsorshipCoverageTimeline } from '@/types/collections';

const sampleTimeline: SponsorshipCoverageTimeline = {
    sponsorship_id: 1,
    last_covered_month: '2027-02',
    current_business_month: '2027-04',
    covered_months: [
        {
            billing_year: 2027,
            billing_month: 1,
            period: '2027-01',
            total_amount: '100.00',
            orphan_share: '80.00',
            association_share: '20.00',
            is_retroactive: false,
        },
        {
            billing_year: 2027,
            billing_month: 2,
            period: '2027-02',
            total_amount: '100.00',
            orphan_share: '80.00',
            association_share: '20.00',
            is_retroactive: false,
        },
    ],
    uncovered_months: [
        {
            billing_year: 2027,
            billing_month: 3,
            period: '2027-03',
            is_retroactive: false,
            total_amount: '100.00',
            resolution_error: null,
        },
    ],
};

describe('live coverage timeline helpers', () => {
    it('maps covered months as paid and uncovered eligible months neutrally without missed debt status', () => {
        const result = buildLiveMonthlyItems(sampleTimeline, '2027');
        expect(result.coveredCount).toBe(2);
        expect(result.uncoveredCount).toBe(1);
        expect(result.months[0]).toEqual({ month: 1, amount: '100.00', status: 'paid' });
        expect(result.months[1]).toEqual({ month: 2, amount: '100.00', status: 'paid' });
        expect(result.months[2]).toEqual({ month: 3, amount: '—', status: 'upcoming' });
        expect(result.months.some((m) => m.status === 'missed')).toBe(false);
    });

    it('uses zero debt wording in live coverage notice and summary', () => {
        expect(PHASE_03_LIVE_COVERAGE_NOTICE).toContain('مؤشر تشغيلي');
        expect(formatLiveCoverageSummary('100.00', 2, 1, '2027-02')).toContain(
            'مغطى: 2 · غير مغطى مؤهل: 1',
        );
    });

    it('builds live sponsor timeline rows with counts', () => {
        const rows = buildLiveSponsorTimelineRows(
            [
                {
                    id: 1,
                    orphan_id: 10,
                    orphan_code: 'ORP-0010',
                    orphan_name: 'أحمد',
                    orphan_age: 8,
                    age_bracket_name: '6-12',
                    rate_total: '100.00',
                    sponsorship_type: 'general',
                    duration_label: null,
                    start_date: '2027-01-01',
                    end_date: null,
                    start_billing_year: 2027,
                    start_billing_month: 1,
                    status: 'active',
                    end_reason: null,
                    notes: null,
                },
            ],
            '2027',
            [sampleTimeline],
        );

        expect(rows).toHaveLength(1);
        expect(rows[0].age).toContain('مغطى: 2');
        expect(rows[0].age).toContain('غير مغطى مؤهل: 1');
    });

    it('renders aggregated shortfall, surplus, and future-paid indicators accurately', () => {
        const result = buildLiveMonthlyItems(
            {
                sponsorship_id: 1,
                last_covered_month: '2027-05',
                current_business_month: '2027-01',
                covered_months: [
                    {
                        billing_year: 2027,
                        billing_month: 3,
                        period: '2027-03',
                        total_amount: '100.00',
                        orphan_share: '80.00',
                        association_share: '20.00',
                        is_retroactive: false,
                        state: 'covered',
                        is_future: true,
                        remaining: '0.00',
                        surplus: '20.00',
                    },
                    {
                        billing_year: 2027,
                        billing_month: 4,
                        period: '2027-04',
                        total_amount: '130.00',
                        orphan_share: '100.00',
                        association_share: '30.00',
                        is_retroactive: false,
                        state: 'covered',
                        is_future: true,
                        remaining: '0.00',
                        surplus: '0.00',
                    },
                    {
                        billing_year: 2027,
                        billing_month: 5,
                        period: '2027-05',
                        total_amount: '100.00',
                        orphan_share: '80.00',
                        association_share: '20.00',
                        is_retroactive: false,
                        state: 'shortfall',
                        is_future: true,
                        remaining: '30.00',
                        surplus: '0.00',
                    },
                ],
                uncovered_months: [],
            },
            '2027',
        );

        expect(result.coveredCount).toBe(2);
        expect(result.futurePaidCount).toBe(2);
        expect(result.surplusCount).toBe(1);
        expect(result.shortfallCount).toBe(1);
        expect(result.months[3]).toEqual({ month: 4, amount: '130.00', status: 'paid' });
        expect(result.months[4]).toEqual({
            month: 5,
            amount: '100.00',
            remaining: '30.00',
            status: 'partial',
        });
    });
});

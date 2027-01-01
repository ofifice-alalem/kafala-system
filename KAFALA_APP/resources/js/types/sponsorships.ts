export type SponsorshipType = 'private' | 'general';
export type SponsorshipStatus = 'active' | 'ended';

export interface SponsorshipListItem {
    id: number;
    orphan_id: number;
    orphan: {
        id: number;
        orphan_code: string;
        full_name: string;
    } | null;
    sponsor_id: number;
    sponsor: {
        id: number;
        sponsor_code: string;
        full_name: string;
    } | null;
    age_bracket_id: number;
    age_bracket_name: string | null;
    sponsorship_rate_id: number;
    rate_total: string | null;
    sponsorship_type: SponsorshipType;
    duration_label: string | null;
    start_date: string | null;
    end_date: string | null;
    start_billing_year: number | null;
    start_billing_month: number | null;
    status: SponsorshipStatus;
    end_reason: string | null;
    overlap_override_by: number | null;
    override_approver_name: string | null;
    notes: string | null;
}

export interface OrphanSponsorshipRow {
    id: number;
    sponsor_id: number;
    sponsor_code: string | null;
    sponsor_name: string | null;
    age_bracket_name: string | null;
    rate_total: string | null;
    sponsorship_type: SponsorshipType;
    duration_label: string | null;
    start_date: string | null;
    end_date: string | null;
    start_billing_year: number | null;
    start_billing_month: number | null;
    status: SponsorshipStatus;
    end_reason: string | null;
    notes: string | null;
}

export interface SponsorSponsorshipRow {
    id: number;
    orphan_id: number;
    orphan_code: string | null;
    orphan_name: string | null;
    orphan_age: number | null;
    age_bracket_name: string | null;
    rate_total: string | null;
    sponsorship_type: SponsorshipType;
    duration_label: string | null;
    start_date: string | null;
    end_date: string | null;
    start_billing_year: number | null;
    start_billing_month: number | null;
    status: SponsorshipStatus;
    end_reason: string | null;
    notes: string | null;
}

export interface SponsorshipOptions {
    orphans: Array<{
        id: number;
        orphan_code: string;
        full_name: string;
        gender: 'male' | 'female';
        age: number | null;
        benefit_start_date: string | null;
    }>;
    sponsors: Array<{
        id: number;
        sponsor_code: string;
        full_name: string;
    }>;
    ageBrackets: Array<{
        id: number;
        name: string;
        min_age_years: number;
        max_age_years: number | null;
        gender_scope: 'all' | 'male' | 'female';
    }>;
    approvedRates: Array<{
        id: number;
        age_bracket_id: number;
        total_amount: string;
        orphan_share: string;
        association_share: string;
        effective_from: string | null;
        effective_to: string | null;
    }>;
}

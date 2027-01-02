export interface AgeBracketItem {
    id: number;
    name: string;
    min_age_years: number;
    max_age_years: number | null;
    gender_scope: 'all' | 'male' | 'female';
    ends_sponsorship_at_max: boolean;
    alert_months_before: number;
    is_active: boolean;
    is_fallback?: boolean;
    current_rate?: {
        id: number;
        total_amount: string;
        orphan_share: string;
        association_share: string;
        effective_from: string | null;
    } | null;
    pending_rate?: {
        id: number;
        total_amount: string;
        effective_from: string | null;
        created_by?: number | null;
        last_modified_by?: number | null;
    } | null;
}

export interface AgeBracketOption {
    id: number;
    name: string;
    min_age_years: number;
    max_age_years: number | null;
    is_active: boolean;
}

export interface ExpenseCategoryOption {
    id: number;
    name: string;
}

export interface SponsorshipRateBreakdownItem {
    expense_category_id: number;
    category_name?: string | null;
    amount: string;
}

export interface SponsorshipRateItem {
    id: number;
    age_bracket_id: number;
    age_bracket: {
        id: number;
        name: string;
        min_age_years: number;
        max_age_years: number | null;
        gender_scope: 'all' | 'male' | 'female';
    } | null;
    total_amount: string;
    orphan_share: string;
    association_share: string;
    effective_from: string | null;
    effective_to: string | null;
    created_by: number | null;
    creator_name: string | null;
    last_modified_by: number | null;
    last_modifier_name: string | null;
    approved_by: number | null;
    approver_name: string | null;
    approved_at: string | null;
    is_approved: boolean;
    is_cancelled?: boolean;
    cancelled_by_name?: string | null;
    cancel_reason?: string | null;
    superseded_by_rate_id?: number | null;
    notes: string | null;
    items?: SponsorshipRateBreakdownItem[];
}

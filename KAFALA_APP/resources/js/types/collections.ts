export interface PaginatedData<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: Array<{
        url: string | null;
        label: string;
        active: boolean;
    }>;
}

export interface SponsorSummaryRef {
    id: number;
    sponsor_code: string;
    full_name: string;
    phone?: string | null;
    status?: 'active' | 'inactive';
}

export interface PaymentMethodOption {
    id: number;
    name: string;
}

export interface SponsorBalanceSummary {
    ledger_balance: string;
    pending_reserved: string;
    available_to_spend: string;
}

export interface ReceiptListItem {
    id: number;
    receipt_number: string;
    sponsor_id: number;
    sponsor: SponsorSummaryRef | null;
    payment_method_id: number;
    payment_method_name: string | null;
    payment_date: string | null;
    total_amount: string;
    status: 'posted' | 'reversed';
    reversed_receipt_id: number | null;
    created_by_name: string | null;
    notes: string | null;
    created_at: string | null;
}

export interface ReceiptDetail extends ReceiptListItem {
    orphan_share_total: string | null;
    association_share_total: string | null;
    reversed_receipt_number?: string | null;
    reversal_reason: string | null;
}

export interface ReceiptReversalSummary {
    id: number;
    receipt_number: string;
    payment_date: string | null;
    total_amount: string;
    reversal_reason: string | null;
}

export interface AllocationListItem {
    id: number;
    allocation_number: string;
    sponsor_id: number;
    sponsor: SponsorSummaryRef | null;
    total_amount: string;
    orphan_share_total: string;
    association_share_total: string;
    status: 'posted' | 'reversed';
    reversed_allocation_id: number | null;
    created_by_name: string | null;
    posted_at: string | null;
    notes: string | null;
}

export interface AllocationLineItem {
    id: number;
    sponsorship_id: number | null;
    orphan_id: number;
    orphan_code: string | null;
    orphan_name: string | null;
    sponsorship_rate_id: number | null;
    billing_year: number | null;
    billing_month: number | null;
    is_retroactive: boolean;
    total_amount: string;
    orphan_share: string;
    association_share: string;
    is_active: boolean;
}

export interface AllocationDetail extends AllocationListItem {
    reversed_allocation_number?: string | null;
    reversal_reason: string | null;
    reversed_at: string | null;
    items: AllocationLineItem[];
}

export interface AllocationReversalSummary {
    id: number;
    allocation_number: string;
    total_amount: string;
    reversal_reason: string | null;
    posted_at: string | null;
}

export interface EligibleUncoveredMonth {
    billing_year: number;
    billing_month: number;
    period: string;
    is_retroactive: boolean;
    age_bracket_id: number | null;
    age_bracket_name: string | null;
    sponsorship_rate_id: number | null;
    total_amount: string | null;
    orphan_share: string | null;
    association_share: string | null;
    resolution_error: string | null;
}

export interface AnnualMonthCoverage {
    billing_year: number;
    billing_month: number;
    period: string;
    state: 'covered' | 'shortfall' | 'eligible' | 'unavailable';
    is_future: boolean;
    is_retroactive: boolean;
    base_item_id: number | null;
    age_bracket_name: string | null;
    required_amount: string | null;
    paid_amount: string;
    remaining: string;
    surplus: string;
    resolution_error: string | null;
}

export interface EligibleMonthsResponse {
    sponsorship_id: number;
    sponsor_id: number;
    orphan_id: number;
    year: number;
    last_covered_month: string | null;
    current_business_month: string;
    uncovered_months: EligibleUncoveredMonth[];
    annual_months: AnnualMonthCoverage[];
}

export interface AllocationSponsorOption {
    id: number;
    sponsor_code: string;
    full_name: string;
    status: 'active' | 'inactive';
    balance: SponsorBalanceSummary | null;
    active_sponsorships: Array<{
        id: number;
        orphan_id: number;
        orphan_code: string | null;
        orphan_name: string | null;
        benefit_status: string | null;
        start_billing_year: number | null;
        start_billing_month: number | null;
    }>;
}

export interface SponsorAccountTransactionRow {
    id: number;
    transaction_type:
        | 'deposit'
        | 'deposit_reversal'
        | 'allocation'
        | 'allocation_reversal'
        | 'refund'
        | 'donation';
    direction: 'credit' | 'debit';
    amount: string;
    reference_type: string;
    reference_id: number;
    reason: string | null;
    created_by_name: string | null;
    created_at: string | null;
}

export interface SponsorBalanceDispositionRow {
    id: number;
    disposition_number: string;
    sponsor_id: number;
    sponsorship_id: number | null;
    disposition_type: 'pending' | 'refund' | 'donation';
    amount: string;
    status: 'pending' | 'executed' | 'cancelled';
    decision_date: string | null;
    payment_method_id: number | null;
    payment_method_name: string | null;
    transaction_reference: string | null;
    reason: string | null;
    evidence_note: string | null;
    created_by_name: string | null;
    executed_by_name: string | null;
    executed_at: string | null;
}

export interface SponsorReceiptSummaryRow {
    id: number;
    receipt_number: string;
    payment_method_name: string | null;
    payment_date: string | null;
    total_amount: string;
    status: 'posted' | 'reversed';
    reversed_receipt_id: number | null;
}

export interface CoverageMonthItem {
    billing_year: number;
    billing_month: number;
    period: string;
    total_amount: string;
    orphan_share: string;
    association_share: string;
    is_retroactive: boolean;
    state?: 'covered' | 'shortfall';
    is_future?: boolean;
    required_amount?: string | null;
    remaining?: string;
    surplus?: string;
}

export interface CoverageUncoveredItem {
    billing_year: number;
    billing_month: number;
    period: string;
    is_retroactive: boolean;
    total_amount: string | null;
    resolution_error: string | null;
}

export interface SponsorshipCoverageTimeline {
    sponsorship_id: number;
    last_covered_month: string | null;
    current_business_month: string;
    covered_months: CoverageMonthItem[];
    uncovered_months: CoverageUncoveredItem[];
}

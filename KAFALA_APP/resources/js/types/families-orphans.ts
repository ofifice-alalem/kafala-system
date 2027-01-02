import type { OrphanSponsorshipRow } from '@/types/sponsorships';

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
}

export interface FamilyListItem {
    id: number;
    family_code: string;
    family_book_number: string | null;
    family_name: string;
    deceased_father_name: string | null;
    mother_name: string | null;
    orphan_type: 'father_deceased' | 'both_parents_deceased';
    members_count: number | null;
    primary_phone: string | null;
    area: string | null;
    status: 'active' | 'benefit_ended';
    orphans_count: number;
}

export interface OrphanSummaryItem {
    id: number;
    orphan_code: string;
    legacy_serial: number | null;
    full_name: string;
    national_id: string | null;
    is_foreign: boolean;
    gender: 'male' | 'female';
    birth_date: string | null;
    age: number | null;
    birth_order: number | null;
    benefit_status: 'active' | 'paused' | 'terminated';
    benefit_start_date?: string | null;
    sponsorship_status: 'sponsored' | 'unsponsored' | 'ended';
    notes?: string | null;
    exception_notes?: string | null;
}

export interface FamilyDetail {
    id: number;
    family_code: string;
    family_book_number: string | null;
    family_name: string;
    deceased_father_name: string | null;
    father_death_date: string | null;
    mother_name: string | null;
    mother_status: string | null;
    orphan_type: 'father_deceased' | 'both_parents_deceased';
    members_count: number | null;
    primary_phone: string | null;
    secondary_phone: string | null;
    area: string | null;
    address: string | null;
    status: 'active' | 'benefit_ended';
    benefit_ended_at: string | null;
    benefit_end_reason: string | null;
    notes?: string | null;
    orphans: OrphanSummaryItem[];
}

export interface GuardianItem {
    id: number;
    orphan_id?: number;
    full_name: string;
    relationship: string;
    national_id: string | null;
    phone: string | null;
    address?: string | null;
    effective_from: string | null;
    effective_to: string | null;
    is_current: boolean;
    notes?: string | null;
}

export interface OrphanListItem {
    id: number;
    orphan_code: string;
    legacy_serial: number | null;
    full_name: string;
    national_id: string | null;
    is_foreign: boolean;
    gender: 'male' | 'female';
    birth_date: string | null;
    age: number | null;
    birth_order: number | null;
    benefit_status: 'active' | 'paused' | 'terminated';
    sponsorship_status: 'sponsored' | 'unsponsored' | 'ended';
    family: {
        id: number;
        family_code: string;
        family_book_number: string | null;
        family_name: string;
        deceased_father_name: string | null;
        orphan_type: 'father_deceased' | 'both_parents_deceased';
        primary_phone: string | null;
        area: string | null;
    } | null;
    current_guardian: {
        id: number;
        full_name: string;
        relationship: string;
        phone: string | null;
    } | null;
}

export interface OrphanDetail {
    id: number;
    orphan_code: string;
    legacy_serial: number | null;
    family_id: number;
    current_age_bracket_id: number | null;
    full_name: string;
    national_id: string | null;
    is_foreign: boolean;
    gender: 'male' | 'female';
    birth_date: string | null;
    age: number | null;
    birth_order: number | null;
    benefit_status: 'active' | 'paused' | 'terminated';
    benefit_start_date: string | null;
    benefit_end_date: string | null;
    benefit_end_reason: string | null;
    sponsorship_status: 'sponsored' | 'unsponsored' | 'ended';
    exception_notes: string | null;
    notes: string | null;
    remaining_balance: string;
    family: {
        id: number;
        family_code: string;
        family_book_number: string | null;
        family_name: string;
        deceased_father_name: string | null;
        father_death_date?: string | null;
        mother_name: string | null;
        mother_status: string | null;
        orphan_type: 'father_deceased' | 'both_parents_deceased';
        members_count: number | null;
        orphans_count?: number;
        primary_phone: string | null;
        secondary_phone: string | null;
        area: string | null;
        address: string | null;
        status: 'active' | 'benefit_ended';
        notes?: string | null;
    } | null;
    current_guardian: GuardianItem | null;
    guardians: GuardianItem[];
    sponsorships?: OrphanSponsorshipRow[];
}

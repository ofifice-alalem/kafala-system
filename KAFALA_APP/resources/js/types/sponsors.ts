import type { SponsorSponsorshipRow } from '@/types/sponsorships';

export type SponsorType = 'individual' | 'organization' | 'group';
export type SponsorStatus = 'active' | 'inactive';

export interface SponsorListItem {
    id: number;
    sponsor_code: string;
    full_name: string;
    sponsor_type: SponsorType;
    national_id: string | null;
    phone: string | null;
    secondary_phone: string | null;
    email: string | null;
    status: SponsorStatus;
    available_to_spend?: string;
}

export interface SponsorDetail extends SponsorListItem {
    address: string | null;
    notes: string | null;
    sponsorships: SponsorSponsorshipRow[];
}

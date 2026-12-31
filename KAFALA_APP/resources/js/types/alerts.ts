export type AlertType = 'age_transition' | 'sponsorship_end';
export type AlertStatus = 'open' | 'acknowledged' | 'resolved';

export interface AlertItem {
    id: number;
    alert_type: AlertType;
    orphan_id: number | null;
    orphan: {
        id: number;
        orphan_code: string;
        full_name: string;
    } | null;
    sponsorship_id: number | null;
    sponsor_name: string | null;
    title: string;
    message: string;
    due_date: string | null;
    status: AlertStatus;
    created_at: string | null;
}

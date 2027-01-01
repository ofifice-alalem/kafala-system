import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import OrphanShow from './Show';
import type { OrphanDetail } from '@/types/families-orphans';

let mockPermissions = ['orphans.view', 'orphans.update', 'orphans.terminate_benefit', 'guardians.view', 'guardians.create', 'guardians.update', 'sponsorships.view', 'sponsors.view'];
const mockVisit = vi.fn();

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    usePage: () => ({
        props: {
            auth: {
                user: {
                    id: 1,
                    name: 'مسجل',
                    email: 'reg@kafala.local',
                    username: 'reg',
                    role: { code: 'orphan_registrar', name: 'مسجل الأيتام' },
                    permissions: mockPermissions,
                },
            },
            flash: {},
        },
    }),
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        setData: vi.fn(),
        transform: vi.fn(),
        reset: vi.fn(),
        clearErrors: vi.fn(),
        post: vi.fn(),
        patch: vi.fn(),
        processing: false,
        errors: {},
    }),
    router: {
        visit: (...args: unknown[]) => mockVisit(...args),
        post: vi.fn(),
    },
}));

const baseOrphan: OrphanDetail = {
    id: 10,
    orphan_code: 'ORP-0010',
    legacy_serial: 120,
    family_id: 2,
    current_age_bracket_id: null,
    full_name: 'سارة علي',
    national_id: '123456789012',
    is_foreign: false,
    gender: 'female',
    birth_date: '2016-05-01',
    age: 10,
    birth_order: 2,
    benefit_status: 'active',
    benefit_start_date: '2026-01-01',
    benefit_end_date: null,
    benefit_end_reason: null,
    sponsorship_status: 'unsponsored',
    exception_notes: null,
    notes: null,
    remaining_balance: '0.00',
    family: {
        id: 2,
        family_code: 'FAM-0002',
        family_book_number: 'FB-200',
        family_name: 'أسرة الهدى',
        deceased_father_name: 'علي محمد',
        mother_name: 'آمنة',
        mother_status: 'أرملة',
        orphan_type: 'father_deceased',
        members_count: 5,
        primary_phone: '0921234567',
        secondary_phone: null,
        area: 'بنغازي',
        address: null,
        status: 'active',
        notes: 'ملاحظة سرية',
    },
    current_guardian: {
        id: 7,
        full_name: 'آمنة الأم',
        relationship: 'mother',
        national_id: null,
        phone: '0921234567',
        effective_from: '2026-06-01',
        effective_to: null,
        is_current: true,
    },
    guardians: [
        {
            id: 7,
            full_name: 'آمنة الأم',
            relationship: 'mother',
            national_id: null,
            phone: '0921234567',
            effective_from: '2026-06-01',
            effective_to: null,
            is_current: true,
        },
        {
            id: 6,
            full_name: 'سالم العم',
            relationship: 'uncle',
            national_id: null,
            phone: '0910000000',
            effective_from: '2026-01-01',
            effective_to: '2026-05-31',
            is_current: false,
        },
    ],
    sponsorships: [
        {
            id: 50,
            sponsor_id: 20,
            sponsor_code: 'SPN-0020',
            sponsor_name: 'مؤسسة الخير',
            age_bracket_name: '6-12',
            rate_total: '150.00',
            sponsorship_type: 'private',
            duration_label: null,
            start_date: '2026-01-01',
            end_date: null,
            start_billing_year: 2026,
            start_billing_month: 1,
            status: 'active',
            end_reason: null,
            notes: 'عقد نشط',
        },
    ],
};

describe('Orphan Show page', () => {
    beforeEach(() => {
        mockPermissions = ['orphans.view', 'orphans.update', 'orphans.terminate_benefit', 'guardians.view', 'guardians.create', 'guardians.update', 'sponsorships.view', 'sponsors.view'];
        mockVisit.mockClear();
    });

    it('renders dynamic age, remaining balance, sponsorship_status, tabs, timeline, and hides notes when unauthorized', async () => {
        const user = userEvent.setup();
        render(
            <OrphanShow
                orphan={{ ...baseOrphan, sponsorship_status: 'sponsored' }}
                canViewFamilyNotes={false}
                canTerminateBenefit={true}
                canViewSponsorships={true}
            />,
        );

        expect(screen.getByText('10')).toBeInTheDocument();
        expect(screen.getByText('0.00')).toBeInTheDocument();
        expect(screen.getByText('مكفول')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'إنهاء الاستفادة' })).toBeInTheDocument();

        await user.click(screen.getByRole('tab', { name: 'الأسرة' }));
        expect(screen.getByText('أسرة الهدى')).toBeInTheDocument();
        expect(screen.queryByText('ملاحظة سرية')).not.toBeInTheDocument();

        await user.click(screen.getByRole('tab', { name: /سجل المسؤولين/ }));
        expect(screen.getByText('آمنة الأم')).toBeInTheDocument();
        expect(screen.getByText('سالم العم')).toBeInTheDocument();

        await user.click(screen.getByRole('tab', { name: /سجل الكفالات/ }));
        expect(screen.getByText(/سيُفعَّل في المرحلة 03/)).toBeInTheDocument();
        expect(screen.getByText('قيمة العقد: 150.00')).toBeInTheDocument();
        await user.click(screen.getByRole('button', { name: 'مؤسسة الخير' }));
        expect(mockVisit).toHaveBeenCalledWith('/sponsors/20');
    });

    it('hides sponsorships tab when canViewSponsorships is false and hides sponsor link without sponsors.view', async () => {
        mockPermissions = ['orphans.view'];
        const { unmount } = render(
            <OrphanShow
                orphan={{ ...baseOrphan, sponsorship_status: 'unsponsored', sponsorships: [] }}
                canViewFamilyNotes={false}
                canTerminateBenefit={false}
                canViewSponsorships={false}
            />,
        );

        expect(screen.getByText('غير مكفول')).toBeInTheDocument();
        expect(screen.queryByRole('tab', { name: /سجل الكفالات/ })).not.toBeInTheDocument();
        unmount();

        mockPermissions = ['orphans.view', 'sponsorships.view'];
        const user = userEvent.setup();
        render(
            <OrphanShow
                orphan={baseOrphan}
                canViewFamilyNotes={false}
                canTerminateBenefit={false}
                canViewSponsorships={true}
            />,
        );
        await user.click(screen.getByRole('tab', { name: /سجل الكفالات/ }));
        expect(screen.queryByRole('button', { name: 'مؤسسة الخير' })).not.toBeInTheDocument();
    });

    it('hides terminate action and omits benefit_status selector when already terminated', async () => {
        const user = userEvent.setup();
        render(
            <OrphanShow
                orphan={{
                    ...baseOrphan,
                    benefit_status: 'terminated',
                    benefit_end_date: '2026-12-31',
                    benefit_end_reason: 'بلوغ السن القانوني',
                }}
                canViewFamilyNotes={true}
                canTerminateBenefit={true}
                canViewSponsorships={true}
            />,
        );

        expect(screen.queryByRole('button', { name: 'إنهاء الاستفادة' })).not.toBeInTheDocument();
        expect(screen.getByText('بلوغ السن القانوني')).toBeInTheDocument();

        await user.click(screen.getByRole('tab', { name: 'الأسرة' }));
        expect(screen.getByText('ملاحظة سرية')).toBeInTheDocument();
    });

    it('renders entitlements & disbursements tab with 3 separated KPIs only when canViewDisbursements is true', async () => {
        const user = userEvent.setup();
        const { unmount } = render(
            <OrphanShow
                orphan={baseOrphan}
                canViewFamilyNotes={false}
                canTerminateBenefit={false}
                canViewSponsorships={false}
                canViewDisbursements={false}
            />,
        );

        expect(screen.queryByRole('tab', { name: /المستحقات والصرف/ })).not.toBeInTheDocument();
        unmount();

        render(
            <OrphanShow
                orphan={baseOrphan}
                canViewFamilyNotes={false}
                canTerminateBenefit={false}
                canViewSponsorships={false}
                canViewDisbursements={true}
                canCreateDisbursement={true}
                canPrintDisbursement={true}
                entitlements={{
                    allocated_total: '435.00',
                    disbursed_total: '290.00',
                    available_restricted_balance: '145.00',
                }}
                disbursements={[
                    {
                        id: 9,
                        disbursement_number: 'DSB-2027-000009',
                        guardian_name: 'آمنة الأم',
                        guardian_is_current: true,
                        payment_method_name: 'نقداً',
                        disbursement_date: '2027-01-01',
                        total_amount: '290.00',
                        status: 'posted',
                        reversed_disbursement_id: null,
                        reversed_disbursement_number: null,
                        reversal_disbursement_number: null,
                        created_by_name: 'موظف الصرف',
                    },
                ]}
                paymentMethods={[{ id: 1, name: 'نقداً' }]}
            />,
        );

        await user.click(screen.getByRole('tab', { name: /المستحقات والصرف/ }));
        expect(screen.getByText('435.00')).toBeInTheDocument();
        expect(screen.getByText('145.00')).toBeInTheDocument();
        expect(screen.getByText('DSB-2027-000009')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'تسجيل صرف جديد' })).toBeInTheDocument();
    });
});

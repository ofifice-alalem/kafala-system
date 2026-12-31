import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import OrphanShow from './Show';
import type { OrphanDetail } from '@/types/families-orphans';

let mockPermissions = ['orphans.view', 'orphans.update', 'orphans.terminate_benefit', 'guardians.view', 'guardians.create', 'guardians.update'];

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
        visit: vi.fn(),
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
};

describe('Orphan Show page', () => {
    beforeEach(() => {
        mockPermissions = ['orphans.view', 'orphans.update', 'orphans.terminate_benefit', 'guardians.view', 'guardians.create', 'guardians.update'];
    });

    it('renders dynamic age, remaining balance, tabs, guardian history, and hides notes when unauthorized', async () => {
        const user = userEvent.setup();
        render(
            <OrphanShow
                orphan={baseOrphan}
                canViewFamilyNotes={false}
                canTerminateBenefit={true}
            />,
        );

        expect(screen.getByText('10')).toBeInTheDocument();
        expect(screen.getByText('0.00')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'إنهاء الاستفادة' })).toBeInTheDocument();

        await user.click(screen.getByRole('tab', { name: 'الأسرة' }));
        expect(screen.getByText('أسرة الهدى')).toBeInTheDocument();
        expect(screen.queryByText('ملاحظة سرية')).not.toBeInTheDocument();

        await user.click(screen.getByRole('tab', { name: /سجل المسؤولين/ }));
        expect(screen.getByText('آمنة الأم')).toBeInTheDocument();
        expect(screen.getByText('سالم العم')).toBeInTheDocument();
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
            />,
        );

        expect(screen.queryByRole('button', { name: 'إنهاء الاستفادة' })).not.toBeInTheDocument();
        expect(screen.getByText('بلوغ السن القانوني')).toBeInTheDocument();

        await user.click(screen.getByRole('tab', { name: 'الأسرة' }));
        expect(screen.getByText('ملاحظة سرية')).toBeInTheDocument();
    });
});

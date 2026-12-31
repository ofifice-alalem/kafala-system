import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import FamiliesIndex from './Index';

const mockGet = vi.fn();
const mockVisit = vi.fn();
let mockRoleCode = 'orphan_registrar';
let mockPermissions = ['families.view', 'families.create', 'families.update'];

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
                    role: { code: mockRoleCode, name: 'دور' },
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
        get: (...args: unknown[]) => mockGet(...args),
        visit: (...args: unknown[]) => mockVisit(...args),
        post: vi.fn(),
    },
}));

describe('Families Index page', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        mockRoleCode = 'orphan_registrar';
        mockPermissions = ['families.view', 'families.create', 'families.update'];
    });

    it('renders EmptyState when no families exist and hides create button for read-only auditor', () => {
        mockRoleCode = 'management_auditor';
        mockPermissions = ['families.view'];

        render(
            <FamiliesIndex
                families={{ data: [], current_page: 1, last_page: 1, total: 0 }}
                filters={{ search: '', status: '' }}
            />,
        );

        expect(screen.getByText('لا توجد أسر مطابقة')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'أسرة جديدة' })).not.toBeInTheDocument();
    });

    it('renders family rows, preserves search query, and shows create button for registrar', async () => {
        const user = userEvent.setup();

        render(
            <FamiliesIndex
                families={{
                    data: [
                        {
                            id: 5,
                            family_code: 'FAM-0005',
                            family_book_number: 'FB-555',
                            family_name: 'أسرة الأمل',
                            deceased_father_name: 'أحمد سالم',
                            mother_name: 'فاطمة',
                            orphan_type: 'father_deceased',
                            members_count: 4,
                            primary_phone: '0911111111',
                            area: 'طرابلس',
                            status: 'active',
                            orphans_count: 3,
                        },
                    ],
                    current_page: 1,
                    last_page: 1,
                    total: 1,
                }}
                filters={{ search: 'أمل', status: 'active' }}
            />,
        );

        expect(screen.getByText('FAM-0005')).toBeInTheDocument();
        expect(screen.getByText('أسرة الأمل')).toBeInTheDocument();

        await user.click(screen.getByRole('button', { name: 'أسرة جديدة' }));
        expect(mockVisit).toHaveBeenCalledWith('/families/create');

        await user.click(screen.getByRole('button', { name: 'عرض' }));
        expect(mockVisit).toHaveBeenCalledWith('/families/5');

        await user.click(screen.getByRole('button', { name: 'بحث' }));
        expect(mockGet).toHaveBeenCalledWith(
            '/families',
            { search: 'أمل', status: 'active' },
            { preserveState: true, replace: true },
        );
    });
});

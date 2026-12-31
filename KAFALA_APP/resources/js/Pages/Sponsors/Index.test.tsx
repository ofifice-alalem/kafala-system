import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import SponsorsIndex from './Index';

let mockPermissions = ['sponsors.view'];

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    usePage: () => ({
        props: {
            auth: {
                user: {
                    id: 1,
                    name: 'Test User',
                    email: 'test@example.com',
                    username: 'tester',
                    role: 'custom',
                    permissions: mockPermissions,
                },
            },
            flash: {},
        },
    }),
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        errors: {},
        processing: false,
        setData: vi.fn(),
        transform: vi.fn(),
        reset: vi.fn(),
        post: vi.fn(),
    }),
    router: {
        get: vi.fn(),
        visit: vi.fn(),
    },
}));

describe('Sponsors Index page', () => {
    it('renders EmptyState and hides create button for view-only users', () => {
        mockPermissions = ['sponsors.view'];

        render(
            <SponsorsIndex
                sponsors={{ data: [], current_page: 1, last_page: 1, total: 0 }}
                filters={{ search: '', sponsor_type: '', status: '' }}
            />,
        );

        expect(screen.getByText('لا يوجد كفلاء مطابقون')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'كفيل جديد' })).not.toBeInTheDocument();
    });

    it('renders sponsor rows and shows create button when user has sponsors.create', () => {
        mockPermissions = ['sponsors.view', 'sponsors.create'];

        render(
            <SponsorsIndex
                sponsors={{
                    data: [
                        {
                            id: 1,
                            sponsor_code: 'SPN-0001',
                            full_name: 'مؤسسة الخير',
                            sponsor_type: 'organization',
                            national_id: '208644/ط',
                            phone: '0912345678',
                            secondary_phone: null,
                            email: null,
                            status: 'active',
                        },
                    ],
                    current_page: 1,
                    last_page: 1,
                    total: 1,
                }}
                filters={{ search: 'الخير', sponsor_type: 'organization', status: 'active' }}
            />,
        );

        expect(screen.getByText('SPN-0001')).toBeInTheDocument();
        expect(screen.getByText('مؤسسة الخير')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'كفيل جديد' })).toBeInTheDocument();
    });
});

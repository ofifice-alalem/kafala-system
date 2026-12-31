import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import Login from './Login';
import { THEME_STORAGE_KEY } from '@/lib/theme';

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    useForm: () => ({
        data: { login: '', password: '', remember: false },
        setData: vi.fn(),
        post: vi.fn(),
        processing: false,
        errors: {},
        reset: vi.fn(),
    }),
}));

describe('Login page MIRAGE Architectural Editorial Split', () => {
    beforeEach(() => {
        window.localStorage.clear();
        document.documentElement.classList.remove('dark');
    });

    it('uses transparent root over body canvas glow and renders both theme architectural scenes', () => {
        const { container } = render(<Login />);

        expect(document.documentElement.classList.contains('dark')).toBe(false);
        expect(container.firstElementChild?.className).toContain('bg-transparent');
        expect(container.querySelector('img[src="/images/login-arch-light.jpg"]')).not.toBeNull();
        expect(container.querySelector('img[src="/images/login-arch-dark.jpg"]')).not.toBeNull();
    });

    it('renders accessible RTL form fields and persists kafala_theme across toggles', async () => {
        const user = userEvent.setup();
        window.localStorage.setItem(THEME_STORAGE_KEY, 'not-valid');
        render(<Login />);

        expect(document.documentElement.classList.contains('dark')).toBe(false);
        expect(screen.getByLabelText(/البريد الإلكتروني أو اسم المستخدم/)).toBeInTheDocument();
        expect(screen.getByLabelText(/^كلمة المرور/)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'دخول' })).toBeInTheDocument();

        await user.click(screen.getByRole('button', { name: 'الوضع الداكن' }));
        expect(document.documentElement.classList.contains('dark')).toBe(true);
        expect(window.localStorage.getItem(THEME_STORAGE_KEY)).toBe('dark');

        await user.click(screen.getByRole('button', { name: 'الوضع الفاتح' }));
        expect(document.documentElement.classList.contains('dark')).toBe(false);
        expect(window.localStorage.getItem(THEME_STORAGE_KEY)).toBe('light');
    });
});

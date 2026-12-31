import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { vi } from 'vitest';
import Login from './Login';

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
        document.documentElement.classList.remove('dark');
    });

    it('uses transparent root over body canvas glow and renders both theme architectural scenes', () => {
        const { container } = render(<Login />);

        expect(document.documentElement.classList.contains('dark')).toBe(false);
        expect(container.firstElementChild?.className).toContain('bg-transparent');
        expect(container.querySelector('img[src="/images/login-arch-light.jpg"]')).not.toBeNull();
        expect(container.querySelector('img[src="/images/login-arch-dark.jpg"]')).not.toBeNull();
    });

    it('renders accessible RTL form fields and toggles light/dark modes', async () => {
        const user = userEvent.setup();
        render(<Login />);

        expect(screen.getByLabelText(/البريد الإلكتروني أو اسم المستخدم/)).toBeInTheDocument();
        expect(screen.getByLabelText(/^كلمة المرور/)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'دخول' })).toBeInTheDocument();

        const toggle = screen.getByRole('button', { name: 'الوضع الداكن' });
        await user.click(toggle);
        expect(document.documentElement.classList.contains('dark')).toBe(true);

        const lightToggle = screen.getByRole('button', { name: 'الوضع الفاتح' });
        await user.click(lightToggle);
        expect(document.documentElement.classList.contains('dark')).toBe(false);
    });
});

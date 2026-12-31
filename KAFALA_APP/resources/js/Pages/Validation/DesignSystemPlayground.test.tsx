import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import DesignSystemPlayground from './DesignSystemPlayground';

describe('Full MIRAGE Design System Catalog inside Laravel + Inertia', () => {
    const defaultProps = {
        appName: 'منظومة كفالة الأيتام',
        laravelVersion: '13.50.0',
        phpVersion: '8.4.1',
    };

    it('renders Inertia props and all 7 MIRAGE catalog navigation sections in RTL', () => {
        render(<DesignSystemPlayground {...defaultProps} />);

        expect(document.documentElement).toHaveAttribute('dir', 'rtl');
        expect(screen.getByText(/عرض كامل لمكونات MIRAGE داخل Laravel \+ Inertia/)).toBeInTheDocument();
        expect(screen.getByText(/Laravel 13\.50\.0 · PHP 8\.4\.1/)).toBeInTheDocument();

        for (const section of [
            'لوحة التحكم',
            'الألوان والخطوط',
            'الأزرار والتحكم',
            'النماذج والمدخلات',
            'الجداول والبيانات',
            'السجل الزمني',
            'التنبيهات والنوافذ',
        ]) {
            expect(screen.getAllByRole('button', { name: section }).length).toBeGreaterThan(0);
        }
    });

    it('navigates across sections (forms, tables, timeline, overlays) interactively', async () => {
        const user = userEvent.setup();
        render(<DesignSystemPlayground {...defaultProps} />);

        await user.click(screen.getAllByRole('button', { name: 'النماذج والمدخلات' })[0]);
        expect(screen.getByRole('heading', { name: 'النماذج والمدخلات' })).toBeInTheDocument();

        await user.click(screen.getAllByRole('button', { name: 'الجداول والبيانات' })[0]);
        expect(screen.getByRole('table')).toBeInTheDocument();

        await user.click(screen.getAllByRole('button', { name: 'السجل الزمني' })[0]);
        expect(screen.getByRole('heading', { name: 'السجل الزمني' })).toBeInTheDocument();

        await user.click(screen.getAllByRole('button', { name: 'التنبيهات والنوافذ' })[0]);
        expect(screen.getByRole('heading', { name: 'التنبيهات والنوافذ' })).toBeInTheDocument();
    });

    it('toggles light and dark themes on the document root', async () => {
        const user = userEvent.setup();
        render(<DesignSystemPlayground {...defaultProps} />);

        const darkToggle = screen.getByRole('button', { name: /الوضع الداكن|الوضع الفاتح/ });
        const initialDark = document.documentElement.classList.contains('dark');

        await user.click(darkToggle);
        expect(document.documentElement.classList.contains('dark')).toBe(!initialDark);
    });
});

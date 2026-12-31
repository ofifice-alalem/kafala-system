import '@testing-library/jest-dom/vitest';
import { cleanup } from '@testing-library/react';
import { afterEach, beforeEach } from 'vitest';

beforeEach(() => {
    document.documentElement.setAttribute('lang', 'ar');
    document.documentElement.setAttribute('dir', 'rtl');
    document.documentElement.setAttribute('data-visual-theme', 'modern');
    document.documentElement.classList.remove('dark');
});

afterEach(() => {
    cleanup();
});

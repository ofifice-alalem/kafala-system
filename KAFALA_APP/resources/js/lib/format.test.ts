import { describe, expect, it } from 'vitest';
import { formatDecimal } from './format';

describe('formatDecimal', () => {
    it('never strips zeros from integers', () => {
        expect(formatDecimal('10')).toBe('10');
        expect(formatDecimal('100')).toBe('100');
        expect(formatDecimal(1000)).toBe('1000');
    });

    it('trims only trailing fractional zeros', () => {
        expect(formatDecimal('8.00')).toBe('8');
        expect(formatDecimal('10.00')).toBe('10');
        expect(formatDecimal('5.50')).toBe('5.5');
        expect(formatDecimal('12.34')).toBe('12.34');
    });

    it('handles zero with optional dash', () => {
        expect(formatDecimal('0')).toBe('0');
        expect(formatDecimal('0.00')).toBe('0');
        expect(formatDecimal('0', true)).toBe('--');
        expect(formatDecimal('0.00', true)).toBe('--');
    });
});

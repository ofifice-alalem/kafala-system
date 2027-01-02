/**
 * Formats a numeric/decimal string by trimming trailing zeros strictly after the decimal point.
 * Never strips zeros from integer values (e.g. "10" -> "10", "10.00" -> "10", "5.50" -> "5.5").
 */
export function formatDecimal(value: string | number | null | undefined, dashOnZero = false): string {
    const raw = String(value ?? '0').trim();
    if (raw === '') {
        return dashOnZero ? '--' : '0';
    }

    const formatted = raw.includes('.') ? raw.replace(/(\.\d*?[1-9])0+$/, '$1').replace(/\.0+$/, '') : raw;

    if (formatted === '0' || formatted === '-0') {
        return dashOnZero ? '--' : '0';
    }

    return formatted;
}

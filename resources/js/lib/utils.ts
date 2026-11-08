import { type ClassValue, clsx } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

// Chrome ships without Macedonian locale data and silently falls back to en-US ("1,493.50").
// German uses the same separators as Macedonian (1.493,50), so it stands in when mk is missing.
const NUMBER_LOCALE = Intl.NumberFormat.supportedLocalesOf(['mk-MK']).length ? 'mk-MK' : 'de-DE';

export function formatCurrency(amount: number, currency: string = 'MKD'): string {
    return new Intl.NumberFormat(NUMBER_LOCALE, {
        style: 'currency',
        currency: currency,
        minimumFractionDigits: 2,
    }).format(amount);
}

export function formatDate(date: string): string {
    const d = new Date(date);
    const day = String(d.getDate()).padStart(2, '0');
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const year = d.getFullYear();
    return `${day}.${month}.${year}`;
}

/** dd.mm.yyyy HH:mm in local time, independent of the browser's locale data */
export function formatDateTime(date: string): string {
    const d = new Date(date);
    return `${formatDate(date)} ${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
}

export function formatNumber(num: number, decimals: number = 2): string {
    return new Intl.NumberFormat(NUMBER_LOCALE, {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    }).format(num);
}

/** Sanitizes a quantity input's raw string value to a whole number, truncating
 * any decimal part instead of stripping the "." and concatenating digits
 * (so typing "5.5" ends up "5", not "55"). Keeps '' while the field is empty. */
export function sanitizeIntegerInput(value: string): string {
    if (value === '') return '';
    const n = parseInt(value, 10);
    return Number.isNaN(n) ? '' : String(n);
}

/** Decimal quantity input (кг, л, м, час): accepts "1,5" or "1.5", keeps up to 3 decimals.
 * Keeps '' while the field is empty and a trailing separator while typing ("1,"). */
export function sanitizeDecimalInput(value: string, decimals: number = 3): string {
    if (value === '') return '';
    let v = value.replace(',', '.').replace(/[^0-9.]/g, '');
    const firstDot = v.indexOf('.');
    if (firstDot >= 0) {
        v = v.slice(0, firstDot + 1) + v.slice(firstDot + 1).replace(/\./g, '');
        const [whole, frac] = v.split('.');
        v = `${whole}.${frac.slice(0, decimals)}`;
    }
    return v;
}

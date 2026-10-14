import { usePage } from '@inertiajs/react';
import type { PageProps } from '@/types';

/**
 * Is the company a VAT payer on this date? A non-payer must not show VAT on its documents;
 * a company that registered during the year is a payer from its registration date.
 */
export function useIsVatPayer(date?: string | null): boolean {
    const { auth } = usePage<PageProps>().props;
    const vat = auth.vat;
    if (!vat || vat.status === 'non_payer') {
        return !vat;
    }
    return !vat.registeredFrom || !date || date.slice(0, 10) >= vat.registeredFrom;
}

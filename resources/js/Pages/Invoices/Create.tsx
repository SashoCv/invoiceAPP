import InvoiceForm, { type Rates } from '@/Components/Invoices/InvoiceForm';
import type { OpenAdvance } from '@/Components/InvoiceExtras';
import type { Article, Bundle, Client, Invoice } from '@/types';

interface CreateInvoiceProps {
    clients: Client[];
    articles: Article[];
    bundles?: Bundle[];
    currentYear: number;
    nextSequence: number;
    invoice?: Invoice;
    isDuplicate?: boolean;
    advances?: OpenAdvance[];
    costCenters?: { id: number; code: string; name: string }[];
    rates?: Rates;
}

/** Нова фактура или копија на постоечка (истата форма како „Измени“). */
export default function CreateInvoice({ isDuplicate, ...props }: CreateInvoiceProps) {
    return <InvoiceForm mode={isDuplicate ? 'duplicate' : 'create'} {...props} />;
}

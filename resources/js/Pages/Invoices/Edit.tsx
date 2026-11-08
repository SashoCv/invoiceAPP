import InvoiceForm, { type Rates } from '@/Components/Invoices/InvoiceForm';
import type { OpenAdvance } from '@/Components/InvoiceExtras';
import type { Article, Bundle, Client, Invoice } from '@/types';

interface EditInvoiceProps {
    invoice: Invoice;
    clients: Client[];
    articles: Article[];
    bundles?: Bundle[];
    advances?: OpenAdvance[];
    costCenters?: { id: number; code: string; name: string }[];
    rates?: Rates;
}

/** Измена на нацрт-фактура. Издадена фактура се исправа со сторно или книжно одобрение. */
export default function EditInvoice(props: EditInvoiceProps) {
    return <InvoiceForm mode="edit" {...props} />;
}

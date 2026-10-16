import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate } from '@/lib/utils';
import { FileJson, FileText, QrCode, Send } from 'lucide-react';

export interface EFakturaInvoice {
    id: number; efaktura_status: string | null; efaktura_status_code?: string | null; efaktura_id: string | null;
    efaktura_qr_link?: string | null; efaktura_error?: string | null; efaktura_sent_at: string | null;
}

export const EF_TONE: Record<string, string> = {
    ready: 'bg-gray-100 text-gray-700', sent: 'bg-blue-100 text-blue-700', accepted: 'bg-green-100 text-green-700',
    rejected: 'bg-red-100 text-red-700', cancelled: 'bg-orange-100 text-orange-700',
};

/** е-Фактура на фактурата: испраќање до УЈП, EUID, QR, статус */
export default function EFakturaCard({ invoice }: { invoice: EFakturaInvoice }) {
    const { t } = useTranslation();
    const [eid, setEid] = useState(invoice.efaktura_id ?? '');
    const sent = !!invoice.efaktura_id && invoice.efaktura_status !== 'rejected';

    return (
        <div className="mb-6 rounded-lg border border-indigo-100 bg-indigo-50/40 px-4 py-3 text-sm">
            <div className="flex flex-wrap items-center gap-3">
                <span className="font-medium text-indigo-900">{t('efaktura.title')}</span>
                {invoice.efaktura_status ? (
                    <span className={cn('rounded px-2 py-0.5 text-xs', EF_TONE[invoice.efaktura_status])}>
                        {t(`efaktura.status_${invoice.efaktura_status}`)}{invoice.efaktura_sent_at ? ` · ${formatDate(invoice.efaktura_sent_at)}` : ''}
                    </span>
                ) : (
                    <span className="text-xs text-gray-500">{t('efaktura.not_created')}</span>
                )}
                {invoice.efaktura_id && <span className="font-mono text-xs text-gray-600">EUID {invoice.efaktura_id}</span>}
                <div className="ml-auto flex flex-wrap gap-2">
                    {!sent && <Button size="sm" onClick={() => router.post('/e-invoices/send', { ids: [invoice.id] }, { preserveScroll: true })}><Send className="mr-1.5 h-4 w-4" />{t('efaktura.send')}</Button>}
                    {invoice.efaktura_id && <Button size="sm" variant="outline" asChild><a href={`/invoices/${invoice.id}/efaktura.pdf`} target="_blank" rel="noreferrer"><FileText className="mr-1.5 h-4 w-4" />{t('efaktura.ujp_pdf')}</a></Button>}
                    {invoice.efaktura_qr_link && <Button size="sm" variant="ghost" asChild><a href={invoice.efaktura_qr_link} target="_blank" rel="noreferrer"><QrCode className="mr-1.5 h-4 w-4" />{t('efaktura.verify')}</a></Button>}
                    <Button size="sm" variant="ghost" asChild><a href={`/invoices/${invoice.id}/efaktura.json`}><FileJson className="mr-1.5 h-4 w-4" />JSON</a></Button>
                    <Button size="sm" variant="ghost" asChild><a href="/e-invoices">{t('efaktura.nav')} →</a></Button>
                </div>
            </div>
            {invoice.efaktura_error && <p className="mt-2 rounded bg-red-50 px-2 py-1 text-xs text-red-700">{invoice.efaktura_error}</p>}
            {!sent && (
                <div className="mt-2 flex items-center gap-2">
                    <Input className="h-8 w-64" placeholder={t('efaktura.eid_manual')} value={eid} onChange={(e) => setEid(e.target.value)} />
                    <Button size="sm" variant="ghost" disabled={!eid} onClick={() => router.post(`/invoices/${invoice.id}/efaktura`, { efaktura_status: 'sent', efaktura_id: eid }, { preserveScroll: true })}>{t('efaktura.mark')}</Button>
                </div>
            )}
        </div>
    );
}

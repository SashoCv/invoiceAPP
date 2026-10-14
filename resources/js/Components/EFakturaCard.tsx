import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate } from '@/lib/utils';
import { FileCode, Send } from 'lucide-react';

export interface EFakturaInvoice { id: number; efaktura_status: string | null; efaktura_id: string | null; efaktura_sent_at: string | null }

const TONE: Record<string, string> = { ready: 'bg-gray-100 text-gray-700', sent: 'bg-blue-100 text-blue-700', accepted: 'bg-green-100 text-green-700', rejected: 'bg-red-100 text-red-700' };

/** е-Фактура на фактурата: UBL XML, статус и eID од УЈП */
export default function EFakturaCard({ invoice }: { invoice: EFakturaInvoice }) {
    const { t } = useTranslation();
    const [eid, setEid] = useState(invoice.efaktura_id ?? '');
    const save = (status: string | null) => router.post(`/invoices/${invoice.id}/efaktura`, { efaktura_status: status, efaktura_id: eid || null }, { preserveScroll: true });

    return (
        <div className="mb-6 flex flex-wrap items-center gap-3 rounded-lg border border-dashed border-gray-200 bg-gray-50/60 px-4 py-3 text-sm">
            <span className="font-medium text-gray-700">{t('efaktura.title')}</span>
            {invoice.efaktura_status ? (
                <span className={cn('rounded px-2 py-0.5 text-xs', TONE[invoice.efaktura_status])}>
                    {t(`efaktura.status_${invoice.efaktura_status}`)}{invoice.efaktura_sent_at ? ` · ${formatDate(invoice.efaktura_sent_at)}` : ''}
                </span>
            ) : (
                <Button size="sm" onClick={() => router.post('/e-invoices', { ids: [invoice.id] })}>{t('efaktura.make')}</Button>
            )}
            <Button variant="outline" size="sm" asChild>
                <a href={`/invoices/${invoice.id}/ubl`}><FileCode className="mr-1.5 h-4 w-4" />{t('efaktura.download_xml')}</a>
            </Button>
            <Button size="sm" variant="ghost" asChild><a href="/e-invoices">{t('efaktura.nav')} →</a></Button>
            <Button size="sm" disabled title={t('efaktura.send_pending')}><Send className="mr-1.5 h-4 w-4" />{t('efaktura.send')}</Button>
            <div className="ml-auto flex items-center gap-2">
                <Input className="h-8 w-56" placeholder={t('efaktura.eid')} value={eid} onChange={(e) => setEid(e.target.value)} />
                <Button size="sm" variant="ghost" onClick={() => save(eid ? 'accepted' : 'sent')}>{t('efaktura.mark')}</Button>
                {invoice.efaktura_status && <Button size="sm" variant="ghost" onClick={() => save(null)}>✕</Button>}
            </div>
            <p className="w-full text-[11px] text-gray-400">{t('efaktura.hint')}</p>
        </div>
    );
}

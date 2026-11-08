import { FormEventHandler } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Card, CardContent } from '@/Components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { useIsVatPayer } from '@/hooks/use-vat';
import { formatNumber } from '@/lib/utils';
import { ArrowLeft } from 'lucide-react';
import { DateInput } from '@/Components/ui/date-input';

interface Props {
    clients: { id: number; name: string; company: string | null }[];
    costCenters: { id: number; code: string; name: string }[];
}

/** Авансна фактура: примениот аванс (со ДДВ) се оданочува при наплата; во конечната фактура се одбива */
export default function AdvanceInvoice({ clients, costCenters }: Props) {
    const { t } = useTranslation();
    const form = useForm({
        client_id: '', currency: 'MKD', issue_date: new Date().toISOString().slice(0, 10), description: t('documents.advance_default'),
        amount: '', tax_rate: '18', notes: '', cost_center_id: '',
    });
    const isPayer = useIsVatPayer(form.data.issue_date);
    const rate = isPayer ? Number(form.data.tax_rate) : 0;
    const gross = Number(form.data.amount) || 0;
    const base = gross / (1 + rate / 100);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, tax_rate: isPayer ? d.tax_rate : '0' }));
        form.post('/advance-invoices');
    };
    const select = 'mt-1 h-10 w-full rounded-md border border-gray-200 bg-white px-2 text-sm';

    return (
        <AppLayout>
            <Head title={t('documents.type_advance')} />
            <div className="mx-auto max-w-3xl">
                <Button variant="ghost" size="sm" asChild className="mb-4">
                    <Link href="/invoices" className="flex items-center gap-2"><ArrowLeft className="h-4 w-4" />{t('invoices.back_to_list')}</Link>
                </Button>
                <h1 className="text-2xl font-bold text-gray-900">{t('documents.type_advance')}</h1>
                <p className="mt-1 mb-6 text-sm text-gray-500">{t('documents.advance_hint')}</p>
                <form onSubmit={submit}>
                    <Card>
                        <CardContent className="grid gap-4 pt-6 md:grid-cols-2">
                            <div>
                                <Label>{t('invoices.client')} *</Label>
                                <select className={select} value={form.data.client_id} onChange={(e) => form.setData('client_id', e.target.value)}>
                                    <option value="">—</option>
                                    {clients.map((c) => <option key={c.id} value={c.id}>{c.company || c.name}</option>)}
                                </select>
                                {form.errors.client_id && <p className="mt-1 text-xs text-red-600">{form.errors.client_id}</p>}
                            </div>
                            <div>
                                <Label>{t('documents.advance_date')} *</Label>
                                <DateInput className="mt-1" value={form.data.issue_date} onChange={(e) => form.setData('issue_date', e.target.value)} error={form.errors.issue_date} />
                            </div>
                            <div className="md:col-span-2">
                                <Label>{t('invoices.description')} *</Label>
                                <Input className="mt-1" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} error={form.errors.description} />
                            </div>
                            <div>
                                <Label>{t('documents.advance_amount')} *</Label>
                                <Input type="number" min="0" step="0.01" className="mt-1" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} error={form.errors.amount} />
                            </div>
                            <div className="grid grid-cols-2 gap-2">
                                <div>
                                    <Label>{t('invoices.currency')}</Label>
                                    <select className={select} value={form.data.currency} onChange={(e) => form.setData('currency', e.target.value)}>
                                        {['MKD', 'EUR', 'USD'].map((c) => <option key={c}>{c}</option>)}
                                    </select>
                                </div>
                                <div>
                                    <Label>{t('invoices.tax_rate')}</Label>
                                    <select className={select} disabled={!isPayer} value={isPayer ? form.data.tax_rate : '0'} onChange={(e) => form.setData('tax_rate', e.target.value)}>
                                        {['18', '10', '5', '0'].map((r) => <option key={r} value={r}>{r}%</option>)}
                                    </select>
                                </div>
                            </div>
                            {costCenters.length > 0 && (
                                <div>
                                    <Label>{t('cost_centers.single')}</Label>
                                    <select className={select} value={form.data.cost_center_id} onChange={(e) => form.setData('cost_center_id', e.target.value)}>
                                        <option value="">—</option>
                                        {costCenters.map((c) => <option key={c.id} value={c.id}>{c.code} {c.name}</option>)}
                                    </select>
                                </div>
                            )}
                            <div className="rounded-md bg-gray-50 p-3 text-sm md:col-span-2">
                                <div className="flex justify-between"><span className="text-gray-600">{t('documents.advance_base')}</span><span>{formatNumber(base, 2)}</span></div>
                                <div className="flex justify-between"><span className="text-gray-600">{t('documents.vat')} {rate}%</span><span>{formatNumber(gross - base, 2)}</span></div>
                                <div className="flex justify-between font-semibold"><span>{t('invoices.total')}</span><span>{formatNumber(gross, 2)} {form.data.currency}</span></div>
                            </div>
                            <div className="md:col-span-2">
                                <Label>{t('invoices.notes')}</Label>
                                <Textarea className="mt-1" rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
                            </div>
                        </CardContent>
                    </Card>
                    <div className="mt-6 flex justify-end gap-3">
                        <Button variant="outline" asChild><Link href="/invoices">{t('general.cancel')}</Link></Button>
                        <Button type="submit" disabled={form.processing || !form.data.client_id || gross <= 0} loading={form.processing}>{t('documents.issue')}</Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}

import { FormEventHandler } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { useIsVatPayer } from '@/hooks/use-vat';
import { formatNumber } from '@/lib/utils';
import { ArrowLeft, Plus, Trash2 } from 'lucide-react';
import { DateInput } from '@/Components/ui/date-input';

interface Line { description: string; code: string; quantity: number; unit_price: number; tax_rate: number; discount: number; article_id: string; max?: number }
interface OriginalItem { id: number; description: string; code: string | null; quantity: number; unit_price: number; tax_rate: number; discount: number; article_id: number | null }
interface Props {
    type: 'credit_note' | 'debit_note';
    original: { id: number; invoice_number: string; client_id: number; currency: string; vat_regime?: string; items: OriginalItem[]; client?: { name: string; company: string | null } } | null;
    clients: { id: number; name: string; company: string | null }[];
    articles: { id: number; name: string; code: string | null; price: number; tax_rate: number }[];
    reasons: { code: string; label: string }[];
    costCenters: { id: number; code: string; name: string }[];
}

/** Книжно одобрение (намалување: поврат, попуст, грешка во цена) или задолжение кон фактура */
export default function InvoiceNote({ type, original, clients, articles, reasons, costCenters }: Props) {
    const { t } = useTranslation();
    const credit = type === 'credit_note';
    const blank: Line = { description: '', code: '', quantity: 1, unit_price: 0, tax_rate: 18, discount: 0, article_id: '' };
    const today = new Date().toISOString().slice(0, 10);
    const form = useForm({
        type,
        related_invoice_id: original?.id ?? null,
        client_id: original ? String(original.client_id) : '',
        currency: original?.currency ?? 'MKD',
        issue_date: today,
        due_date: today,
        reason_code: credit ? 'C03' : 'C01',
        reason: '',
        notes: '',
        cost_center_id: '',
        items: [{ ...blank, description: credit ? t('documents.default_credit_line') : '' }] as Line[],
    });
    const isPayer = useIsVatPayer(form.data.issue_date) && !(original?.vat_regime ?? 'standard').startsWith('reverse');

    const setLine = (i: number, patch: Partial<Line>) => form.setData('items', form.data.items.map((l, j) => (j === i ? { ...l, ...patch } : l)));
    const fromOriginal = (it: OriginalItem) => form.setData('items', [...form.data.items.filter((l) => l.description || l.unit_price), {
        description: it.description, code: it.code ?? '', quantity: Math.abs(it.quantity), unit_price: Number(it.unit_price), tax_rate: Number(it.tax_rate),
        discount: Number(it.discount ?? 0), article_id: it.article_id ? String(it.article_id) : '', max: Math.abs(it.quantity),
    }]);
    const base = (l: Line) => l.quantity * l.unit_price * (1 - (l.discount || 0) / 100);
    const net = form.data.items.reduce((s, l) => s + base(l), 0);
    const tax = form.data.items.reduce((s, l) => s + base(l) * (isPayer ? l.tax_rate : 0) / 100, 0);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, items: d.items.map((l) => ({ ...l, tax_rate: isPayer ? l.tax_rate : 0, article_id: l.article_id || null })) }));
        form.post('/invoice-notes');
    };

    return (
        <AppLayout>
            <Head title={t(`documents.type_${type}`)} />
            <div className="mx-auto max-w-5xl">
                <Button variant="ghost" size="sm" asChild className="mb-4">
                    <Link href={original ? `/invoices/${original.id}` : '/invoices'} className="flex items-center gap-2"><ArrowLeft className="h-4 w-4" />{t('invoices.back_to_list')}</Link>
                </Button>
                <h1 className="text-2xl font-bold text-gray-900">{t(`documents.type_${type}`)}{original ? ` — ${original.invoice_number}` : ''}</h1>
                <p className="mt-1 mb-6 max-w-3xl text-sm text-gray-500">{t(credit ? 'documents.credit_hint' : 'documents.debit_hint')}</p>

                <form onSubmit={submit} className="space-y-6">
                    <Card>
                        <CardContent className="grid gap-4 pt-6 md:grid-cols-3">
                            {!original && (
                                <>
                                    <div>
                                        <Label>{t('invoices.client')} *</Label>
                                        <select className="mt-1 h-10 w-full rounded-md border border-gray-200 bg-white px-2 text-sm" value={form.data.client_id} onChange={(e) => form.setData('client_id', e.target.value)}>
                                            <option value="">—</option>
                                            {clients.map((c) => <option key={c.id} value={c.id}>{c.company || c.name}</option>)}
                                        </select>
                                        {form.errors.client_id && <p className="mt-1 text-xs text-red-600">{form.errors.client_id}</p>}
                                    </div>
                                    <div>
                                        <Label>{t('invoices.currency')}</Label>
                                        <select className="mt-1 h-10 w-full rounded-md border border-gray-200 bg-white px-2 text-sm" value={form.data.currency} onChange={(e) => form.setData('currency', e.target.value)}>
                                            {['MKD', 'EUR', 'USD'].map((c) => <option key={c}>{c}</option>)}
                                        </select>
                                    </div>
                                </>
                            )}
                            {original && (
                                <div>
                                    <Label>{t('invoices.client')}</Label>
                                    <div className="mt-1 flex h-10 items-center rounded-md bg-gray-50 px-3 text-sm">{original.client?.company || original.client?.name}</div>
                                </div>
                            )}
                            <div>
                                <Label>{t('invoices.issue_date')} *</Label>
                                <DateInput className="mt-1" value={form.data.issue_date} onChange={(e) => form.setData('issue_date', e.target.value)} error={form.errors.issue_date} />
                            </div>
                            <div>
                                <Label>{t('invoices.due_date')}</Label>
                                <DateInput className="mt-1" value={form.data.due_date} onChange={(e) => form.setData('due_date', e.target.value)} error={form.errors.due_date} />
                            </div>
                            <div>
                                <Label>{t('documents.reason')}</Label>
                                <select className="mt-1 h-10 w-full rounded-md border border-gray-200 bg-white px-2 text-sm" value={form.data.reason_code} onChange={(e) => form.setData('reason_code', e.target.value)}>
                                    {reasons.map((r) => <option key={r.code} value={r.code}>{r.code} — {r.label}</option>)}
                                </select>
                            </div>
                            <div className="md:col-span-2">
                                <Label>{t('documents.reason_comment')}</Label>
                                <Input className="mt-1" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
                            </div>
                            {costCenters.length > 0 && !original && (
                                <div>
                                    <Label>{t('cost_centers.single')}</Label>
                                    <select className="mt-1 h-10 w-full rounded-md border border-gray-200 bg-white px-2 text-sm" value={form.data.cost_center_id} onChange={(e) => form.setData('cost_center_id', e.target.value)}>
                                        <option value="">—</option>
                                        {costCenters.map((c) => <option key={c.id} value={c.id}>{c.code} {c.name}</option>)}
                                    </select>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    {original && credit && (
                        <Card>
                            <CardHeader><CardTitle className="text-base">{t('documents.from_original')}</CardTitle></CardHeader>
                            <CardContent className="space-y-1 text-sm">
                                {original.items.map((it) => (
                                    <div key={it.id} className="flex items-center justify-between gap-3 border-b py-1 last:border-0">
                                        <span>{it.description} <span className="text-gray-400">× {it.quantity} · {formatNumber(Number(it.unit_price), 2)}</span></span>
                                        <Button type="button" size="sm" variant="outline" onClick={() => fromOriginal(it)}>{t('documents.add_return')}</Button>
                                    </div>
                                ))}
                            </CardContent>
                        </Card>
                    )}

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <CardTitle className="text-base">{t('invoices.items')}</CardTitle>
                            <Button type="button" variant="outline" size="sm" onClick={() => form.setData('items', [...form.data.items, blank])}><Plus className="mr-2 h-4 w-4" />{t('invoices.add_item')}</Button>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {form.data.items.map((l, i) => (
                                <div key={i} className="grid grid-cols-2 gap-2 rounded-lg border bg-gray-50 p-3 md:grid-cols-12">
                                    <div className="col-span-2 md:col-span-4">
                                        <Label className="text-xs">{t('invoices.description')}</Label>
                                        <Input className="mt-1" value={l.description} onChange={(e) => setLine(i, { description: e.target.value })} error={(form.errors as Record<string, string>)[`items.${i}.description`]} />
                                    </div>
                                    {credit && (
                                        <div className="col-span-2 md:col-span-2">
                                            <Label className="text-xs">{t('documents.return_article')}</Label>
                                            <select className="mt-1 h-10 w-full rounded-md border border-gray-200 bg-white px-2 text-xs" value={l.article_id} onChange={(e) => setLine(i, { article_id: e.target.value })}>
                                                <option value="">{t('documents.no_stock')}</option>
                                                {articles.map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}
                                            </select>
                                        </div>
                                    )}
                                    <div className="md:col-span-1">
                                        <Label className="text-xs">{t('invoices.quantity')}</Label>
                                        <Input type="number" min="0.001" step="0.001" max={l.max} inputMode="decimal" className="mt-1" value={l.quantity} onChange={(e) => setLine(i, { quantity: Math.round(Number(e.target.value) * 1000) / 1000 || 0 })} />
                                    </div>
                                    <div className="md:col-span-2">
                                        <Label className="text-xs">{t('invoices.unit_price')}</Label>
                                        <Input type="number" min="0" step="0.01" className="mt-1" value={l.unit_price} onChange={(e) => setLine(i, { unit_price: Number(e.target.value) || 0 })} />
                                    </div>
                                    <div className="md:col-span-1">
                                        <Label className="text-xs">{t('invoices.discount')}</Label>
                                        <Input type="number" min="0" max="100" className="mt-1" value={l.discount} onChange={(e) => setLine(i, { discount: Number(e.target.value) || 0 })} />
                                    </div>
                                    <div className="md:col-span-1">
                                        <Label className="text-xs">{t('invoices.tax_rate')}</Label>
                                        <Input type="number" min="0" className="mt-1" disabled={!isPayer} value={isPayer ? l.tax_rate : 0} onChange={(e) => setLine(i, { tax_rate: Number(e.target.value) || 0 })} />
                                    </div>
                                    <div className="flex items-end justify-end md:col-span-1">
                                        <Button type="button" variant="ghost" size="icon" disabled={form.data.items.length === 1} onClick={() => form.setData('items', form.data.items.filter((_, j) => j !== i))}><Trash2 className="h-4 w-4 text-destructive" /></Button>
                                    </div>
                                </div>
                            ))}
                            <div className="ml-auto w-72 space-y-1 border-t pt-3 text-sm">
                                <div className="flex justify-between"><span className="text-gray-600">{t('invoices.subtotal')}</span><span>{credit ? '−' : ''}{formatNumber(net, 2)}</span></div>
                                <div className="flex justify-between"><span className="text-gray-600">{t('invoices.tax')}</span><span>{credit ? '−' : ''}{formatNumber(tax, 2)}</span></div>
                                <div className="flex justify-between text-base font-bold"><span>{t('invoices.total')}</span><span>{credit ? '−' : ''}{formatNumber(net + tax, 2)} {form.data.currency}</span></div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="pt-6">
                            <Label>{t('invoices.notes')}</Label>
                            <Textarea className="mt-1" rows={3} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
                        </CardContent>
                    </Card>

                    <div className="flex justify-end gap-3">
                        <Button variant="outline" asChild><Link href={original ? `/invoices/${original.id}` : '/invoices'}>{t('general.cancel')}</Link></Button>
                        <Button type="submit" disabled={form.processing} loading={form.processing}>{t('documents.issue')}</Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}

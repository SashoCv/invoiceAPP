import { FormEventHandler, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import PeriodFilter from '@/Components/Accounting/PeriodFilter';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Card, CardContent } from '@/Components/ui/card';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import { AlertTriangle, FileDown, Minus, Plus, Printer, Trash2 } from 'lucide-react';
import { DateInput } from '@/Components/ui/date-input';

interface Entry { id: number; number: string; type: 'in' | 'out'; date: string; amount: number; partner: string | null; description: string; category: string | null; balance: number; documents: string[] }
interface Doc { id: number; number: string; partner_id: number | null; open: number }
interface Props {
    filters: { from: string; to: string };
    opening: number;
    closing: number;
    entries: Entry[];
    cashMax: number | null;
    daysOverMax: Record<string, number>;
    limits: { eur: number; mkd: number; single: number; monthly: number };
    monthOut: number;
    partners: { id: number; name: string; type: string; kind: string }[];
    openInvoices: Doc[];
    openIncoming: Doc[];
}

const CATS_IN = ['sales', 'bank_withdrawal', 'advance', 'owner', 'other'];
const CATS_OUT = ['bank_deposit', 'expense', 'advance', 'travel', 'salary', 'owner', 'other'];
const today = () => new Date().toISOString().slice(0, 10);

export default function CashIndex({ filters, opening, closing, entries, cashMax, daysOverMax, limits, monthOut, partners, openInvoices, openIncoming }: Props) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const [max, setMax] = useState(cashMax ? String(cashMax) : '');
    const form = useForm({ type: 'in' as 'in' | 'out', date: today(), amount: '', client_id: '', person: '', description: '', category: 'sales', document_id: '' });
    const amount = parseFloat(form.data.amount) || 0;
    const partner = partners.find((p) => String(p.id) === form.data.client_id);
    const docs = (form.data.type === 'in' ? openInvoices : openIncoming).filter((d) => !form.data.client_id || String(d.partner_id) === form.data.client_id);

    const start = (type: 'in' | 'out') => {
        form.reset();
        form.setData((d) => ({ ...d, type, date: today(), category: type === 'in' ? 'sales' : 'expense' }));
        setOpen(true);
    };
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post('/cash', { preserveScroll: true, onSuccess: () => setOpen(false) });
    };

    return (
        <AppLayout>
            <Head title={t('cash.title')} />
            <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900">{t('cash.title')}</h1>
                    <p className="mt-1 text-sm text-gray-500">{t('cash.subtitle')}</p>
                </div>
                <div className="flex gap-2">
                    <Button variant="outline" asChild><a href={`/cash/journal?from=${filters.from}&to=${filters.to}`} target="_blank" rel="noreferrer"><FileDown className="mr-2 h-4 w-4" />{t('cash.journal_pdf')}</a></Button>
                    <Button onClick={() => start('in')}><Plus className="mr-2 h-4 w-4" />{t('cash.new_in')}</Button>
                    <Button variant="outline" onClick={() => start('out')}><Minus className="mr-2 h-4 w-4" />{t('cash.new_out')}</Button>
                </div>
            </div>

            <div className="mb-4"><PeriodFilter url="/cash" from={filters.from} to={filters.to} /></div>

            {Object.keys(daysOverMax).length > 0 && (
                <div className="mb-3 flex gap-2 rounded-md bg-amber-50 p-3 text-sm text-amber-800">
                    <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />{t('cash.over_max', { days: Object.keys(daysOverMax).map(formatDate).join(', ') })}
                </div>
            )}

            <div className="grid gap-6 lg:grid-cols-4">
                <Card className="lg:col-span-3">
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('cash.date')}</TableHead>
                                    <TableHead>{t('cash.number')}</TableHead>
                                    <TableHead>{t('cash.description')}</TableHead>
                                    <TableHead className="text-right">{t('cash.type_in')}</TableHead>
                                    <TableHead className="text-right">{t('cash.type_out')}</TableHead>
                                    <TableHead className="text-right">{t('cash.balance')}</TableHead>
                                    <TableHead className="w-16" />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow className="bg-gray-50 italic"><TableCell colSpan={5}>{t('cash.opening')}</TableCell><TableCell className="text-right">{formatNumber(opening, 2)}</TableCell><TableCell /></TableRow>
                                {entries.length === 0 && <TableRow><TableCell colSpan={7} className="py-8 text-center text-gray-500">{t('cash.no_entries')}</TableCell></TableRow>}
                                {entries.map((e) => (
                                    <TableRow key={e.id}>
                                        <TableCell className="text-gray-500">{formatDate(e.date)}</TableCell>
                                        <TableCell className="font-mono text-xs">{e.number}</TableCell>
                                        <TableCell>
                                            {e.description}
                                            <div className="text-xs text-gray-400">{[e.partner, e.category && t(`cash.cat_${e.category}`), ...e.documents].filter(Boolean).join(' · ')}</div>
                                        </TableCell>
                                        <TableCell className="text-right text-green-700">{e.type === 'in' ? formatNumber(e.amount, 2) : ''}</TableCell>
                                        <TableCell className="text-right text-red-600">{e.type === 'out' ? formatNumber(e.amount, 2) : ''}</TableCell>
                                        <TableCell className={cn('text-right font-medium', cashMax && e.balance > cashMax && 'text-amber-600')}>{formatNumber(e.balance, 2)}</TableCell>
                                        <TableCell className="whitespace-nowrap text-right">
                                            <a href={`/cash/${e.id}/slip`} target="_blank" rel="noreferrer" className="mr-2 inline-block text-gray-400 hover:text-gray-700" title={t('cash.slip')}><Printer className="h-4 w-4" /></a>
                                            <button onClick={() => router.delete(`/cash/${e.id}`, { preserveScroll: true })} className="text-gray-300 hover:text-red-500"><Trash2 className="h-4 w-4" /></button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                                <TableRow className="bg-gray-50 font-semibold"><TableCell colSpan={5}>{t('cash.closing')}</TableCell><TableCell className="text-right">{formatNumber(closing, 2)}</TableCell><TableCell /></TableRow>
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
                <div className="space-y-4">
                    <Card>
                        <CardContent className="space-y-2 pt-6">
                            <Label>{t('cash.cash_max')}</Label>
                            <div className="flex gap-2">
                                <Input type="number" min="0" value={max} onChange={(e) => setMax(e.target.value)} />
                                <Button variant="outline" onClick={() => router.put('/cash/settings', { cash_max: max || null }, { preserveScroll: true })}>{t('cash.save')}</Button>
                            </div>
                            <p className="text-xs text-gray-500">{t('cash.cash_max_hint')}</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="space-y-2 pt-6 text-xs text-gray-600">
                            <p>• {t('cash.limit_eur', { mkd: formatNumber(limits.mkd, 0) })}</p>
                            <p>• {t('cash.limit_single')}</p>
                            <p className={cn(monthOut > limits.monthly && 'font-semibold text-red-600')}>• {t('cash.limit_monthly', { amount: formatNumber(monthOut, 0) })}</p>
                        </CardContent>
                    </Card>
                </div>
            </div>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader><DialogTitle>{form.data.type === 'in' ? t('cash.new_in') : t('cash.new_out')}</DialogTitle></DialogHeader>
                    <form onSubmit={submit} className="space-y-3">
                        <div className="grid grid-cols-2 gap-3">
                            <div><Label>{t('cash.date')}</Label><DateInput className="mt-1" value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} error={form.errors.date} /></div>
                            <div><Label>{t('cash.amount')}</Label><Input type="number" step="0.01" min="0" className="mt-1" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} error={form.errors.amount} /></div>
                        </div>
                        <div>
                            <Label>{t('cash.category')}</Label>
                            <Select value={form.data.category} onValueChange={(v) => form.setData('category', v)}>
                                <SelectTrigger className="mt-1"><SelectValue /></SelectTrigger>
                                <SelectContent>{(form.data.type === 'in' ? CATS_IN : CATS_OUT).map((c) => <SelectItem key={c} value={c}>{t(`cash.cat_${c}`)}</SelectItem>)}</SelectContent>
                            </Select>
                        </div>
                        <div>
                            <Label>{t('cash.partner')}</Label>
                            <Select value={form.data.client_id || '__none__'} onValueChange={(v) => form.setData((d) => ({ ...d, client_id: v === '__none__' ? '' : v, document_id: '' }))}>
                                <SelectTrigger className="mt-1"><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="__none__">—</SelectItem>
                                    {partners.map((p) => <SelectItem key={p.id} value={String(p.id)}>{p.name}</SelectItem>)}
                                </SelectContent>
                            </Select>
                        </div>
                        {!form.data.client_id && (
                            <div><Label>{t('cash.person')}</Label><Input className="mt-1" value={form.data.person} onChange={(e) => form.setData('person', e.target.value)} /></div>
                        )}
                        {docs.length > 0 && (
                            <div>
                                <Label>{t('cash.document')}</Label>
                                <Select value={form.data.document_id || '__none__'} onValueChange={(v) => {
                                    const d = docs.find((x) => String(x.id) === v);
                                    form.setData((f) => ({ ...f, document_id: v === '__none__' ? '' : v, amount: d && !f.amount ? String(d.open) : f.amount }));
                                }}>
                                    <SelectTrigger className="mt-1"><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="__none__">—</SelectItem>
                                        {docs.map((d) => <SelectItem key={d.id} value={String(d.id)}>{d.number} · {formatNumber(d.open, 2)}</SelectItem>)}
                                    </SelectContent>
                                </Select>
                            </div>
                        )}
                        <div><Label>{t('cash.description')}</Label><Input className="mt-1" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} error={form.errors.description} /></div>
                        {amount > limits.mkd && <p className="flex gap-1.5 text-xs text-red-600"><AlertTriangle className="h-3.5 w-3.5" />{t('cash.limit_eur', { mkd: formatNumber(limits.mkd, 0) })}</p>}
                        {form.data.type === 'out' && partner?.kind === 'company' && amount > limits.single && (
                            <p className="flex gap-1.5 text-xs text-red-600"><AlertTriangle className="h-3.5 w-3.5" />{t('cash.limit_single')}</p>
                        )}
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setOpen(false)}>{t('cash.cancel')}</Button>
                            <Button type="submit" disabled={form.processing}>{t('cash.save')}</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

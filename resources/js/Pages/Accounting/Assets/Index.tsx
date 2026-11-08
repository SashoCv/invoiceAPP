import { FormEventHandler, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Card, CardContent } from '@/Components/ui/card';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { DateInput } from '@/Components/ui/date-input';

interface Asset {
    id: number; name: string; inventory_number: string | null; group_code: string; group_name: string; rate: number; acquired_at: string; cost: number;
    opening_depreciation: number; disposed_at: string | null; location: string | null; incoming_invoice_id: number | null; cost_center_id?: number | null;
    accumulated: number; depreciation_year: number; book_value: number;
}
interface Props {
    assets: Asset[];
    groups: { code: string; name: string; rate: number }[];
    at: string;
    totals: { cost: number; accumulated: number; book_value: number; year: number };
    invoices: { id: number; invoice_number: string | null; supplier_name: string; amount: number; date: string }[];
    costCenters?: { id: number; code: string; name: string }[];
}

export default function AssetsIndex({ assets, groups, at, totals, invoices, costCenters = [] }: Props) {
    const { t } = useTranslation();
    const [editing, setEditing] = useState<Asset | null>(null);
    const [open, setOpen] = useState(false);
    const blank = { name: '', inventory_number: '', group_code: '2.4', rate: '25', acquired_at: new Date().toISOString().slice(0, 10), cost: '', opening_depreciation: '', disposed_at: '', location: '', incoming_invoice_id: '', cost_center_id: '' };
    const form = useForm<Record<string, string>>(blank);

    const openForm = (a?: Asset) => {
        setEditing(a ?? null);
        form.clearErrors();
        form.setData(a ? {
            name: a.name, inventory_number: a.inventory_number ?? '', group_code: a.group_code, rate: String(a.rate), acquired_at: a.acquired_at.slice(0, 10),
            cost: String(a.cost), opening_depreciation: String(a.opening_depreciation || ''), disposed_at: a.disposed_at?.slice(0, 10) ?? '',
            location: a.location ?? '', incoming_invoice_id: a.incoming_invoice_id ? String(a.incoming_invoice_id) : '', cost_center_id: a.cost_center_id ? String(a.cost_center_id) : '',
        } : blank);
        setOpen(true);
    };
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => setOpen(false) };
        editing ? form.put(`/accounting/assets/${editing.id}`, opts) : form.post('/accounting/assets', opts);
    };
    const field = (k: string, type = 'text') => (
        <div>
            <Label>{t(`assets.${k}`)}</Label>
            <Input type={type} className="mt-1" value={form.data[k] ?? ''} onChange={(e) => form.setData(k, e.target.value)} error={form.errors[k]} />
        </div>
    );

    return (
        <AppLayout>
            <Head title={t('assets.title')} />
            <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900">{t('assets.title')}</h1>
                    <p className="mt-1 max-w-3xl text-sm text-gray-500">{t('assets.subtitle')}</p>
                </div>
                <div className="flex items-end gap-2">
                    <div>
                        <Label className="text-xs">{t('assets.at')}</Label>
                        <DateInput className="h-9 w-40" defaultValue={at} onChange={(e) => e.target.value && router.get('/accounting/assets', { at: e.target.value }, { preserveState: true })} />
                    </div>
                    <Button onClick={() => openForm()}><Plus className="mr-2 h-4 w-4" />{t('assets.new')}</Button>
                </div>
            </div>
            <p className="mb-4 text-xs text-gray-500">{t('assets.posting_hint')}</p>

            <Card>
                <CardContent className="p-0">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('assets.name')}</TableHead>
                                <TableHead>{t('assets.group')}</TableHead>
                                <TableHead>{t('assets.acquired_at')}</TableHead>
                                <TableHead className="text-right">{t('assets.cost')}</TableHead>
                                <TableHead className="text-right">{t('assets.depreciation_year')}</TableHead>
                                <TableHead className="text-right">{t('assets.accumulated')}</TableHead>
                                <TableHead className="text-right">{t('assets.book_value')}</TableHead>
                                <TableHead className="w-20" />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {assets.length === 0 && <TableRow><TableCell colSpan={8} className="py-10 text-center text-gray-500">{t('assets.none')}</TableCell></TableRow>}
                            {assets.map((a) => (
                                <TableRow key={a.id} className={cn(a.disposed_at && 'opacity-50')}>
                                    <TableCell>{a.name}<div className="text-xs text-gray-400">{a.inventory_number} {a.location}</div></TableCell>
                                    <TableCell className="text-xs text-gray-600">{a.group_code} · {a.rate}%<div className="max-w-xs truncate text-gray-400">{a.group_name}</div></TableCell>
                                    <TableCell className="text-gray-500">{formatDate(a.acquired_at)}{a.disposed_at ? ` – ${formatDate(a.disposed_at)}` : ''}</TableCell>
                                    <TableCell className="text-right">{formatNumber(a.cost, 2)}</TableCell>
                                    <TableCell className="text-right text-gray-500">{formatNumber(a.depreciation_year, 2)}</TableCell>
                                    <TableCell className="text-right text-gray-500">{formatNumber(a.accumulated, 2)}</TableCell>
                                    <TableCell className="text-right font-medium">{formatNumber(a.book_value, 2)}</TableCell>
                                    <TableCell className="whitespace-nowrap text-right">
                                        <Button variant="ghost" size="sm" onClick={() => openForm(a)}><Pencil className="h-4 w-4" /></Button>
                                        <Button variant="ghost" size="sm" onClick={() => router.delete(`/accounting/assets/${a.id}`, { preserveScroll: true })}><Trash2 className="h-4 w-4 text-red-500" /></Button>
                                    </TableCell>
                                </TableRow>
                            ))}
                            <TableRow className="bg-gray-50 font-semibold">
                                <TableCell colSpan={3}>{t('assets.total')}</TableCell>
                                <TableCell className="text-right">{formatNumber(totals.cost, 2)}</TableCell>
                                <TableCell className="text-right">{formatNumber(totals.year, 2)}</TableCell>
                                <TableCell className="text-right">{formatNumber(totals.accumulated, 2)}</TableCell>
                                <TableCell className="text-right">{formatNumber(totals.book_value, 2)}</TableCell>
                                <TableCell />
                            </TableRow>
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-w-2xl">
                    <DialogHeader><DialogTitle>{editing ? editing.name : t('assets.new')}</DialogTitle></DialogHeader>
                    <form onSubmit={submit} className="space-y-3">
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div className="sm:col-span-2">{field('name')}</div>
                            {field('inventory_number')}
                            <div className="sm:col-span-2">
                                <Label>{t('assets.group')}</Label>
                                <Select value={form.data.group_code} onValueChange={(v) => form.setData((d) => ({ ...d, group_code: v, rate: String(groups.find((g) => g.code === v)?.rate ?? d.rate) }))}>
                                    <SelectTrigger className="mt-1"><SelectValue /></SelectTrigger>
                                    <SelectContent>{groups.map((g) => <SelectItem key={g.code} value={g.code}>{g.code} — {g.name} ({g.rate}%)</SelectItem>)}</SelectContent>
                                </Select>
                            </div>
                            <div>{field('rate', 'number')}<p className="mt-1 text-[11px] text-gray-400">{t('assets.rate_hint')}</p></div>
                            {field('acquired_at', 'date')}
                            {field('cost', 'number')}
                            {field('disposed_at', 'date')}
                            <div>{field('opening_depreciation', 'number')}<p className="mt-1 text-[11px] text-gray-400">{t('assets.opening_hint')}</p></div>
                            {field('location')}
                            {costCenters.length > 0 && (<div>
                                <Label>{t('cost_centers.single')}</Label>
                                <select className="mt-1 h-10 w-full rounded-md border border-gray-200 bg-white px-2 text-sm" value={String(form.data.cost_center_id ?? '')} onChange={(e) => form.setData('cost_center_id', e.target.value)}>
                                    <option value="">—</option>
                                    {costCenters.map((c) => <option key={c.id} value={c.id}>{c.code} {c.name}</option>)}
                                </select>
                            </div>)}
                            {invoices.length > 0 && (
                                <div>
                                    <Label>{t('assets.invoice')}</Label>
                                    <Select value={form.data.incoming_invoice_id || '__none__'} onValueChange={(v) => {
                                        const inv = invoices.find((i) => String(i.id) === v);
                                        form.setData((d) => ({ ...d, incoming_invoice_id: v === '__none__' ? '' : v, cost: inv && !d.cost ? String(inv.amount) : d.cost, acquired_at: inv ? inv.date.slice(0, 10) : d.acquired_at }));
                                    }}>
                                        <SelectTrigger className="mt-1"><SelectValue /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="__none__">—</SelectItem>
                                            {invoices.map((i) => <SelectItem key={i.id} value={String(i.id)}>{i.invoice_number} · {i.supplier_name} · {formatNumber(i.amount, 0)}</SelectItem>)}
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setOpen(false)}>{t('assets.cancel')}</Button>
                            <Button type="submit" disabled={form.processing}>{t('assets.save')}</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

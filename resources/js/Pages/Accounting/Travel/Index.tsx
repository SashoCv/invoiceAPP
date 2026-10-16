import { FormEventHandler, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Card, CardContent } from '@/Components/ui/card';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import { Banknote, CheckCircle2, FileText, Pencil, Plus, Trash2, Undo2 } from 'lucide-react';

interface Order {
    id: number; number: string; date: string; employee_id: number | null; person: string | null; position: string | null; destination: string; country: string;
    purpose: string; transport: string; vehicle: string | null; departure_at: string; return_at: string | null; per_diem_rate: number; per_diem_currency: string;
    per_diem_count: number | null; per_diem_reduction: number; km: number; km_rate: number; accommodation: number; transport_cost: number; other_costs: number;
    advance: number; status: 'draft' | 'settled'; settled_at: string | null; report: string | null; cost_center_id: number | null;
    traveller: string; per_diems: number; per_diem_amount: number; km_amount: number; total: number; balance: number;
    cash_entries: { id: number; number: string; type: 'in' | 'out'; amount: number; category: string }[];
}
interface Props {
    year: number;
    orders: Order[];
    employees: { id: number; name: string; position: string | null; cost_center_id: number | null }[];
    costCenters: { id: number; code: string; name: string }[];
    settings: { per_diem: number | null; km_rate: number | null };
}

const TRANSPORTS = ['own_car', 'company_car', 'bus', 'train', 'plane', 'other'];
const dt = (v: string | null) => (v ? v.replace(' ', 'T').slice(0, 16) : '');

/** Дневници по времетраење (како на серверот): до 8 ч. нема, 8–12 ч. половина, над 12 ч. цела; секои 24 ч. по една */
const perDiems = (from: string, to: string) => {
    if (!from || !to) return 0;
    const hours = (new Date(to).getTime() - new Date(from).getTime()) / 3_600_000;
    if (hours <= 0) return 0;
    const days = Math.floor(hours / 24);
    const rest = hours - days * 24;
    return days + (rest > 12 ? 1 : rest >= 8 ? 0.5 : 0);
};

export default function TravelIndex({ year, orders, employees, costCenters, settings }: Props) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<Order | null>(null);
    const today = new Date().toISOString().slice(0, 10);
    const blank = (): Record<string, string> => ({
        date: today, employee_id: '', person: '', position: '', destination: '', country: 'MK', purpose: '', transport: 'own_car', vehicle: '',
        departure_at: `${today}T08:00`, return_at: '', per_diem_rate: String(settings.per_diem ?? ''), per_diem_currency: 'MKD', per_diem_count: '',
        per_diem_reduction: '0', km: '', km_rate: String(settings.km_rate ?? ''), accommodation: '', transport_cost: '', other_costs: '', advance: '', report: '', cost_center_id: '',
    });
    const form = useForm<Record<string, string>>(blank());
    const settingsForm = useForm({ travel_per_diem: String(settings.per_diem ?? ''), travel_km_rate: String(settings.km_rate ?? '') });

    const openForm = (o?: Order) => {
        setEditing(o ?? null);
        form.clearErrors();
        form.setData(o ? {
            date: o.date.slice(0, 10), employee_id: o.employee_id ? String(o.employee_id) : '', person: o.person ?? '', position: o.position ?? '', destination: o.destination,
            country: o.country, purpose: o.purpose, transport: o.transport, vehicle: o.vehicle ?? '', departure_at: dt(o.departure_at), return_at: dt(o.return_at),
            per_diem_rate: String(o.per_diem_rate || ''), per_diem_currency: o.per_diem_currency, per_diem_count: o.per_diem_count != null ? String(o.per_diem_count) : '',
            per_diem_reduction: String(o.per_diem_reduction || 0), km: String(o.km || ''), km_rate: String(o.km_rate || ''), accommodation: String(o.accommodation || ''),
            transport_cost: String(o.transport_cost || ''), other_costs: String(o.other_costs || ''), advance: String(o.advance || ''), report: o.report ?? '',
            cost_center_id: o.cost_center_id ? String(o.cost_center_id) : '',
        } : blank());
        setOpen(true);
    };
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => setOpen(false) };
        editing ? form.put(`/accounting/travel/${editing.id}`, opts) : form.post('/accounting/travel', opts);
    };
    const n = (k: string) => parseFloat(form.data[k]) || 0;
    const count = form.data.per_diem_count !== '' ? n('per_diem_count') : perDiems(form.data.departure_at, form.data.return_at);
    const perDiemTotal = count * n('per_diem_rate') * (1 - n('per_diem_reduction') / 100);
    const field = (k: string, type = 'text', props: Record<string, unknown> = {}) => (
        <div>
            <Label className="text-xs">{t(`travel.${k}`)}</Label>
            <Input type={type} className="mt-1" value={form.data[k] ?? ''} onChange={(e) => form.setData(k, e.target.value)} error={form.errors[k]} {...props} />
        </div>
    );
    const select = 'mt-1 h-10 w-full rounded-md border border-gray-200 bg-white px-2 text-sm';
    const post = (url: string, data: Record<string, string | boolean> = {}) => router.post(url, data, { preserveScroll: true });

    return (
        <AppLayout>
            <Head title={t('travel.title')} />
            <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900">{t('travel.title')}</h1>
                    <p className="mt-1 max-w-3xl text-sm text-gray-500">{t('travel.subtitle')}</p>
                </div>
                <div className="flex items-end gap-2">
                    <div>
                        <Label className="text-xs">{t('travel.year')}</Label>
                        <Input type="number" className="h-9 w-24" defaultValue={year} onBlur={(e) => router.get('/accounting/travel', { year: e.target.value }, { preserveState: true })} />
                    </div>
                    <Button onClick={() => openForm()}><Plus className="mr-2 h-4 w-4" />{t('travel.new')}</Button>
                </div>
            </div>

            <Card className="mb-4">
                <CardContent className="flex flex-wrap items-end gap-3 pt-6 text-sm">
                    <div>
                        <Label className="text-xs">{t('travel.default_per_diem')}</Label>
                        <Input type="number" className="h-9 w-32" value={settingsForm.data.travel_per_diem} onChange={(e) => settingsForm.setData('travel_per_diem', e.target.value)} />
                    </div>
                    <div>
                        <Label className="text-xs">{t('travel.default_km_rate')}</Label>
                        <Input type="number" step="0.01" className="h-9 w-32" value={settingsForm.data.travel_km_rate} onChange={(e) => settingsForm.setData('travel_km_rate', e.target.value)} />
                    </div>
                    <Button size="sm" variant="outline" onClick={() => settingsForm.put('/accounting/travel/settings', { preserveScroll: true })}>{t('general.save')}</Button>
                    <p className="max-w-xl text-[11px] text-gray-500">{t('travel.rates_hint')}</p>
                </CardContent>
            </Card>

            <Card>
                <CardContent className="p-0">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('travel.number')}</TableHead>
                                <TableHead>{t('travel.traveller')}</TableHead>
                                <TableHead>{t('travel.destination')}</TableHead>
                                <TableHead>{t('travel.period')}</TableHead>
                                <TableHead className="text-right">{t('travel.per_diems')}</TableHead>
                                <TableHead className="text-right">{t('travel.total')}</TableHead>
                                <TableHead className="text-right">{t('travel.advance')}</TableHead>
                                <TableHead className="text-right">{t('travel.balance')}</TableHead>
                                <TableHead />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {orders.length === 0 && <TableRow><TableCell colSpan={9} className="py-8 text-center text-gray-400">{t('travel.none')}</TableCell></TableRow>}
                            {orders.map((o) => {
                                const advancePaid = o.cash_entries.some((c) => c.category === 'advance' && c.type === 'out');
                                const settledCash = o.cash_entries.some((c) => c.category === 'travel' || c.type === 'in');
                                return (
                                    <TableRow key={o.id}>
                                        <TableCell className="font-medium">
                                            {o.number}
                                            <span className={cn('ml-2 rounded px-1.5 py-0.5 text-[10px]', o.status === 'settled' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600')}>{t(`travel.status_${o.status}`)}</span>
                                        </TableCell>
                                        <TableCell>{o.traveller}</TableCell>
                                        <TableCell>{o.destination} <span className="text-xs text-gray-400">{o.country}</span></TableCell>
                                        <TableCell className="text-xs text-gray-600">{formatDate(o.departure_at)}{o.return_at ? ` – ${formatDate(o.return_at)}` : ''}</TableCell>
                                        <TableCell className="text-right">{o.per_diems}</TableCell>
                                        <TableCell className="text-right font-medium">{formatNumber(o.total, 2)}</TableCell>
                                        <TableCell className="text-right">{formatNumber(o.advance, 2)}</TableCell>
                                        <TableCell className={cn('text-right', o.balance < 0 && 'text-orange-600')}>{formatNumber(o.balance, 2)}</TableCell>
                                        <TableCell className="whitespace-nowrap text-right">
                                            <Button variant="ghost" size="icon" className="h-8 w-8" title="PDF" asChild><a href={`/accounting/travel/${o.id}/pdf`} target="_blank" rel="noreferrer"><FileText className="h-4 w-4" /></a></Button>
                                            {o.advance > 0 && !advancePaid && <Button variant="ghost" size="icon" className="h-8 w-8" title={t('travel.pay_advance')} onClick={() => post(`/accounting/travel/${o.id}/cash`, { kind: 'advance', date: o.date.slice(0, 10) })}><Banknote className="h-4 w-4" /></Button>}
                                            {o.status === 'draft' ? (
                                                <>
                                                    <Button variant="ghost" size="icon" className="h-8 w-8" onClick={() => openForm(o)}><Pencil className="h-4 w-4" /></Button>
                                                    <Button variant="ghost" size="icon" className="h-8 w-8 text-green-700" title={t('travel.settle')} onClick={() => post(`/accounting/travel/${o.id}/settle`)}><CheckCircle2 className="h-4 w-4" /></Button>
                                                    <Button variant="ghost" size="icon" className="h-8 w-8 text-red-600" onClick={() => confirm(t('travel.delete_confirm')) && router.delete(`/accounting/travel/${o.id}`, { preserveScroll: true })}><Trash2 className="h-4 w-4" /></Button>
                                                </>
                                            ) : (
                                                <>
                                                    {Math.abs(o.balance) >= 0.01 && !settledCash && (
                                                        <Button variant="outline" size="sm" className="h-8" onClick={() => post(`/accounting/travel/${o.id}/cash`, { kind: 'settlement', date: (o.settled_at ?? today).slice(0, 10) })}>
                                                            {o.balance > 0 ? t('travel.pay_balance') : t('travel.return_balance')}
                                                        </Button>
                                                    )}
                                                    <Button variant="ghost" size="icon" className="h-8 w-8" title={t('travel.reopen')} onClick={() => post(`/accounting/travel/${o.id}/settle`, { undo: true })}><Undo2 className="h-4 w-4" /></Button>
                                                </>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                );
                            })}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
            <p className="mt-3 text-xs text-gray-500">{t('travel.posting_hint')}</p>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-h-[90vh] max-w-3xl overflow-y-auto">
                    <form onSubmit={submit}>
                        <DialogHeader><DialogTitle>{editing ? `${t('travel.edit')} ${editing.number}` : t('travel.new')}</DialogTitle></DialogHeader>
                        <div className="my-4 grid gap-3 md:grid-cols-3">
                            {field('date', 'date')}
                            <div>
                                <Label className="text-xs">{t('travel.employee')}</Label>
                                <select className={select} value={form.data.employee_id} onChange={(e) => {
                                    const emp = employees.find((x) => String(x.id) === e.target.value);
                                    form.setData((d) => ({ ...d, employee_id: e.target.value, position: emp?.position ?? d.position, cost_center_id: emp?.cost_center_id ? String(emp.cost_center_id) : d.cost_center_id }));
                                }}>
                                    <option value="">{t('travel.other_person')}</option>
                                    {employees.map((e) => <option key={e.id} value={e.id}>{e.name}</option>)}
                                </select>
                            </div>
                            {!form.data.employee_id ? field('person') : field('position')}
                            {field('destination')}
                            {field('country', 'text', { maxLength: 2, placeholder: 'MK' })}
                            {field('purpose')}
                            <div>
                                <Label className="text-xs">{t('travel.transport')}</Label>
                                <select className={select} value={form.data.transport} onChange={(e) => form.setData('transport', e.target.value)}>
                                    {TRANSPORTS.map((x) => <option key={x} value={x}>{t(`travel.transport_${x}`)}</option>)}
                                </select>
                            </div>
                            {field('vehicle')}
                            {costCenters.length > 0 ? (
                                <div>
                                    <Label className="text-xs">{t('cost_centers.single')}</Label>
                                    <select className={select} value={form.data.cost_center_id} onChange={(e) => form.setData('cost_center_id', e.target.value)}>
                                        <option value="">—</option>
                                        {costCenters.map((c) => <option key={c.id} value={c.id}>{c.code} {c.name}</option>)}
                                    </select>
                                </div>
                            ) : <div />}
                            {field('departure_at', 'datetime-local')}
                            {field('return_at', 'datetime-local')}
                            {field('advance', 'number')}
                            <div className="rounded-md bg-gray-50 p-3 text-xs md:col-span-3">
                                <div className="grid gap-3 md:grid-cols-5">
                                    {field('per_diem_rate', 'number')}
                                    <div>
                                        <Label className="text-xs">{t('travel.per_diem_currency')}</Label>
                                        <select className={select} value={form.data.per_diem_currency} onChange={(e) => form.setData('per_diem_currency', e.target.value)}>
                                            {['MKD', 'EUR', 'USD'].map((c) => <option key={c}>{c}</option>)}
                                        </select>
                                    </div>
                                    {field('per_diem_count', 'number', { step: '0.5', placeholder: String(perDiems(form.data.departure_at, form.data.return_at)) })}
                                    {field('per_diem_reduction', 'number')}
                                    <div className="flex items-end pb-2 font-medium">{t('travel.per_diems')}: {count} → {formatNumber(perDiemTotal, 2)} {form.data.per_diem_currency}</div>
                                </div>
                            </div>
                            {field('km', 'number')}
                            {field('km_rate', 'number', { step: '0.01' })}
                            <div className="flex items-end pb-2 text-sm">{t('travel.km_amount')}: {formatNumber(n('km') * n('km_rate'), 2)}</div>
                            {field('accommodation', 'number')}
                            {field('transport_cost', 'number')}
                            {field('other_costs', 'number')}
                            <div className="md:col-span-3">
                                <Label className="text-xs">{t('travel.report')}</Label>
                                <Textarea className="mt-1" rows={3} value={form.data.report} onChange={(e) => form.setData('report', e.target.value)} />
                            </div>
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setOpen(false)}>{t('general.cancel')}</Button>
                            <Button type="submit" disabled={form.processing}>{t('general.save')}</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

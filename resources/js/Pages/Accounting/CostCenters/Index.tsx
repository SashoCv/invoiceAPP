import { FormEventHandler, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Card, CardContent } from '@/Components/ui/card';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatNumber } from '@/lib/utils';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { DateInput } from '@/Components/ui/date-input';

interface Result { revenue: number; cogs: number; expenses: number; result: number }
interface Center extends Result { id: number; code: string; name: string; is_active: boolean }
interface Props { filters: { from: string; to: string }; centers: Center[]; unassigned: Result }

export default function CostCentersIndex({ filters, centers, unassigned }: Props) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<Center | null>(null);
    const form = useForm({ code: '', name: '', is_active: true });
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);

    const openForm = (c?: Center) => {
        setEditing(c ?? null);
        form.clearErrors();
        form.setData(c ? { code: c.code, name: c.name, is_active: c.is_active } : { code: '', name: '', is_active: true });
        setOpen(true);
    };
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => setOpen(false) };
        editing ? form.put(`/accounting/cost-centers/${editing.id}`, opts) : form.post('/accounting/cost-centers', opts);
    };
    const row = (key: string, label: string, r: Result, actions?: React.ReactNode, muted = false) => (
        <TableRow key={key} className={cn(muted && 'text-gray-500')}>
            <TableCell className="font-medium">{label}</TableCell>
            <TableCell className="text-right">{formatNumber(r.revenue, 2)}</TableCell>
            <TableCell className="text-right">{formatNumber(r.cogs, 2)}</TableCell>
            <TableCell className="text-right">{formatNumber(r.expenses, 2)}</TableCell>
            <TableCell className={cn('text-right font-semibold', r.result < 0 && 'text-red-600')}>{formatNumber(r.result, 2)}</TableCell>
            <TableCell className="w-24 text-right">{actions}</TableCell>
        </TableRow>
    );
    const total = [...centers, unassigned].reduce((s, r) => ({ revenue: s.revenue + r.revenue, cogs: s.cogs + r.cogs, expenses: s.expenses + r.expenses, result: s.result + r.result }), { revenue: 0, cogs: 0, expenses: 0, result: 0 });

    return (
        <AppLayout>
            <Head title={t('cost_centers.title')} />
            <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900">{t('cost_centers.title')}</h1>
                    <p className="mt-1 max-w-3xl text-sm text-gray-500">{t('cost_centers.subtitle')}</p>
                </div>
                <div className="flex items-end gap-2">
                    <div><Label className="text-xs">{t('books.from')}</Label><DateInput className="h-9 w-40" value={from} onChange={(e) => setFrom(e.target.value)} /></div>
                    <div><Label className="text-xs">{t('books.to')}</Label><DateInput className="h-9 w-40" value={to} onChange={(e) => setTo(e.target.value)} /></div>
                    <Button variant="outline" onClick={() => router.get('/accounting/cost-centers', { from, to }, { preserveState: true })}>{t('books.show')}</Button>
                    <Button onClick={() => openForm()}><Plus className="mr-2 h-4 w-4" />{t('cost_centers.new')}</Button>
                </div>
            </div>

            <Card>
                <CardContent className="p-0">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('cost_centers.single')}</TableHead>
                                <TableHead className="text-right">{t('cost_centers.revenue')}</TableHead>
                                <TableHead className="text-right">{t('cost_centers.cogs')}</TableHead>
                                <TableHead className="text-right">{t('cost_centers.expenses')}</TableHead>
                                <TableHead className="text-right">{t('cost_centers.result')}</TableHead>
                                <TableHead />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {centers.map((c) => row(String(c.id), `${c.code} — ${c.name}${c.is_active ? '' : ` (${t('cost_centers.inactive')})`}`, c, (
                                <>
                                    <Button variant="ghost" size="icon" className="h-8 w-8" onClick={() => openForm(c)}><Pencil className="h-4 w-4" /></Button>
                                    <Button variant="ghost" size="icon" className="h-8 w-8 text-red-600" onClick={() => confirm(t('cost_centers.delete_confirm')) && router.delete(`/accounting/cost-centers/${c.id}`, { preserveScroll: true })}><Trash2 className="h-4 w-4" /></Button>
                                </>
                            ), !c.is_active))}
                            {row('none', t('cost_centers.unassigned'), unassigned, null, true)}
                            {row('total', t('cost_centers.total'), total)}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
            <p className="mt-3 text-xs text-gray-500">{t('cost_centers.where_hint')}</p>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <form onSubmit={submit}>
                        <DialogHeader><DialogTitle>{editing ? t('cost_centers.edit') : t('cost_centers.new')}</DialogTitle></DialogHeader>
                        <div className="my-4 grid grid-cols-3 gap-3">
                            <div><Label>{t('cost_centers.code')}</Label><Input className="mt-1" value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} error={form.errors.code} /></div>
                            <div className="col-span-2"><Label>{t('cost_centers.name')}</Label><Input className="mt-1" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} /></div>
                            <label className="col-span-3 flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} />{t('cost_centers.active')}</label>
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

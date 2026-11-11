import { FormEventHandler, useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Checkbox } from '@/Components/ui/checkbox';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import { Pencil, Plus } from 'lucide-react';
import { DateInput } from '@/Components/ui/date-input';

export interface Employee {
    id: number; name: string; embg: string; position: string | null; start_date: string; end_date: string | null; hours_per_week: number;
    salary_basis: 'net' | 'gross'; salary: number; bank_account: string | null; bank_name: string | null; personal_allowance: boolean; cost_center_id?: number | null;
}
export interface Run { id: number; period: string; payment_date: string; gross: number; contributions: number; pit: number; net: number; status: string; items_count: number }
export interface Rates { year: number; pio: number; health: number; employment: number; additional: number; pit: number; personal_allowance: number; max_base?: number | null }

const TONE: Record<string, string> = { draft: 'bg-gray-100 text-gray-700', submitted: 'bg-amber-100 text-amber-800', paid: 'bg-green-100 text-green-700' };

export default function Employees({ employees, runs, rates, costCenters = [] }: { employees: Employee[]; runs: Run[]; rates: Rates; costCenters?: { id: number; code: string; name: string }[] }) {
    const { t } = useTranslation();
    const [editing, setEditing] = useState<Employee | null>(null);
    const [open, setOpen] = useState(false);
    const now = new Date();
    const [period, setPeriod] = useState(`${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`);
    const [payDate, setPayDate] = useState(now.toISOString().slice(0, 10));
    const blank = { name: '', embg: '', position: '', start_date: now.toISOString().slice(0, 10), end_date: '', hours_per_week: '40', salary_basis: 'net', salary: '', bank_account: '', bank_name: '', personal_allowance: true, cost_center_id: '' };
    const form = useForm<Record<string, string | boolean>>(blank);

    const openForm = (e?: Employee) => {
        setEditing(e ?? null);
        form.clearErrors();
        form.setData(e ? {
            name: e.name, embg: e.embg, position: e.position ?? '', start_date: e.start_date.slice(0, 10), end_date: e.end_date?.slice(0, 10) ?? '',
            hours_per_week: String(e.hours_per_week), salary_basis: e.salary_basis, salary: String(e.salary), bank_account: e.bank_account ?? '',
            bank_name: e.bank_name ?? '', personal_allowance: e.personal_allowance, cost_center_id: e.cost_center_id ? String(e.cost_center_id) : '',
        } : blank);
        setOpen(true);
    };
    const submit: FormEventHandler = (ev) => {
        ev.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => setOpen(false) };
        editing ? form.put(`/accounting/payroll/employees/${editing.id}`, opts) : form.post('/accounting/payroll/employees', opts);
    };
    const field = (k: string, label: string, type = 'text') => (
        <div>
            <Label>{t(label)}</Label>
            <Input type={type} className="mt-1" value={String(form.data[k] ?? '')} onChange={(e) => form.setData(k, e.target.value)} error={form.errors[k]} />
        </div>
    );

    return (
        <div className="space-y-6">
            {!rates.max_base && <p className="rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-800">{t('payroll.no_max_base', { year: String(rates.year) })}</p>}
            <p className="text-xs text-gray-500">
                {t('payroll.rates_hint', { year: String(rates.year), pio: String(rates.pio), health: String(rates.health), employment: String(rates.employment), additional: String(rates.additional), pit: String(rates.pit), allowance: formatNumber(rates.personal_allowance, 0) })}
            </p>
            <Card>
                <CardHeader className="flex flex-row items-center justify-between space-y-0">
                    <CardTitle>{t('payroll.employees')}</CardTitle>
                    <Button size="sm" onClick={() => openForm()}><Plus className="mr-1 h-4 w-4" />{t('payroll.new_employee')}</Button>
                </CardHeader>
                <CardContent className="p-0">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('payroll.name')}</TableHead>
                                <TableHead>{t('payroll.position')}</TableHead>
                                <TableHead>{t('payroll.start_date')}</TableHead>
                                <TableHead className="text-right">{t('payroll.salary')}</TableHead>
                                <TableHead />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {employees.map((e) => (
                                <TableRow key={e.id} className={cn(e.end_date && 'opacity-50')}>
                                    <TableCell>{e.name}<div className="font-mono text-xs text-gray-400">{e.embg}</div></TableCell>
                                    <TableCell className="text-gray-500">{e.position}</TableCell>
                                    <TableCell className="text-gray-500">{formatDate(e.start_date)}{e.end_date ? ` – ${formatDate(e.end_date)}` : ''}</TableCell>
                                    <TableCell className="text-right">{formatNumber(e.salary, 0)} <span className="text-xs text-gray-400">{t(`payroll.basis_${e.salary_basis}`)}</span></TableCell>
                                    <TableCell className="text-right"><Button variant="ghost" size="sm" onClick={() => openForm(e)}><Pencil className="h-4 w-4" /></Button></TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>{t('payroll.runs')}</CardTitle>
                    <p className="text-xs text-gray-500">{t('payroll.mpin_hint')}</p>
                </CardHeader>
                <CardContent className="space-y-4">
                    <div className="flex flex-wrap items-end gap-2">
                        <div><Label>{t('payroll.period')}</Label><Input type="month" className="mt-1 w-40" value={period} onChange={(e) => setPeriod(e.target.value)} /></div>
                        <div><Label>{t('payroll.payment_date')}</Label><DateInput className="mt-1 w-40" value={payDate} onChange={(e) => setPayDate(e.target.value)} /></div>
                        <Button disabled={employees.length === 0} onClick={() => router.post('/accounting/payroll/runs', { period, payment_date: payDate })}>{t('payroll.new_run')}</Button>
                    </div>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('payroll.period')}</TableHead>
                                <TableHead className="text-right">{t('payroll.gross')}</TableHead>
                                <TableHead className="text-right">{t('payroll.contributions')}</TableHead>
                                <TableHead className="text-right">{t('payroll.tax')}</TableHead>
                                <TableHead className="text-right">{t('payroll.net')}</TableHead>
                                <TableHead>{t('payroll.status')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {runs.map((r) => (
                                <TableRow key={r.id}>
                                    <TableCell><Link href={`/accounting/payroll/runs/${r.id}`} className="font-medium text-blue-600 hover:underline">{r.period}</Link> <span className="text-xs text-gray-400">({r.items_count})</span></TableCell>
                                    <TableCell className="text-right">{formatNumber(r.gross, 0)}</TableCell>
                                    <TableCell className="text-right text-gray-500">{formatNumber(r.contributions, 0)}</TableCell>
                                    <TableCell className="text-right text-gray-500">{formatNumber(r.pit, 0)}</TableCell>
                                    <TableCell className="text-right font-medium">{formatNumber(r.net, 0)}</TableCell>
                                    <TableCell><span className={cn('rounded px-1.5 py-0.5 text-xs', TONE[r.status])}>{t(`payroll.run_status_${r.status}`)}</span></TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-w-2xl">
                    <DialogHeader><DialogTitle>{editing ? editing.name : t('payroll.new_employee')}</DialogTitle></DialogHeader>
                    <form onSubmit={submit} className="space-y-3">
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div className="sm:col-span-2">{field('name', 'payroll.name')}</div>
                            {field('embg', 'payroll.embg')}
                            {field('position', 'payroll.position')}
                            {field('start_date', 'payroll.start_date', 'date')}
                            {field('end_date', 'payroll.end_date', 'date')}
                            {field('hours_per_week', 'payroll.hours_per_week', 'number')}
                            <div>
                                <Label>{t('payroll.salary_basis')}</Label>
                                <Select value={String(form.data.salary_basis)} onValueChange={(v) => form.setData('salary_basis', v)}>
                                    <SelectTrigger className="mt-1"><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="net">{t('payroll.basis_net')}</SelectItem>
                                        <SelectItem value="gross">{t('payroll.basis_gross')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            {field('salary', 'payroll.salary', 'number')}
                            {field('bank_account', 'payroll.bank_account')}
                            {costCenters.length > 0 && (<div>
                                <Label>{t('cost_centers.single')}</Label>
                                <select className="mt-1 h-10 w-full rounded-md border border-gray-200 bg-white px-2 text-sm" value={String(form.data.cost_center_id ?? '')} onChange={(e) => form.setData('cost_center_id', e.target.value)}>
                                    <option value="">—</option>
                                    {costCenters.map((c) => <option key={c.id} value={c.id}>{c.code} {c.name}</option>)}
                                </select>
                            </div>)}
                            <label className="mt-6 flex items-center gap-2 text-sm">
                                <Checkbox checked={!!form.data.personal_allowance} onCheckedChange={(v) => form.setData('personal_allowance', !!v)} />
                                {t('payroll.personal_allowance')}
                            </label>
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setOpen(false)}>{t('payroll.cancel')}</Button>
                            <Button type="submit" disabled={form.processing}>{t('payroll.save')}</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}

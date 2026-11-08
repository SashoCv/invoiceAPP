import { FormEventHandler, useMemo, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Checkbox } from '@/Components/ui/checkbox';
import { Card, CardContent } from '@/Components/ui/card';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import { FileText, Pencil, Plus, Trash2, UserPlus } from 'lucide-react';
import Employees, { type Employee, type Run, type Rates } from './Employees';
import { DateInput } from '@/Components/ui/date-input';

interface Person { id: number; name: string; embg: string | null; bank_account: string | null }
interface IncomeType { code: string; group_code: string; group_name: string; name: string; tax_rate: number; normalized_costs: number }
interface Contract {
    id: number; number: string; date: string; period_from: string | null; period_to: string | null; description: string;
    income_type_code: string; amount_basis: 'net' | 'gross'; gross: number; normalized_costs: number; tax_base: number; tax: number; net: number;
    client_id: number; person: { id: number; name: string; embg: string | null } | null;
    calculation: { id: number; number: string; status: string } | null;
}
interface Calculation {
    id: number; number: string; payment_date: string; gross: number; tax: number; net: number; status: string;
    ujp_number: string | null; folio_number: string | null; paid_at: string | null; contracts_count: number;
}

interface Props {
    tab: 'contracts' | 'calculations' | 'employees';
    contracts: Contract[];
    calculations: Calculation[];
    people: Person[];
    incomeTypes: IncomeType[];
    nextNumber: string;
    employees: Employee[];
    runs: Run[];
    rates: Rates;
    costCenters?: { id: number; code: string; name: string }[];
}

export const STATUS_TONE: Record<string, string> = {
    draft: 'bg-gray-100 text-gray-700',
    submitted: 'bg-blue-100 text-blue-700',
    accepted: 'bg-amber-100 text-amber-800',
    paid: 'bg-green-100 text-green-700',
};

/** Same rule as PersonalIncomeTax.php (UJP rounding to whole denars) */
function calc(type: IncomeType | undefined, amount: number, basis: 'net' | 'gross') {
    if (!type || !amount) return null;
    const rate = type.tax_rate / 100;
    const norm = type.normalized_costs / 100;
    let gross: number, net: number, normalized: number, tax: number;
    if (basis === 'net') {
        gross = Math.round(amount / (1 - rate * (1 - norm)));
        net = Math.round(amount);
        normalized = Math.round(gross * norm);
        tax = gross - net;
    } else {
        gross = Math.round(amount);
        normalized = Math.round(gross * norm);
        tax = Math.round((gross - normalized) * rate);
        net = gross - tax;
    }
    return { gross, normalized, base: gross - normalized, tax, net };
}

const today = () => new Date().toISOString().slice(0, 10);

export default function PayrollIndex({ tab, contracts, calculations, people, incomeTypes, nextNumber, employees, runs, rates, costCenters = [] }: Props) {
    const { t } = useTranslation();
    const [editing, setEditing] = useState<Contract | null>(null);
    const [open, setOpen] = useState(false);
    const [selected, setSelected] = useState<number[]>([]);
    const [paymentDate, setPaymentDate] = useState(today());

    const form = useForm({
        client_id: '',
        number: nextNumber,
        date: today(),
        period_from: '',
        period_to: '',
        description: '',
        income_type_code: incomeTypes[0]?.code ?? 'S1.16',
        amount_basis: 'net' as 'net' | 'gross',
        amount: '',
    });

    const preview = useMemo(
        () => calc(incomeTypes.find((i) => i.code === form.data.income_type_code), parseFloat(form.data.amount) || 0, form.data.amount_basis),
        [form.data.income_type_code, form.data.amount, form.data.amount_basis, incomeTypes],
    );

    const openNew = () => {
        setEditing(null);
        form.reset();
        form.setData((d) => ({ ...d, number: nextNumber, date: today() }));
        form.clearErrors();
        setOpen(true);
    };

    const openEdit = (c: Contract) => {
        setEditing(c);
        form.clearErrors();
        form.setData({
            client_id: String(c.client_id),
            number: c.number,
            date: c.date.slice(0, 10),
            period_from: c.period_from?.slice(0, 10) ?? '',
            period_to: c.period_to?.slice(0, 10) ?? '',
            description: c.description,
            income_type_code: c.income_type_code,
            amount_basis: c.amount_basis,
            amount: String(c.amount_basis === 'net' ? c.net : c.gross),
        });
        setOpen(true);
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => setOpen(false) };
        editing ? form.put(`/accounting/payroll/contracts/${editing.id}`, opts) : form.post('/accounting/payroll/contracts', opts);
    };

    const openContracts = contracts.filter((c) => !c.calculation);
    const toggle = (id: number) => setSelected((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]));

    const tabs: { key: Props['tab']; label: string }[] = [
        { key: 'contracts', label: t('payroll.tab_contracts') },
        { key: 'calculations', label: t('payroll.tab_calculations') },
        { key: 'employees', label: t('payroll.tab_employees') },
    ];

    return (
        <AppLayout>
            <Head title={t('payroll.title')} />
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-2xl font-bold text-gray-900">{t('payroll.title')}</h1>
                {tab === 'contracts' && (
                    <Button onClick={openNew}><Plus className="mr-2 h-4 w-4" />{t('payroll.new_contract')}</Button>
                )}
            </div>

            <div className="mb-6 flex border-b border-gray-200">
                {tabs.map((x) => (
                    <Link
                        key={x.key}
                        href={`/accounting/payroll?tab=${x.key}`}
                        className={cn('border-b-2 px-4 py-2 text-sm font-medium', tab === x.key ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700')}
                    >
                        {x.label}
                    </Link>
                ))}
            </div>

            {tab === 'contracts' && (
                <>
                    {openContracts.length > 0 && (
                        <Card className="mb-4">
                            <CardContent className="flex flex-wrap items-end gap-3 pt-6">
                                <div className="text-sm text-gray-600">{t('payroll.selected', { count: String(selected.length) })}</div>
                                <div>
                                    <Label>{t('payroll.payment_date')}</Label>
                                    <DateInput className="mt-1 w-44" value={paymentDate} onChange={(e) => setPaymentDate(e.target.value)} />
                                </div>
                                <Button
                                    disabled={selected.length === 0}
                                    onClick={() => router.post('/accounting/payroll/calculations', { contract_ids: selected, payment_date: paymentDate })}
                                >
                                    {t('payroll.create_calculation')}
                                </Button>
                            </CardContent>
                        </Card>
                    )}
                    <Card>
                        <CardContent className="p-0">
                            {contracts.length === 0 ? (
                                <div className="py-12 text-center text-gray-500">{t('payroll.no_contracts')}</div>
                            ) : (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead className="w-8" />
                                            <TableHead>{t('payroll.number')}</TableHead>
                                            <TableHead>{t('payroll.date')}</TableHead>
                                            <TableHead>{t('payroll.person')}</TableHead>
                                            <TableHead>{t('payroll.income_type')}</TableHead>
                                            <TableHead className="text-right">{t('payroll.gross')}</TableHead>
                                            <TableHead className="text-right">{t('payroll.tax')}</TableHead>
                                            <TableHead className="text-right">{t('payroll.net')}</TableHead>
                                            <TableHead>{t('payroll.calculation')}</TableHead>
                                            <TableHead className="w-28" />
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {contracts.map((c) => (
                                            <TableRow key={c.id}>
                                                <TableCell>
                                                    {!c.calculation && <Checkbox checked={selected.includes(c.id)} onCheckedChange={() => toggle(c.id)} />}
                                                </TableCell>
                                                <TableCell className="font-medium">{c.number}</TableCell>
                                                <TableCell className="whitespace-nowrap text-gray-500">{formatDate(c.date)}</TableCell>
                                                <TableCell>{c.person?.name}<div className="text-xs text-gray-400">{c.person?.embg}</div></TableCell>
                                                <TableCell className="text-gray-500">{c.income_type_code}</TableCell>
                                                <TableCell className="text-right">{formatNumber(c.gross, 0)}</TableCell>
                                                <TableCell className="text-right text-gray-500">{formatNumber(c.tax, 0)}</TableCell>
                                                <TableCell className="text-right font-medium">{formatNumber(c.net, 0)}</TableCell>
                                                <TableCell>
                                                    {c.calculation ? (
                                                        <Link href={`/accounting/payroll/calculations/${c.calculation.id}`} className="inline-flex items-center gap-1.5 text-blue-600 hover:underline">
                                                            {c.calculation.number}
                                                            <span className={cn('rounded px-1.5 py-px text-[10px]', STATUS_TONE[c.calculation.status])}>{t(`payroll.status_${c.calculation.status}`)}</span>
                                                        </Link>
                                                    ) : (
                                                        <span className="text-xs text-gray-400">{t('payroll.not_calculated')}</span>
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-right whitespace-nowrap">
                                                    <Button variant="ghost" size="sm" asChild title={t('payroll.pdf')}>
                                                        <a href={`/accounting/payroll/contracts/${c.id}/pdf`} target="_blank" rel="noreferrer"><FileText className="h-4 w-4" /></a>
                                                    </Button>
                                                    {(!c.calculation || c.calculation.status === 'draft') && (
                                                        <>
                                                            <Button variant="ghost" size="sm" onClick={() => openEdit(c)}><Pencil className="h-4 w-4" /></Button>
                                                            <Button variant="ghost" size="sm" onClick={() => router.delete(`/accounting/payroll/contracts/${c.id}`, { preserveScroll: true })}>
                                                                <Trash2 className="h-4 w-4 text-red-500" />
                                                            </Button>
                                                        </>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </CardContent>
                    </Card>
                </>
            )}

            {tab === 'calculations' && (
                <Card>
                    <CardContent className="p-0">
                        {calculations.length === 0 ? (
                            <div className="py-12 text-center text-gray-500">{t('payroll.no_calculations')}</div>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('payroll.number')}</TableHead>
                                        <TableHead>{t('payroll.payment_date')}</TableHead>
                                        <TableHead className="text-right">{t('payroll.contracts_count')}</TableHead>
                                        <TableHead className="text-right">{t('payroll.gross')}</TableHead>
                                        <TableHead className="text-right">{t('payroll.tax')}</TableHead>
                                        <TableHead className="text-right">{t('payroll.net')}</TableHead>
                                        <TableHead>{t('payroll.ujp_number')}</TableHead>
                                        <TableHead>{t('payroll.status')}</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {calculations.map((c) => (
                                        <TableRow key={c.id} className="cursor-pointer" onClick={() => router.visit(`/accounting/payroll/calculations/${c.id}`)}>
                                            <TableCell className="font-medium text-blue-600">{c.number}</TableCell>
                                            <TableCell className="text-gray-500">{formatDate(c.payment_date)}</TableCell>
                                            <TableCell className="text-right">{c.contracts_count}</TableCell>
                                            <TableCell className="text-right">{formatNumber(c.gross, 0)}</TableCell>
                                            <TableCell className="text-right text-gray-500">{formatNumber(c.tax, 0)}</TableCell>
                                            <TableCell className="text-right">{formatNumber(c.net, 0)}</TableCell>
                                            <TableCell className="text-gray-500">{c.ujp_number ?? '—'}</TableCell>
                                            <TableCell><span className={cn('rounded px-2 py-0.5 text-xs', STATUS_TONE[c.status])}>{t(`payroll.status_${c.status}`)}</span></TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>
            )}

            {tab === 'employees' && <Employees employees={employees} runs={runs} rates={rates} costCenters={costCenters} />}

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{editing ? t('payroll.edit_contract') : t('payroll.new_contract')}</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={submit} className="space-y-4">
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div className="sm:col-span-2">
                                <Label>{t('payroll.person')}</Label>
                                <div className="mt-1 flex gap-2">
                                    <Select value={form.data.client_id} onValueChange={(v) => form.setData('client_id', v)}>
                                        <SelectTrigger><SelectValue placeholder="—" /></SelectTrigger>
                                        <SelectContent>
                                            {people.map((p) => (
                                                <SelectItem key={p.id} value={String(p.id)}>{p.name}{p.embg ? ` · ${p.embg}` : ''}</SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <Button type="button" variant="outline" size="icon" asChild title={t('payroll.add_person')}>
                                        <Link href="/clients/create?kind=individual"><UserPlus className="h-4 w-4" /></Link>
                                    </Button>
                                </div>
                                {form.errors.client_id && <p className="mt-1 text-xs text-red-600">{form.errors.client_id}</p>}
                            </div>
                            <div>
                                <Label>{t('payroll.number')}</Label>
                                <Input className="mt-1" value={form.data.number} onChange={(e) => form.setData('number', e.target.value)} error={form.errors.number} />
                            </div>
                            <div>
                                <Label>{t('payroll.date')}</Label>
                                <DateInput className="mt-1" value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} error={form.errors.date} />
                            </div>
                            <div>
                                <Label>{t('payroll.period_from')}</Label>
                                <DateInput className="mt-1" value={form.data.period_from} onChange={(e) => form.setData('period_from', e.target.value)} />
                            </div>
                            <div>
                                <Label>{t('payroll.period_to')}</Label>
                                <DateInput className="mt-1" value={form.data.period_to} onChange={(e) => form.setData('period_to', e.target.value)} error={form.errors.period_to} />
                            </div>
                        </div>
                        <div>
                            <Label>{t('payroll.description')}</Label>
                            <Textarea className="mt-1" rows={3} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                            {form.errors.description && <p className="mt-1 text-xs text-red-600">{form.errors.description}</p>}
                        </div>
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div>
                                <Label>{t('payroll.income_type')}</Label>
                                <Select value={form.data.income_type_code} onValueChange={(v) => form.setData('income_type_code', v)}>
                                    <SelectTrigger className="mt-1"><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        {incomeTypes.map((i) => (
                                            <SelectItem key={i.code} value={i.code}>{i.code} — {i.name}</SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <Label>{t('payroll.amount_basis')}</Label>
                                <Select value={form.data.amount_basis} onValueChange={(v) => form.setData('amount_basis', v as 'net' | 'gross')}>
                                    <SelectTrigger className="mt-1"><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="net">{t('payroll.basis_net')}</SelectItem>
                                        <SelectItem value="gross">{t('payroll.basis_gross')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <Label>{t('payroll.amount')}</Label>
                                <Input type="number" min="1" step="1" className="mt-1" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} error={form.errors.amount} />
                            </div>
                        </div>
                        {preview && (
                            <div className="grid grid-cols-3 gap-2 rounded-lg bg-gray-50 p-3 text-sm sm:grid-cols-5">
                                <div><div className="text-xs text-gray-500">{t('payroll.gross')}</div><div className="font-semibold">{formatNumber(preview.gross, 0)}</div></div>
                                <div><div className="text-xs text-gray-500">{t('payroll.normalized_costs')}</div><div>{formatNumber(preview.normalized, 0)}</div></div>
                                <div><div className="text-xs text-gray-500">{t('payroll.tax_base')}</div><div>{formatNumber(preview.base, 0)}</div></div>
                                <div><div className="text-xs text-gray-500">{t('payroll.tax')}</div><div>{formatNumber(preview.tax, 0)}</div></div>
                                <div><div className="text-xs text-gray-500">{t('payroll.net')}</div><div className="font-semibold text-green-700">{formatNumber(preview.net, 0)}</div></div>
                            </div>
                        )}
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setOpen(false)}>{t('payroll.cancel')}</Button>
                            <Button type="submit" disabled={form.processing} loading={form.processing}>{t('payroll.save')}</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

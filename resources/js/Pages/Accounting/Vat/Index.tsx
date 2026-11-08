import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import { AlertTriangle, CheckCircle2, FileDown, FileSpreadsheet, Lock } from 'lucide-react';

interface Period { from: string; to: string; label: string; due: string; status: string; submitted_at: string | null; amount: number | null; before_registration: boolean }
interface Row { date: string; document: string; partner: string | null; tax_number: string | null; base: number; tax: number; total: number; export?: boolean; reverse_charge?: boolean }
interface Props {
    year: number;
    periods: Period[];
    period: Period;
    isPayer: boolean;
    return: { status: string; manual: Record<string, string | number>; submitted_at: string | null };
    fields: Record<string, number>;
    sales: Row[];
    purchases: Row[];
    warnings: string[];
}

// [label key, base field, tax field]
const FIELDS: [string, number | null, number | null][] = [
    ['f1', 1, 2], ['f3', 3, 4], ['f5', 5, 6], ['f7', 7, null], ['f8', 8, null], ['f9', 9, null], ['f10', 10, null], ['f11', 11, null],
    ['f12', 12, 13], ['f14', 14, 15], ['f16', 16, 17], ['f18', 18, 19], ['f20', null, 20], ['f21', 21, 22], ['f23', 23, 24], ['f25', 25, 26],
    ['f27', 27, 28], ['f29', null, 29], ['f30', null, 30], ['f31', null, 31],
];

export default function VatIndex({ year, periods, period, isPayer, return: ret, fields, sales, purchases, warnings }: Props) {
    const { t } = useTranslation();
    const [tab, setTab] = useState<'return' | 'kif' | 'kuf'>('return');
    // Поднесување го заклучува периодот, а повторното отворање ги отклучува и подоцнежните — затоа потврда
    const [confirm, setConfirm] = useState<null | 'submit' | 'reopen'>(null);
    const [manual, setManual] = useState<Record<string, string>>(
        Object.fromEntries(Object.entries(ret.manual ?? {}).map(([k, v]) => [k, String(v ?? '')])),
    );
    const submitted = ret.status === 'submitted';
    const q = `from=${period.from}&to=${period.to}`;
    const payload = { from: period.from, to: period.to, manual };
    const manualInput = (k: string) => (
        <Input type="number" step="0.01" className="h-7 w-32 text-right" disabled={submitted} value={manual[k] ?? ''} onChange={(e) => setManual({ ...manual, [k]: e.target.value })} />
    );

    if (!isPayer) {
        return (
            <AppLayout>
                <Head title={t('vat04.title')} />
                <h1 className="mb-4 text-2xl font-bold text-gray-900">{t('vat04.title')}</h1>
                <Card><CardContent className="py-10 text-center text-gray-600">{t('vat04.not_payer')} <Link href="/settings/tax" className="text-blue-600 hover:underline">→</Link></CardContent></Card>
            </AppLayout>
        );
    }

    const table = (rows: Row[]) => (
        <Table>
            <TableHeader>
                <TableRow>
                    <TableHead>{t('vat04.date')}</TableHead>
                    <TableHead>{t('vat04.document')}</TableHead>
                    <TableHead>{t('vat04.partner')}</TableHead>
                    <TableHead>{t('vat04.tax_number')}</TableHead>
                    <TableHead className="text-right">{t('vat04.base')}</TableHead>
                    <TableHead className="text-right">{t('vat04.tax')}</TableHead>
                    <TableHead className="text-right">{t('vat04.total')}</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows.map((r, i) => (
                    <TableRow key={i}>
                        <TableCell className="whitespace-nowrap text-gray-500">{formatDate(r.date)}</TableCell>
                        <TableCell>
                            {r.document}
                            {r.export && <span className="ml-1 text-xs text-blue-600">({t('vat04.export')})</span>}
                            {r.reverse_charge && <span className="ml-1 text-xs text-blue-600">({t('vat04.reverse_charge')})</span>}
                        </TableCell>
                        <TableCell className="text-gray-600">{r.partner}</TableCell>
                        <TableCell className="font-mono text-xs">{r.tax_number}</TableCell>
                        <TableCell className="text-right">{formatNumber(r.base, 2)}</TableCell>
                        <TableCell className="text-right">{formatNumber(r.tax, 2)}</TableCell>
                        <TableCell className="text-right">{formatNumber(r.total, 2)}</TableCell>
                    </TableRow>
                ))}
                <TableRow className="bg-gray-50 font-semibold">
                    <TableCell colSpan={4}>{t('vat04.total')}</TableCell>
                    <TableCell className="text-right">{formatNumber(rows.reduce((a, r) => a + r.base, 0), 2)}</TableCell>
                    <TableCell className="text-right">{formatNumber(rows.reduce((a, r) => a + r.tax, 0), 2)}</TableCell>
                    <TableCell className="text-right">{formatNumber(rows.reduce((a, r) => a + r.total, 0), 2)}</TableCell>
                </TableRow>
            </TableBody>
        </Table>
    );

    return (
        <AppLayout>
            <Head title={t('vat04.title')} />
            <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900">{t('vat04.title')}</h1>
                    <p className="mt-1 text-sm text-gray-500">{t('vat04.subtitle')}</p>
                </div>
                <div className="flex gap-2">
                    <Button variant="outline" asChild><a href={`/accounting/vat/pdf?${q}`} target="_blank" rel="noreferrer"><FileDown className="mr-2 h-4 w-4" />{t('vat04.pdf')}</a></Button>
                    <Button variant="outline" asChild><a href={`/accounting/vat/xls?${q}`}><FileSpreadsheet className="mr-2 h-4 w-4" />{t('vat04.xls')}</a></Button>
                </div>
            </div>

            <div className="mb-6 flex flex-wrap items-center gap-2">
                <Button size="sm" variant="ghost" onClick={() => router.get('/accounting/vat', { year: year - 1 })}>← {year - 1}</Button>
                {periods.map((p) => (
                    <button
                        key={p.from}
                        onClick={() => router.get('/accounting/vat', { year, from: p.from }, { preserveState: false })}
                        className={cn('rounded-lg border px-3 py-1.5 text-left text-sm', p.from === period.from ? 'border-blue-500 bg-blue-50' : 'bg-white hover:bg-gray-50', p.before_registration && 'opacity-40')}
                    >
                        <div className="font-medium">{p.label}</div>
                        <div className="text-[11px] text-gray-500">
                            {p.status === 'submitted' ? <span className="text-green-700">✓ {t('vat04.status_submitted')}</span> : `${t('vat04.due')} ${formatDate(p.due)}`}
                        </div>
                    </button>
                ))}
                <Button size="sm" variant="ghost" onClick={() => router.get('/accounting/vat', { year: year + 1 })}>{year + 1} →</Button>
            </div>

            {warnings.map((w) => (
                <div key={w} className="mb-3 flex gap-2 rounded-md bg-amber-50 p-3 text-sm text-amber-800"><AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />{w}</div>
            ))}

            <div className="mb-4 flex border-b border-gray-200">
                {(['return', 'kif', 'kuf'] as const).map((x) => (
                    <button key={x} onClick={() => setTab(x)} className={cn('border-b-2 px-4 py-2 text-sm font-medium', tab === x ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500')}>
                        {t(`vat04.${x}`)} {x === 'kif' ? `(${sales.length})` : x === 'kuf' ? `(${purchases.length})` : ''}
                    </button>
                ))}
            </div>

            {tab === 'return' && (
                <div className="grid gap-6 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardContent className="p-0">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b bg-gray-50 text-xs text-gray-500">
                                        <th className="px-3 py-2 text-left" />
                                        <th className="w-12">{t('vat04.field')}</th>
                                        <th className="w-36 px-3 text-right">{t('vat04.base')}</th>
                                        <th className="w-12">{t('vat04.field')}</th>
                                        <th className="w-36 px-3 text-right">{t('vat04.tax')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {FIELDS.map(([label, b, tx]) => (
                                        <tr key={label} className={cn('border-b', tx !== null && [20, 29, 31].includes(tx) && 'bg-gray-50 font-semibold')}>
                                            <td className="px-3 py-1.5 text-gray-700">{t(`vat04.${label}`)}</td>
                                            <td className="text-center text-xs text-gray-400">{b ? String(b).padStart(2, '0') : ''}</td>
                                            <td className="px-3 text-right">{b === 27 ? manualInput('27') : b ? formatNumber(fields[b] ?? 0, 2) : ''}</td>
                                            <td className="text-center text-xs text-gray-400">{tx ? String(tx).padStart(2, '0') : ''}</td>
                                            <td className="px-3 text-right">{tx === 28 || tx === 30 ? manualInput(String(tx)) : tx ? formatNumber(fields[tx] ?? 0, 2) : ''}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>
                    <div className="space-y-4">
                        <Card>
                            <CardContent className="pt-6 text-center">
                                <div className="text-sm text-gray-500">{(fields[31] ?? 0) >= 0 ? t('vat04.payable') : t('vat04.refund')}</div>
                                <div className={cn('text-3xl font-bold', (fields[31] ?? 0) >= 0 ? 'text-gray-900' : 'text-green-700')}>{formatNumber(Math.abs(fields[31] ?? 0), 0)}</div>
                                <div className="mt-1 text-xs text-gray-500">{period.label} · {t('vat04.due')} {formatDate(period.due)}</div>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardHeader><CardDescription>{t('vat04.manual_hint')}</CardDescription></CardHeader>
                            <CardContent className="space-y-3">
                                <div>
                                    <Label>{t('vat04.reason_30')}</Label>
                                    <Textarea className="mt-1" rows={2} disabled={submitted} value={manual.reason_30 ?? ''} onChange={(e) => setManual({ ...manual, reason_30: e.target.value })} />
                                </div>
                                {submitted ? (
                                    <>
                                        <p className="flex items-center gap-1.5 text-sm text-green-700"><CheckCircle2 className="h-4 w-4" />{t('vat04.status_submitted')} {ret.submitted_at && formatDate(ret.submitted_at)} <Lock className="h-3 w-3" /></p>
                                        <Button variant="outline" size="sm" onClick={() => setConfirm('reopen')}>{t('vat04.reopen')}</Button>
                                    </>
                                ) : (
                                    <div className="flex flex-wrap gap-2">
                                        <Button variant="outline" onClick={() => router.post('/accounting/vat/save', payload, { preserveScroll: true })}>{t('vat04.save')}</Button>
                                        <Button onClick={() => setConfirm('submit')}>{t('vat04.submit')}</Button>
                                    </div>
                                )}
                                {!submitted && <p className="text-xs text-gray-500">{t('vat04.submit_hint')}</p>}
                            </CardContent>
                        </Card>
                    </div>
                </div>
            )}
            {tab === 'kif' && <Card><CardHeader><CardTitle className="text-base">{t('vat04.kif')}</CardTitle></CardHeader><CardContent className="p-0">{table(sales)}</CardContent></Card>}
            {tab === 'kuf' && <Card><CardHeader><CardTitle className="text-base">{t('vat04.kuf')}</CardTitle></CardHeader><CardContent className="p-0">{table(purchases)}</CardContent></Card>}
            <Dialog open={!!confirm} onOpenChange={(o) => !o && setConfirm(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{confirm === 'reopen' ? t('vat04.reopen_confirm_title') : t('vat04.submit_confirm_title')}</DialogTitle>
                        <DialogDescription>{confirm === 'reopen' ? t('vat04.reopen_confirm_desc') : t('vat04.submit_confirm_desc')}</DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setConfirm(null)}>{t('general.cancel')}</Button>
                        <Button
                            variant={confirm === 'reopen' ? 'destructive' : 'default'}
                            onClick={() => router.post(`/accounting/vat/${confirm}`, payload, { preserveScroll: true, onFinish: () => setConfirm(null) })}
                        >
                            {confirm === 'reopen' ? t('vat04.reopen') : t('vat04.submit')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

import { useRef } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import { AlertTriangle, ArrowLeft, CheckCircle2, Download, FileText, Trash2, Upload } from 'lucide-react';
import { STATUS_TONE } from './Index';

interface ContractRow {
    id: number; number: string; income_type_code: string; gross: number; normalized_costs: number; tax_base: number; tax: number; net: number;
    person: { name: string; embg: string | null; bank_account: string | null; bank_name: string | null } | null;
}

interface Calc {
    id: number; number: string; payment_date: string; gross: number; tax: number; net: number; status: string;
    ujp_number: string | null; ujp_date: string | null; ujp_status: string | null; folio_number: string | null;
    ujp_gross: number | null; ujp_tax: number | null; ujp_net: number | null; recap_path: string | null; paid_at: string | null; notes?: string | null;
    bank_transaction_id: number | null; contracts: ContractRow[];
}

interface Props {
    calculation: Calc;
    mismatch: boolean;
    incomeTypes: Record<string, { code: string; group_code: string; group_name: string; name: string }>;
}

export default function Calculation({ calculation: c, mismatch, incomeTypes }: Props) {
    const { t } = useTranslation();
    const fileRef = useRef<HTMLInputElement>(null);
    const base = `/accounting/payroll/calculations/${c.id}`;

    const upload = (file: File) => router.post(`${base}/recap`, { recap: file }, { forceFormData: true, preserveScroll: true });
    const setStatus = (status: string) => router.put(base, { status }, { preserveScroll: true });

    const compare = (ours: number, ujp: number | null) => (
        <span className={cn(ujp !== null && Math.abs(ujp - ours) > 1 && 'font-semibold text-red-600')}>
            {ujp !== null ? formatNumber(ujp, 0) : '—'} / {formatNumber(ours, 0)}
        </span>
    );

    return (
        <AppLayout>
            <Head title={c.number} />
            <Button variant="ghost" size="sm" asChild className="mb-4">
                <Link href="/accounting/payroll?tab=calculations" className="flex items-center gap-2"><ArrowLeft className="h-4 w-4" />{t('payroll.back')}</Link>
            </Button>

            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-3">
                    <h1 className="text-2xl font-bold text-gray-900">{c.number}</h1>
                    <span className={cn('rounded px-2 py-0.5 text-xs', STATUS_TONE[c.status])}>{t(`payroll.status_${c.status}`)}</span>
                </div>
                <div className="flex gap-2">
                    <Button variant="outline" asChild>
                        <a href={`${base}/csv`}><Download className="mr-2 h-4 w-4" />{t('payroll.download_csv')}</a>
                    </Button>
                    {!['accepted', 'paid'].includes(c.status) && (
                        <Button variant="outline" onClick={() => router.delete(base)}><Trash2 className="h-4 w-4 text-red-500" /></Button>
                    )}
                </div>
            </div>

            <div className="grid gap-6 lg:grid-cols-3">
                <div className="space-y-6 lg:col-span-2">
                    <Card>
                        <CardHeader><CardTitle>{t('payroll.recipients')}</CardTitle></CardHeader>
                        <CardContent className="p-0">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('payroll.embg')}</TableHead>
                                        <TableHead>{t('payroll.person')}</TableHead>
                                        <TableHead>{t('payroll.income_type')}</TableHead>
                                        <TableHead className="text-right">{t('payroll.gross')}</TableHead>
                                        <TableHead className="text-right">{t('payroll.tax')}</TableHead>
                                        <TableHead className="text-right">{t('payroll.net')}</TableHead>
                                        <TableHead />
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {c.contracts.map((r) => (
                                        <TableRow key={r.id}>
                                            <TableCell className="font-mono text-xs">{r.person?.embg}</TableCell>
                                            <TableCell>{r.person?.name}<div className="text-xs text-gray-400">{r.person?.bank_account}</div></TableCell>
                                            <TableCell className="text-xs text-gray-600">
                                                {incomeTypes[r.income_type_code]?.group_code} · {r.income_type_code}
                                                <div className="text-gray-400">{incomeTypes[r.income_type_code]?.name}</div>
                                            </TableCell>
                                            <TableCell className="text-right">{formatNumber(r.gross, 0)}</TableCell>
                                            <TableCell className="text-right">{formatNumber(r.tax, 0)}</TableCell>
                                            <TableCell className="text-right font-medium">{formatNumber(r.net, 0)}</TableCell>
                                            <TableCell>
                                                <a href={`/accounting/payroll/contracts/${r.id}/pdf`} target="_blank" rel="noreferrer" className="text-gray-400 hover:text-gray-700"><FileText className="h-4 w-4" /></a>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                    <TableRow className="bg-gray-50 font-semibold">
                                        <TableCell colSpan={3}>{formatDate(c.payment_date)}</TableCell>
                                        <TableCell className="text-right">{formatNumber(c.gross, 0)}</TableCell>
                                        <TableCell className="text-right">{formatNumber(c.tax, 0)}</TableCell>
                                        <TableCell className="text-right">{formatNumber(c.net, 0)}</TableCell>
                                        <TableCell />
                                    </TableRow>
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader><CardTitle>{t('payroll.steps_title')}</CardTitle></CardHeader>
                        <CardContent>
                            <ol className="ml-4 list-decimal space-y-2 text-sm text-gray-600">
                                <li>{t('payroll.step1')}</li>
                                <li>{t('payroll.step2')}</li>
                                <li>{t('payroll.step3')}</li>
                                <li>{t('payroll.step4')}</li>
                            </ol>
                            <p className="mt-3 text-xs text-gray-400">{t('payroll.xml_note')}</p>
                        </CardContent>
                    </Card>
                </div>

                <div className="space-y-6">
                    <Card>
                        <CardHeader><CardTitle>{t('payroll.recap')}</CardTitle></CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            {c.ujp_number ? (
                                <dl className="grid grid-cols-2 gap-y-1">
                                    <dt className="text-gray-500">{t('payroll.ujp_number')}</dt><dd className="font-medium">{c.ujp_number}</dd>
                                    <dt className="text-gray-500">{t('payroll.ujp_date')}</dt><dd>{c.ujp_date ? formatDate(c.ujp_date) : '—'}</dd>
                                    <dt className="text-gray-500">{t('payroll.ujp_status')}</dt><dd>{c.ujp_status}</dd>
                                    <dt className="text-gray-500">{t('payroll.folio')}</dt><dd className="font-mono text-xs">{c.folio_number}</dd>
                                    <dt className="col-span-2 mt-2 text-xs text-gray-400">{t('payroll.ujp_vs_ours')}</dt>
                                    <dt className="text-gray-500">{t('payroll.gross')}</dt><dd>{compare(c.gross, c.ujp_gross)}</dd>
                                    <dt className="text-gray-500">{t('payroll.tax')}</dt><dd>{compare(c.tax, c.ujp_tax)}</dd>
                                    <dt className="text-gray-500">{t('payroll.net')}</dt><dd>{compare(c.net, c.ujp_net)}</dd>
                                </dl>
                            ) : null}
                            {c.notes && <p className="text-xs text-gray-500">{c.notes}</p>}
                            {mismatch && (
                                <div className="flex gap-2 rounded-md bg-red-50 p-2 text-red-700"><AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" /><span>{c.recap_path ? t('payroll.recap_mismatch') : t('payroll.statement_mismatch', { paid: formatNumber(c.ujp_gross ?? 0, 0), calc: formatNumber(c.gross, 0), tax_paid: formatNumber(c.ujp_tax ?? 0, 0), tax_calc: formatNumber(c.tax, 0) })}</span></div>
                            )}
                            <input ref={fileRef} type="file" accept="application/pdf" className="hidden" onChange={(e) => e.target.files?.[0] && upload(e.target.files[0])} />
                            <div className="flex flex-wrap gap-2">
                                <Button variant={c.recap_path ? 'outline' : 'default'} size="sm" onClick={() => fileRef.current?.click()}>
                                    <Upload className="mr-2 h-4 w-4" />{t('payroll.upload_recap')}
                                </Button>
                                {c.recap_path && (
                                    <Button variant="ghost" size="sm" asChild>
                                        <a href={`${base}/recap`} target="_blank" rel="noreferrer">{t('payroll.view_recap')}</a>
                                    </Button>
                                )}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader><CardTitle>{t('payroll.payment')}</CardTitle></CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            <p className="text-gray-600">
                                {t('payroll.payment_hint', {
                                    amount: formatNumber(c.ujp_gross ?? c.gross, 0),
                                    folio: c.folio_number ?? '—',
                                    count: String(c.contracts.length + 1),
                                })}
                            </p>
                            {c.status === 'paid' ? (
                                <div className="flex items-center justify-between gap-2">
                                    <span className="flex items-center gap-1.5 font-medium text-green-700">
                                        <CheckCircle2 className="h-4 w-4" />
                                        {t('payroll.paid_on', { date: c.paid_at ? formatDate(c.paid_at) : '' })}
                                        {c.bank_transaction_id && <span className="text-xs text-gray-500">· {t('payroll.bank_matched')}</span>}
                                    </span>
                                    <Button variant="ghost" size="sm" onClick={() => setStatus(c.ujp_number ? 'accepted' : 'draft')}>{t('payroll.mark_unpaid')}</Button>
                                </div>
                            ) : (
                                <Button size="sm" disabled={!c.ujp_number} onClick={() => setStatus('paid')}>{t('payroll.mark_paid')}</Button>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}

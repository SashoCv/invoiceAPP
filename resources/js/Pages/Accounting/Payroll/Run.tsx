import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Card, CardContent } from '@/Components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { formatDate, formatNumber } from '@/lib/utils';
import { ArrowLeft, Download, FileText, Trash2 } from 'lucide-react';

interface Item { id: number; hours: number; gross: number; pio: number; health: number; employment: number; additional: number; allowance: number; tax_base: number; pit: number; net: number; employee: { name: string; embg: string; bank_account: string | null } }
interface Props { run: { id: number; period: string; payment_date: string; gross: number; contributions: number; pit: number; net: number; status: string; items: Item[] } }

export default function PayrollRunPage({ run }: Props) {
    const { t } = useTranslation();
    const base = `/accounting/payroll/runs/${run.id}`;
    const draft = run.status === 'draft';

    return (
        <AppLayout>
            <Head title={`${t('payroll.runs')} ${run.period}`} />
            <Button variant="ghost" size="sm" asChild className="mb-4">
                <Link href="/accounting/payroll?tab=employees" className="flex items-center gap-2"><ArrowLeft className="h-4 w-4" />{t('payroll.back')}</Link>
            </Button>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-2xl font-bold text-gray-900">{t('payroll.runs')} — {run.period} <span className="text-base font-normal text-gray-500">({formatDate(run.payment_date)})</span></h1>
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" asChild><a href={`${base}/payslips`} target="_blank" rel="noreferrer"><FileText className="mr-2 h-4 w-4" />{t('payroll.payslips')}</a></Button>
                    <Button variant="outline" asChild><a href={`${base}/csv`}><Download className="mr-2 h-4 w-4" />{t('payroll.mpin_csv')}</a></Button>
                    {draft && <Button onClick={() => router.put(base, { status: 'submitted' })}>{t('payroll.mark_submitted')}</Button>}
                    {run.status === 'submitted' && <Button onClick={() => router.put(base, { status: 'paid' })}>{t('payroll.mark_paid')}</Button>}
                    {run.status !== 'draft' && <Button variant="ghost" onClick={() => router.put(base, { status: 'draft' })}>{t('payroll.mark_unpaid')}</Button>}
                    {run.status !== 'paid' && <Button variant="outline" onClick={() => router.delete(base)}><Trash2 className="h-4 w-4 text-red-500" /></Button>}
                </div>
            </div>
            <p className="mb-4 text-xs text-gray-500">{t('payroll.mpin_hint')}</p>
            <Card>
                <CardContent className="overflow-x-auto p-0">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('payroll.name')}</TableHead>
                                <TableHead className="text-right">{t('payroll.gross')}</TableHead>
                                <TableHead className="text-right">{t('payroll.pio')}</TableHead>
                                <TableHead className="text-right">{t('payroll.health')}</TableHead>
                                <TableHead className="text-right">{t('payroll.employment')}</TableHead>
                                <TableHead className="text-right">{t('payroll.additional')}</TableHead>
                                <TableHead className="text-right">{t('payroll.allowance')}</TableHead>
                                <TableHead className="text-right">{t('payroll.tax')}</TableHead>
                                <TableHead className="text-right">{t('payroll.net')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {run.items.map((i) => (
                                <TableRow key={i.id}>
                                    <TableCell>{i.employee.name}<div className="font-mono text-xs text-gray-400">{i.employee.embg}</div></TableCell>
                                    <TableCell className="text-right">
                                        {draft ? (
                                            <Input type="number" className="ml-auto h-8 w-28 text-right" defaultValue={i.gross}
                                                onBlur={(e) => Number(e.target.value) !== i.gross && router.put(`${base}/items/${i.id}`, { gross: e.target.value }, { preserveScroll: true })} />
                                        ) : formatNumber(i.gross, 0)}
                                    </TableCell>
                                    <TableCell className="text-right text-gray-500">{formatNumber(i.pio, 0)}</TableCell>
                                    <TableCell className="text-right text-gray-500">{formatNumber(i.health, 0)}</TableCell>
                                    <TableCell className="text-right text-gray-500">{formatNumber(i.employment, 0)}</TableCell>
                                    <TableCell className="text-right text-gray-500">{formatNumber(i.additional, 0)}</TableCell>
                                    <TableCell className="text-right text-gray-500">{formatNumber(i.allowance, 0)}</TableCell>
                                    <TableCell className="text-right">{formatNumber(i.pit, 0)}</TableCell>
                                    <TableCell className="text-right font-semibold">{formatNumber(i.net, 0)}</TableCell>
                                </TableRow>
                            ))}
                            <TableRow className="bg-gray-50 font-semibold">
                                <TableCell>{t('payroll.status')}: {t(`payroll.run_status_${run.status}`)}</TableCell>
                                <TableCell className="text-right">{formatNumber(run.gross, 0)}</TableCell>
                                <TableCell colSpan={4} className="text-right">{t('payroll.contributions')}: {formatNumber(run.contributions, 0)}</TableCell>
                                <TableCell />
                                <TableCell className="text-right">{formatNumber(run.pit, 0)}</TableCell>
                                <TableCell className="text-right">{formatNumber(run.net, 0)}</TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
        </AppLayout>
    );
}

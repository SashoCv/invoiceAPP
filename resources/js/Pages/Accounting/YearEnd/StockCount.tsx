import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Card, CardContent } from '@/Components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatNumber } from '@/lib/utils';
import { ArrowLeft, FileDown } from 'lucide-react';
import { DateInput } from '@/Components/ui/date-input';

interface Row { article_id: number; name: string; code: string | null; unit: string; book_qty: number; unit_cost: number; counted_qty: number | null }
interface Props { year: number; date: string; rows: Row[]; count: { id: number; status: string; commission: string | null } | null }

export default function StockCount({ year, date, rows, count }: Props) {
    const { t } = useTranslation();
    const [counted, setCounted] = useState<Record<number, string>>(Object.fromEntries(rows.map((r) => [r.article_id, r.counted_qty === null ? '' : String(r.counted_qty)])));
    const [commission, setCommission] = useState(count?.commission ?? '');
    const posted = count?.status === 'posted';
    const diffValue = rows.reduce((a, r) => a + (counted[r.article_id] === '' ? 0 : (parseFloat(counted[r.article_id]) - r.book_qty) * r.unit_cost), 0);
    const save = (post: boolean) => router.post('/accounting/year-end/stock-count', {
        date, commission, post,
        items: rows.map((r) => ({ article_id: r.article_id, book_qty: r.book_qty, unit_cost: r.unit_cost, counted_qty: counted[r.article_id] === '' ? null : counted[r.article_id] })),
    }, { preserveScroll: true });

    return (
        <AppLayout>
            <Head title={t('yearend.stock_count')} />
            <Button variant="ghost" size="sm" asChild className="mb-4"><Link href={`/accounting/year-end?year=${year}`} className="flex items-center gap-2"><ArrowLeft className="h-4 w-4" />{t('yearend.title')}</Link></Button>
            <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
                <h1 className="text-2xl font-bold text-gray-900">{t('yearend.stock_count')}</h1>
                <div className="flex flex-wrap items-end gap-2">
                    <div><Label className="text-xs">{t('yearend.count_date')}</Label><DateInput className="h-9 w-40" defaultValue={date} onChange={(e) => e.target.value && router.get('/accounting/year-end/stock-count', { year, date: e.target.value })} /></div>
                    <div><Label className="text-xs">{t('yearend.commission')}</Label><Input className="h-9 w-64" value={commission} disabled={posted} onChange={(e) => setCommission(e.target.value)} /></div>
                    <Button variant="outline" asChild><a href={`/accounting/year-end/stock-count/pdf?date=${date}`} target="_blank" rel="noreferrer"><FileDown className="mr-2 h-4 w-4" />{t('yearend.count_pdf')}</a></Button>
                </div>
            </div>
            <Card>
                <CardContent className="p-0">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('yearend.article')}</TableHead>
                                <TableHead className="text-right">{t('yearend.book_qty')}</TableHead>
                                <TableHead className="w-36 text-right">{t('yearend.counted_qty')}</TableHead>
                                <TableHead className="text-right">{t('yearend.difference')}</TableHead>
                                <TableHead className="text-right">{t('yearend.unit_cost')}</TableHead>
                                <TableHead className="text-right">{t('yearend.value_diff')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {rows.map((r) => {
                                const c = counted[r.article_id];
                                const diff = c === '' ? null : parseFloat(c) - r.book_qty;
                                return (
                                    <TableRow key={r.article_id}>
                                        <TableCell>{r.name}<span className="ml-2 text-xs text-gray-400">{r.code}</span></TableCell>
                                        <TableCell className="text-right">{formatNumber(r.book_qty, 0)} {r.unit}</TableCell>
                                        <TableCell className="text-right">
                                            <Input type="number" min="0" step="0.001" inputMode="decimal" className="ml-auto h-8 w-24 text-right" disabled={posted} value={c} onChange={(e) => setCounted({ ...counted, [r.article_id]: e.target.value })} />
                                        </TableCell>
                                        <TableCell className={cn('text-right font-medium', diff !== null && diff > 0 && 'text-green-700', diff !== null && diff < 0 && 'text-red-600')}>{diff === null ? '' : formatNumber(diff, 0)}</TableCell>
                                        <TableCell className="text-right text-gray-500">{formatNumber(r.unit_cost, 2)}</TableCell>
                                        <TableCell className="text-right">{diff === null ? '' : formatNumber(diff * r.unit_cost, 2)}</TableCell>
                                    </TableRow>
                                );
                            })}
                            <TableRow className="bg-gray-50 font-semibold"><TableCell colSpan={5}>{t('yearend.value_diff')}</TableCell><TableCell className="text-right">{formatNumber(diffValue, 2)}</TableCell></TableRow>
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
            {!posted && (
                <div className="mt-4 flex justify-end gap-2">
                    <Button variant="outline" onClick={() => save(false)}>{t('yearend.count_save')}</Button>
                    <Button onClick={() => save(true)}>{t('yearend.count_post')}</Button>
                </div>
            )}
        </AppLayout>
    );
}

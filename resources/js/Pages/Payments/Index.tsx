import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Card, CardContent } from '@/Components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { useSubscription } from '@/hooks/use-subscription';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import { FileText, Landmark } from 'lucide-react';
import { DateInput } from '@/Components/ui/date-input';

interface Item {
    id: number; type: string; number: string; date: string; due_date: string | null; total: number; paid: number; open: number;
    currency: string; partner_id: number | null; partner: string | null; url: string; days_overdue: number; bucket: string;
}
interface PartnerRow { partner_id: number | null; partner: string; open: number; overdue: number; count: number }
interface HistoryRow { id: number; date: string; amount: number; kind: string; document: string; direction: 'in' | 'out'; statement_id: number | null }

interface Props {
    tab: 'customers' | 'suppliers' | 'history';
    asOf: string;
    partnerId: number | null;
    items: Item[];
    byPartner: PartnerRow[];
    buckets: Record<string, number>;
    history: HistoryRow[];
}

const BUCKETS = ['current', '1_30', '31_60', '61_90', '90_plus'];

export default function PaymentsIndex({ tab, asOf, partnerId, items, byPartner, buckets, history }: Props) {
    const { t } = useTranslation();
    // Изводите се во пакетот „Бизнис“
    const { hasBusiness } = useSubscription();
    const [date, setDate] = useState(asOf);
    const go = (params: Record<string, string | number | null>) =>
        router.get('/payments', Object.fromEntries(Object.entries({ tab, as_of: date, partner_id: partnerId, ...params }).filter(([, v]) => v !== null && v !== '')), { preserveState: true });
    const total = Object.values(buckets).reduce((a, b) => a + b, 0);

    return (
        <AppLayout>
            <Head title={t('payments.title')} />
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900">{t('payments.title')}</h1>
                    <p className="mt-1 text-sm text-gray-500">{t('payments.subtitle')}</p>
                </div>
                {hasBusiness && (
                    <Button variant="outline" asChild>
                        <Link href="/bank-statements"><Landmark className="mr-2 h-4 w-4" />{t('bank.statements')}</Link>
                    </Button>
                )}
            </div>

            <div className="mb-4 flex flex-wrap items-end justify-between gap-3 border-b border-gray-200">
                <div className="flex">
                    {(['customers', 'suppliers', 'history'] as const).map((x) => (
                        <button
                            key={x}
                            onClick={() => router.get('/payments', { tab: x, as_of: date })}
                            className={cn('border-b-2 px-4 py-2 text-sm font-medium', tab === x ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700')}
                        >
                            {t(`payments.tab_${x}`)}
                        </button>
                    ))}
                </div>
                {tab !== 'history' && (
                    <div className="flex items-end gap-2 pb-2">
                        <div>
                            <Label className="text-xs">{t('payments.as_of')}</Label>
                            <DateInput className="h-8 w-40" value={date} onChange={(e) => setDate(e.target.value)} />
                        </div>
                        <Button size="sm" onClick={() => go({ as_of: date })}>{t('payments.filter')}</Button>
                    </div>
                )}
            </div>

            {tab !== 'history' && (
                <>
                    <div className="mb-6 grid grid-cols-2 gap-3 md:grid-cols-6">
                        <Card><CardContent className="pt-4"><div className="text-xs text-gray-500">{t('payments.total_open')}</div><div className="text-lg font-bold">{formatNumber(total, 0)}</div></CardContent></Card>
                        {BUCKETS.map((b) => (
                            <Card key={b}>
                                <CardContent className="pt-4">
                                    <div className="text-xs text-gray-500">{t(`payments.bucket_${b}`)}</div>
                                    <div className={cn('text-lg font-semibold', b !== 'current' && buckets[b] > 0 && 'text-red-600')}>{formatNumber(buckets[b] ?? 0, 0)}</div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>

                    <div className="grid gap-6 lg:grid-cols-3">
                        <Card>
                            <CardContent className="p-0">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>{t('payments.partner')}</TableHead>
                                            <TableHead className="text-right">{t('payments.open')}</TableHead>
                                            <TableHead />
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {partnerId && (
                                            <TableRow className="cursor-pointer" onClick={() => go({ partner_id: null })}>
                                                <TableCell colSpan={3} className="text-blue-600">← {t('payments.all_partners')}</TableCell>
                                            </TableRow>
                                        )}
                                        {byPartner.map((p) => (
                                            <TableRow key={p.partner_id ?? 0} className={cn('cursor-pointer', partnerId === p.partner_id && 'bg-blue-50')} onClick={() => go({ partner_id: p.partner_id })}>
                                                <TableCell>
                                                    <div className="font-medium">{p.partner}</div>
                                                    <div className="text-xs text-gray-400">{p.count} · {t('payments.overdue')}: {formatNumber(p.overdue, 0)}</div>
                                                </TableCell>
                                                <TableCell className="text-right font-semibold">{formatNumber(p.open, 0)}</TableCell>
                                                <TableCell onClick={(e) => e.stopPropagation()}>
                                                    {p.partner_id && (
                                                        <a href={`/payments/ios/${p.partner_id}?as_of=${date}`} target="_blank" rel="noreferrer" title={t('payments.ios_hint')} className="text-gray-400 hover:text-gray-700">
                                                            <FileText className="h-4 w-4" />
                                                        </a>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>

                        <Card className="lg:col-span-2">
                            <CardContent className="p-0">
                                {items.length === 0 ? (
                                    <div className="py-12 text-center text-gray-500">{t('payments.no_items')}</div>
                                ) : (
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>{t('payments.document')}</TableHead>
                                                <TableHead>{t('payments.date')}</TableHead>
                                                <TableHead>{t('payments.due_date')}</TableHead>
                                                <TableHead className="text-right">{t('payments.total')}</TableHead>
                                                <TableHead className="text-right">{t('payments.paid')}</TableHead>
                                                <TableHead className="text-right">{t('payments.open')}</TableHead>
                                                <TableHead className="text-right">{t('payments.days_overdue')}</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {items.map((i) => (
                                                <TableRow key={`${i.type}-${i.id}`}>
                                                    <TableCell>
                                                        <Link href={i.url} className="font-medium text-blue-600 hover:underline">{i.number}</Link>
                                                        {!partnerId && <div className="text-xs text-gray-400">{i.partner}</div>}
                                                    </TableCell>
                                                    <TableCell className="text-gray-500">{formatDate(i.date)}</TableCell>
                                                    <TableCell className="text-gray-500">{i.due_date ? formatDate(i.due_date) : '—'}</TableCell>
                                                    <TableCell className="text-right">{formatNumber(i.total, 2)}</TableCell>
                                                    <TableCell className="text-right text-gray-500">{formatNumber(i.paid, 2)}</TableCell>
                                                    <TableCell className="text-right font-semibold">{formatNumber(i.open, 2)}</TableCell>
                                                    <TableCell className={cn('text-right', i.days_overdue > 0 && 'font-medium text-red-600')}>{i.days_overdue || ''}</TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </>
            )}

            {tab === 'history' && (
                <Card>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('payments.date')}</TableHead>
                                    <TableHead>{t('payments.document')}</TableHead>
                                    <TableHead>{t('payments.kind_payment')}</TableHead>
                                    <TableHead className="text-right">{t('payments.total')}</TableHead>
                                    <TableHead>{t('payments.statement')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {history.map((h) => (
                                    <TableRow key={h.id}>
                                        <TableCell className="text-gray-500">{formatDate(h.date)}</TableCell>
                                        <TableCell>{h.document}</TableCell>
                                        <TableCell className="text-xs text-gray-500">{t(`payments.kind_${h.kind}`)}</TableCell>
                                        <TableCell className={cn('text-right font-medium', h.direction === 'in' ? 'text-green-700' : 'text-red-600')}>
                                            {h.direction === 'in' ? '+' : '−'}{formatNumber(h.amount, 2)}
                                        </TableCell>
                                        <TableCell>{hasBusiness && h.statement_id && <Link href={`/bank-statements/${h.statement_id}`} className="text-blue-600 hover:underline">→</Link>}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            )}
        </AppLayout>
    );
}

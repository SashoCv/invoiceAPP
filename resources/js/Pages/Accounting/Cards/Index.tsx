import { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import { DateInput } from '@/Components/ui/date-input';

interface Month { month: string; sales: number; net: number; commission: number; effective: number | null; balance: number }
interface Props {
    year: number; opening: number; months: Month[]; rate: number | null; suggested: number | null; balance: number;
    adjustments: { id: number; date: string; number: number | null; amount: number }[];
}

/** Картички: продажба со картички (127), нето приливи од банката, провизија по месец и порамнување */
export default function CardsIndex({ year, opening, months, rate, suggested, balance, adjustments }: Props) {
    const { t } = useTranslation();
    const settings = useForm({ card_commission_rate: rate != null ? String(rate) : '' });
    const [adjust, setAdjust] = useState({ date: `${year}-12-31`, amount: balance > 0 ? String(balance) : '' });

    return (
        <AppLayout>
            <Head title={t('cards.title')} />
            <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900">{t('cards.title')}</h1>
                    <p className="mt-1 max-w-3xl text-sm text-gray-500">{t('cards.subtitle')}</p>
                </div>
                <div>
                    <Label className="text-xs">{t('travel.year')}</Label>
                    <Input type="number" className="h-9 w-24" defaultValue={year} onBlur={(e) => router.get('/accounting/cards', { year: e.target.value }, { preserveState: true })} />
                </div>
            </div>

            <div className="mb-4 grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader><CardTitle className="text-base">{t('cards.rate_title')}</CardTitle></CardHeader>
                    <CardContent className="space-y-2 text-sm">
                        <div className="flex items-end gap-2">
                            <div>
                                <Label className="text-xs">{t('cards.rate')}</Label>
                                <Input type="number" step="0.01" min="0" className="h-9 w-28" value={settings.data.card_commission_rate} onChange={(e) => settings.setData('card_commission_rate', e.target.value)} />
                            </div>
                            <Button size="sm" onClick={() => settings.put('/accounting/cards/settings', { preserveScroll: true })}>{t('general.save')}</Button>
                            {suggested != null && <Button size="sm" variant="ghost" onClick={() => settings.setData('card_commission_rate', String(suggested))}>{t('cards.use_suggested', { rate: formatNumber(suggested, 2) })}</Button>}
                        </div>
                        <p className="text-xs text-gray-500">{t('cards.rate_hint')}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader><CardTitle className="text-base">{t('cards.adjust_title')}</CardTitle></CardHeader>
                    <CardContent className="space-y-2 text-sm">
                        <div className="flex justify-between"><span>{t('cards.balance_now')}</span><span className={cn('font-semibold', Math.abs(balance) > 1 && 'text-amber-700')}>{formatNumber(balance, 2)}</span></div>
                        <div className="flex items-end gap-2">
                            <div><Label className="text-xs">{t('cards.adjust_date')}</Label><DateInput className="h-9 w-40" value={adjust.date} onChange={(e) => setAdjust({ ...adjust, date: e.target.value })} /></div>
                            <div><Label className="text-xs">{t('cards.adjust_amount')}</Label><Input type="number" step="0.01" className="h-9 w-32" value={adjust.amount} onChange={(e) => setAdjust({ ...adjust, amount: e.target.value })} /></div>
                            <Button size="sm" variant="outline" disabled={!Number(adjust.amount)} onClick={() => router.post('/accounting/cards/adjust', adjust, { preserveScroll: true })}>{t('cards.adjust')}</Button>
                        </div>
                        <p className="text-xs text-gray-500">{t('cards.adjust_hint')}</p>
                        {adjustments.map((a) => <div key={a.id} className="text-xs text-gray-600">{t('cards.adjusted_on', { date: formatDate(a.date), number: String(a.number ?? '') })}: {formatNumber(a.amount, 2)}</div>)}
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardContent className="p-0">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('cards.month')}</TableHead>
                                <TableHead className="text-right">{t('cards.sales')}</TableHead>
                                <TableHead className="text-right">{t('cards.net')}</TableHead>
                                <TableHead className="text-right">{t('cards.commission')}</TableHead>
                                <TableHead className="text-right">{t('cards.effective')}</TableHead>
                                <TableHead className="text-right">{t('cards.balance')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow className="text-gray-500"><TableCell colSpan={5}>{t('cards.opening')}</TableCell><TableCell className="text-right">{formatNumber(opening, 2)}</TableCell></TableRow>
                            {months.map((m) => (
                                <TableRow key={m.month}>
                                    <TableCell>{m.month}</TableCell>
                                    <TableCell className="text-right">{formatNumber(m.sales, 2)}</TableCell>
                                    <TableCell className="text-right">{formatNumber(m.net, 2)}</TableCell>
                                    <TableCell className="text-right">{formatNumber(m.commission, 2)}</TableCell>
                                    <TableCell className="text-right">{m.effective != null ? `${formatNumber(m.effective, 2)}%` : '—'}</TableCell>
                                    <TableCell className="text-right font-medium">{formatNumber(m.balance, 2)}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
        </AppLayout>
    );
}

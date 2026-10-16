import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatNumber } from '@/lib/utils';
import { CheckCircle2, Circle, FileSpreadsheet, FileText } from 'lucide-react';

interface Step { key: string; ok: boolean; count?: number; amount?: number; url: string | null }
interface Tax {
    profit: number; adjustments: Record<string, { suggested: number; amount: number }>; non_deductible: number; base: number; tax: number;
    advances_paid: number; payable: number; monthly_advance_next_year: number; revenue: number;
    db_vp: { eligible: boolean; mandatory: boolean; tax: number }; regime: 'db' | 'db_vp' | 'dld'; sole_trader: boolean; owner_withdrawals: number;
}
interface Props {
    year: number;
    checklist: Step[];
    fx: { rows: { number: string; partner: string; currency: string; open: number; booked_mkd: number; now_mkd: number; diff: number }[]; total: number };
    tax: Tax;
    result: number;
    lockedUntil: string | null;
}

export default function YearEndIndex({ year, checklist, fx, tax }: Props) {
    const { t } = useTranslation();
    const [adj, setAdj] = useState<Record<string, string>>(Object.fromEntries(Object.entries(tax.adjustments).map(([k, v]) => [k, String(v.amount)])));
    const [advances, setAdvances] = useState(String(tax.advances_paid || ''));
    const [regime, setRegime] = useState(tax.regime);
    const closed = checklist.find((s) => s.key === 'closing')?.ok;
    const finalTax = regime === 'db_vp' ? tax.db_vp.tax : tax.tax;

    return (
        <AppLayout>
            <Head title={t('yearend.title')} />
            <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900">{t('yearend.title')} {year}</h1>
                    <p className="mt-1 text-sm text-gray-500">{t('yearend.subtitle')}</p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button variant="ghost" onClick={() => router.get('/accounting/year-end', { year: year - 1 })}>← {year - 1}</Button>
                    <Button variant="ghost" onClick={() => router.get('/accounting/year-end', { year: year + 1 })}>{year + 1} →</Button>
                    <Button variant="outline" asChild><Link href={`/accounting/annual?year=${year}`}><FileText className="mr-2 h-4 w-4" />{t('yearend.annual')}</Link></Button>
                    <Button variant="outline" asChild><a href={`/accounting/year-end/archive?year=${year}`}><FileSpreadsheet className="mr-2 h-4 w-4" />{t('yearend.archive')}</a></Button>
                </div>
            </div>

            <div className="grid gap-6 lg:grid-cols-5">
                <Card className="lg:col-span-3">
                    <CardContent className="space-y-1 pt-6">
                        {checklist.map((s, i) => (
                            <div key={s.key} className="flex items-center gap-3 rounded-lg px-3 py-2 hover:bg-gray-50">
                                <span className="w-5 text-xs text-gray-400">{i + 1}.</span>
                                {s.ok ? <CheckCircle2 className="h-5 w-5 text-green-600" /> : <Circle className="h-5 w-5 text-gray-300" />}
                                <span className={cn('flex-1 text-sm', s.ok ? 'text-gray-500' : 'font-medium text-gray-900')}>
                                    {t(`yearend.step_${s.key}`)}
                                    {!s.ok && s.count ? <span className="ml-2 text-xs text-amber-600">{t('yearend.open_count', { count: String(s.count) })}</span> : null}
                                    {s.key === 'fx' && s.amount ? <span className="ml-2 text-xs text-gray-500">{formatNumber(s.amount, 2)}</span> : null}
                                </span>
                                {s.url && <Link href={s.url} className="text-sm text-blue-600 hover:underline">{t('yearend.go')} →</Link>}
                            </div>
                        ))}
                        <div className="mt-4 border-t pt-4">
                            <p className="mb-3 text-xs text-gray-500">{t('yearend.close_hint')}</p>
                            {closed ? (
                                <Button variant="outline" onClick={() => router.post('/accounting/year-end/reopen', { year }, { preserveScroll: true })}>{t('yearend.reopen')}</Button>
                            ) : (
                                <div className="flex gap-2">
                                    <Button onClick={() => router.post('/accounting/year-end/close', { year }, { preserveScroll: true })}>{t('yearend.close')}</Button>
                                    <Button variant="outline" onClick={() => router.post('/accounting/year-end/close', { year, lock: true }, { preserveScroll: true })}>{t('yearend.close_lock')}</Button>
                                </div>
                            )}
                        </div>
                    </CardContent>
                </Card>

                <div className="space-y-6 lg:col-span-2">
                    <Card>
                        <CardHeader><CardTitle className="text-base">{tax.sole_trader ? t('yearend.tax_title_dld') : t('yearend.tax_title')}</CardTitle></CardHeader>
                        <CardContent className="space-y-2 text-sm">
                            <div className="flex justify-between"><span>{t('yearend.profit')}</span><span className="font-medium">{formatNumber(tax.profit, 0)}</span></div>
                            <div className="pt-1 text-xs font-semibold uppercase text-gray-400">{t('yearend.non_deductible')}</div>
                            {Object.entries(tax.adjustments).map(([k, v]) => (
                                <div key={k} className="flex items-center justify-between gap-2">
                                    <span className="text-gray-600">{t(`yearend.adj_${k}`)}{v.suggested ? <span className="ml-1 text-[10px] text-gray-400">({t('yearend.suggested')} {formatNumber(v.suggested, 0)})</span> : null}</span>
                                    <Input type="number" min="0" className="h-7 w-28 text-right" value={adj[k] ?? ''} onChange={(e) => setAdj({ ...adj, [k]: e.target.value })} />
                                </div>
                            ))}
                            <div className="flex justify-between border-t pt-2"><span>{t('yearend.tax_base')}</span><span>{formatNumber(tax.base, 0)}</span></div>
                            <div className="flex justify-between"><span>{tax.sole_trader ? t('yearend.profit_tax_dld') : t('yearend.profit_tax')}</span><span>{formatNumber(tax.tax, 0)}</span></div>
                            <div className="flex items-center justify-between gap-2">
                                <span>{t('yearend.advances_paid')}</span>
                                <Input type="number" min="0" className="h-7 w-28 text-right" value={advances} onChange={(e) => setAdvances(e.target.value)} />
                            </div>
                            {tax.sole_trader ? (
                                <div className="rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-900">
                                    {t('yearend.sole_trader_hint', { withdrawals: formatNumber(tax.owner_withdrawals, 0) })}
                                </div>
                            ) : (
                                <div>
                                    <Label className="text-xs">{t('yearend.regime')}</Label>
                                    <div className="mt-1 flex gap-1">
                                        {(['db', 'db_vp'] as const).map((r) => (
                                            <Button key={r} size="sm" variant={regime === r ? 'default' : 'outline'} disabled={r === 'db_vp' && !tax.db_vp.eligible} onClick={() => setRegime(r)}>{t(`yearend.regime_${r}`)}</Button>
                                        ))}
                                    </div>
                                    <p className="mt-1 text-[11px] text-gray-500">{t('yearend.db_vp_hint', { revenue: formatNumber(tax.revenue, 0), tax: formatNumber(tax.db_vp.tax, 0) })}</p>
                                </div>
                            )}
                            <div className="flex justify-between border-t pt-2 font-semibold">
                                <span>{finalTax - tax.advances_paid >= 0 ? t('yearend.tax_payable') : t('yearend.tax_overpaid')}</span>
                                <span>{formatNumber(Math.abs(finalTax - tax.advances_paid), 0)}</span>
                            </div>
                            {regime !== 'db_vp' && <p className="text-xs text-gray-500">{t('yearend.advance_next', { amount: formatNumber(tax.monthly_advance_next_year, 0) })}</p>}
                            <Button size="sm" variant="outline" onClick={() => router.post('/accounting/year-end/tax', { year, adjustments: adj, advances_paid: advances || 0, regime }, { preserveScroll: true })}>{t('vat04.save')}</Button>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('yearend.fx_title')}</CardTitle>
                            {fx.rows.length === 0 && <CardDescription>{t('yearend.fx_none')}</CardDescription>}
                        </CardHeader>
                        {fx.rows.length > 0 && (
                            <CardContent className="space-y-2 text-sm">
                                {fx.rows.map((r, i) => (
                                    <div key={i} className="flex justify-between text-xs">
                                        <span>{r.number} · {r.partner} · {formatNumber(r.open, 2)} {r.currency}</span>
                                        <span className={r.diff >= 0 ? 'text-green-700' : 'text-red-600'}>{formatNumber(r.diff, 2)}</span>
                                    </div>
                                ))}
                                <Button size="sm" onClick={() => router.post('/accounting/year-end/fx', { year }, { preserveScroll: true })}>{t('yearend.fx_post')}</Button>
                            </CardContent>
                        )}
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}

import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatNumber } from '@/lib/utils';
import { AlertTriangle, FileDown } from 'lucide-react';

type Line = { key: string; amount: number };
interface BS { assets: Line[]; liabilities: Line[]; total_assets: number; total_liabilities: number; difference: number }
interface IS { lines: Line[]; income: number; expenses: number; profit: number }
interface Props { year: number; balanceSheet: BS; incomeStatement: IS; previous: { balanceSheet: BS; incomeStatement: IS }; tax: { tax: number; regime: string; db_vp: { tax: number } } }

export default function Annual({ year, balanceSheet: bs, incomeStatement: is, previous, tax }: Props) {
    const { t } = useTranslation();
    const n = (v: number) => formatNumber(v, 0);
    const rows = (lines: Line[], prev: Line[], prefix: string) => lines.map((l, i) => (
        <tr key={l.key} className="border-b">
            <td className="px-4 py-1.5">{t(`yearend.${prefix}_${l.key}`)}</td>
            <td className="px-4 text-right">{n(l.amount)}</td>
            <td className="px-4 text-right text-gray-400">{n(prev[i]?.amount ?? 0)}</td>
        </tr>
    ));
    const total = (label: string, a: number, b: number) => (
        <tr className="bg-gray-50 font-semibold"><td className="px-4 py-1.5">{label}</td><td className="px-4 text-right">{n(a)}</td><td className="px-4 text-right text-gray-500">{n(b)}</td></tr>
    );
    const header = <thead><tr className="border-b text-xs text-gray-500"><th className="px-4 py-2 text-left" /><th className="px-4 text-right">{year}</th><th className="px-4 text-right">{year - 1}</th></tr></thead>;
    const finalTax = (tax as { effective_tax?: number }).effective_tax ?? (tax.regime === 'db_vp' ? tax.db_vp.tax : tax.tax);

    return (
        <AppLayout>
            <Head title={`${t('yearend.annual')} ${year}`} />
            <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900">{t('yearend.annual')} {year}</h1>
                    <p className="mt-1 max-w-3xl text-sm text-gray-500">{t('yearend.annual_subtitle')}</p>
                </div>
                <div className="flex gap-2">
                    <Button variant="ghost" onClick={() => router.get('/accounting/annual', { year: year - 1 })}>← {year - 1}</Button>
                    <Button variant="ghost" onClick={() => router.get('/accounting/annual', { year: year + 1 })}>{year + 1} →</Button>
                    <Button variant="outline" asChild><Link href={`/accounting/year-end?year=${year}`}>{t('yearend.title')}</Link></Button>
                    <Button variant="outline" asChild><a href={`/accounting/annual/pdf?year=${year}`} target="_blank" rel="noreferrer"><FileDown className="mr-2 h-4 w-4" />{t('yearend.pdf')}</a></Button>
                </div>
            </div>
            {Math.abs(bs.difference) >= 1 && (
                <div className="mb-4 flex gap-2 rounded-md bg-red-50 p-3 text-sm text-red-700"><AlertTriangle className="h-4 w-4" />{t('yearend.difference_bs')}: {n(bs.difference)}</div>
            )}
            <div className="grid gap-6 lg:grid-cols-2">
                <Card>
                    <CardHeader><CardTitle>{t('yearend.balance_sheet')}</CardTitle></CardHeader>
                    <CardContent className="p-0">
                        <table className="w-full text-sm">
                            {header}
                            <tbody>
                                <tr><td colSpan={3} className="bg-blue-50/50 px-4 py-1 text-xs font-bold uppercase">{t('yearend.assets')}</td></tr>
                                {rows(bs.assets, previous.balanceSheet.assets, 'bs')}
                                {total(t('yearend.total_assets'), bs.total_assets, previous.balanceSheet.total_assets)}
                                <tr><td colSpan={3} className="bg-blue-50/50 px-4 py-1 text-xs font-bold uppercase">{t('yearend.liabilities')}</td></tr>
                                {rows(bs.liabilities, previous.balanceSheet.liabilities, 'bs')}
                                {total(t('yearend.total_liabilities'), bs.total_liabilities, previous.balanceSheet.total_liabilities)}
                            </tbody>
                        </table>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader><CardTitle>{t('yearend.income_statement')}</CardTitle></CardHeader>
                    <CardContent className="p-0">
                        <table className="w-full text-sm">
                            {header}
                            <tbody>
                                {rows(is.lines, previous.incomeStatement.lines, 'is')}
                                {total(t('yearend.income'), is.income, previous.incomeStatement.income)}
                                {total(t('yearend.expenses'), is.expenses, previous.incomeStatement.expenses)}
                                {total(t('yearend.profit'), is.profit, previous.incomeStatement.profit)}
                                <tr className="border-b"><td className="px-4 py-1.5">{t('yearend.profit_tax')}</td><td className="px-4 text-right">{n(finalTax)}</td><td /></tr>
                                <tr className={cn('font-bold', is.profit - finalTax >= 0 ? 'bg-green-50' : 'bg-red-50')}><td className="px-4 py-2">{t('yearend.result')}</td><td className="px-4 text-right">{n(is.profit - finalTax)}</td><td /></tr>
                            </tbody>
                        </table>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

import { Fragment } from 'react';
import { Head, Link } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import PeriodFilter from '@/Components/Accounting/PeriodFilter';
import { Card, CardContent } from '@/Components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatNumber } from '@/lib/utils';
import { AlertTriangle, CheckCircle2 } from 'lucide-react';
import ExportButtons from '@/Components/Accounting/ExportButtons';

type Sums = { opening_debit: number; opening_credit: number; debit: number; credit: number; total_debit: number; total_credit: number; saldo_debit: number; saldo_credit: number };
interface Acc extends Sums { code: string; name: string; class: number }
interface Props {
    filters: { from: string; to: string };
    accounts: Acc[];
    classes: (Sums & { class: number; name: string })[];
    totals: Sums;
}

const COLS: (keyof Sums)[] = ['opening_debit', 'opening_credit', 'debit', 'credit', 'total_debit', 'total_credit', 'saldo_debit', 'saldo_credit'];

export default function TrialBalance({ filters, accounts, classes, totals }: Props) {
    const { t } = useTranslation();
    const diff = totals.total_debit - totals.total_credit;
    const n = (v: number) => (v ? formatNumber(v, 2) : '');

    return (
        <AppLayout>
            <Head title={t('books.trial_title')} />
            <h1 className="text-2xl font-bold text-gray-900">{t('books.trial_title')}</h1>
            <p className="mb-4 mt-1 text-sm text-gray-500">{t('books.trial_hint')}</p>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-3">
                    <PeriodFilter url="/accounting/trial-balance" from={filters.from} to={filters.to} />
                    <ExportButtons report="trial-balance" params={{ from: filters.from, to: filters.to }} />
                </div>
                {Math.abs(diff) < 0.01 ? (
                    <span className="flex items-center gap-1.5 text-sm text-green-700"><CheckCircle2 className="h-4 w-4" />{t('books.trial_ok')}</span>
                ) : (
                    <span className="flex items-center gap-1.5 text-sm font-medium text-red-600"><AlertTriangle className="h-4 w-4" />{t('books.trial_not_ok', { diff: formatNumber(diff, 2) })}</span>
                )}
            </div>
            <Card>
                <CardContent className="overflow-x-auto p-0">
                    <table className="w-full text-xs">
                        <thead>
                            <tr className="border-b bg-gray-50 text-gray-600">
                                <th rowSpan={2} className="px-3 py-2 text-left">{t('books.account')}</th>
                                <th colSpan={2} className="px-2 py-1 text-center">{t('books.opening_turnover')}</th>
                                <th colSpan={2} className="px-2 py-1 text-center">{t('books.period_turnover')}</th>
                                <th colSpan={2} className="px-2 py-1 text-center">{t('books.cumulative')}</th>
                                <th colSpan={2} className="px-2 py-1 text-center">{t('books.saldo')}</th>
                            </tr>
                            <tr className="border-b bg-gray-50 text-gray-500">
                                {COLS.map((c, i) => <th key={c} className="px-2 py-1 text-right font-normal">{i % 2 === 0 ? t('books.debit') : t('books.credit')}</th>)}
                            </tr>
                        </thead>
                        <tbody>
                            {classes.map((cl) => (
                                <Fragment key={cl.class}>
                                    {accounts.filter((a) => a.class === cl.class).map((a) => (
                                        <tr key={a.code} className="border-b hover:bg-gray-50">
                                            <td className="px-3 py-1">
                                                <Link href={`/accounting/ledger?account=${a.code}&from=${filters.from}&to=${filters.to}`} className="font-mono text-blue-600 hover:underline">{a.code}</Link>
                                                <span className="ml-2 text-gray-600">{a.name}</span>
                                            </td>
                                            {COLS.map((c) => <td key={c} className="px-2 py-1 text-right whitespace-nowrap">{n(a[c])}</td>)}
                                        </tr>
                                    ))}
                                    <tr className="border-b bg-blue-50/50 font-semibold">
                                        <td className="px-3 py-1">{t('books.class')} {cl.class} — {cl.name}</td>
                                        {COLS.map((c) => <td key={c} className="px-2 py-1 text-right whitespace-nowrap">{n(cl[c])}</td>)}
                                    </tr>
                                </Fragment>
                            ))}
                            <tr className={cn('font-bold', Math.abs(diff) < 0.01 ? 'bg-green-50' : 'bg-red-50')}>
                                <td className="px-3 py-2">{t('books.total')}</td>
                                {COLS.map((c) => <td key={c} className="px-2 py-2 text-right whitespace-nowrap">{formatNumber(totals[c], 2)}</td>)}
                            </tr>
                        </tbody>
                    </table>
                </CardContent>
            </Card>
        </AppLayout>
    );
}

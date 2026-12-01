import { useState } from 'react';
import ObligationsCard, { type Obligation } from '@/Components/Accounting/ObligationsCard';
import OnboardingCard, { type OnboardingStep } from '@/Components/OnboardingCard';
import type { VatThreshold } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import Panel from '@/Components/Dashboard/Panel';
import MonthlyBars, { BarLegend } from '@/Components/Dashboard/MonthlyBars';
import { useTranslation } from '@/hooks/use-translation';
import { useSubscription } from '@/hooks/use-subscription';
import { cn, formatNumber, formatDate } from '@/lib/utils';
import { ChevronRight, FileText, Receipt, Wallet } from 'lucide-react';
import type { Invoice } from '@/types';
import { DateInput } from '@/Components/ui/date-input';

interface MonthlyData {
    month: string;
    revenue: number;
    expenses: number;
}

interface StatusDistribution {
    paid: number;
    pending: number;
    overdue: number;
}

interface DashboardProps {
    obligations?: Obligation[];
    vatThreshold?: VatThreshold | null;
    totalInvoices: number;
    paidInvoices: number;
    pendingInvoices: number;
    overdueInvoices: number;
    totalRevenue: number;
    totalExpenses: number;
    pendingAmount: number;
    overdueAmount: number;
    totalClients: number;
    monthlyData: MonthlyData[];
    recentInvoices: (Invoice & { converted_total?: number })[];
    statusDistribution: StatusDistribution;
    displayCurrency: string;
    from: string;
    to: string;
}

const statusBadgeVariants: Record<string, 'success' | 'info' | 'gray' | 'destructive' | 'warning'> = {
    paid: 'success',
    sent: 'info',
    draft: 'gray',
    overdue: 'destructive',
    cancelled: 'gray',
};

/** Small trend line of the period's months (no axes) — gives a KPI its shape at a glance */
function Sparkline({ values, stroke, fill }: { values: number[]; stroke: string; fill: string }) {
    if (values.length < 2) return null;
    const max = Math.max(...values, 1);
    const pts = values.map((v, i) => [(i / (values.length - 1)) * 100, 30 - (v / max) * 26] as const);
    const line = pts.map(([x, y], i) => `${i ? 'L' : 'M'}${x.toFixed(2)},${y.toFixed(2)}`).join(' ');
    return (
        <svg viewBox="0 0 100 32" preserveAspectRatio="none" className="h-10 w-full" aria-hidden>
            <path d={`${line} L100,32 L0,32 Z`} className={fill} />
            <path d={line} fill="none" className={stroke} strokeWidth="1.5" vectorEffect="non-scaling-stroke" strokeLinejoin="round" />
        </svg>
    );
}

export default function Dashboard({
    totalInvoices,
    totalRevenue,
    totalExpenses,
    totalClients,
    monthlyData,
    recentInvoices,
    statusDistribution,
    displayCurrency,
    from,
    to,
    obligations = [],
    vatThreshold = null,
    onboarding = null,
}: DashboardProps & { onboarding?: OnboardingStep[] | null }) {
    const { t } = useTranslation();
    const { hasBusiness } = useSubscription();
    const [fromDate, setFromDate] = useState(from);
    const [toDate, setToDate] = useState(to);

    const profit = totalRevenue - totalExpenses;
    const successRate = totalInvoices > 0 ? Math.round((statusDistribution.paid / totalInvoices) * 100) : 0;
    const share = (n: number) => (totalInvoices > 0 ? (n / totalInvoices) * 100 : 0);

    const applyFilter = () => {
        router.get('/dashboard', { from: fromDate, to: toDate }, { preserveState: true });
    };

    const chartSeries = [
        { label: t('dashboard.revenue'), color: 'bg-blue-600' },
        { label: t('dashboard.expenses_label'), color: 'bg-gray-300' },
    ];
    const margin = totalRevenue > 0 ? Math.round((profit / totalRevenue) * 100) : null;
    const flowMax = Math.max(totalRevenue, totalExpenses, 1);

    const statuses = [
        { key: 'paid', label: t('dashboard.paid_invoices'), count: statusDistribution.paid, bar: 'bg-emerald-500' },
        { key: 'pending', label: t('dashboard.pending_invoices'), count: statusDistribution.pending, bar: 'bg-amber-400' },
        { key: 'overdue', label: t('dashboard.overdue_invoices'), count: statusDistribution.overdue, bar: 'bg-red-500' },
    ];

    return (
        <AppLayout>
            <Head title={t('dashboard.title')} />

            <div className="space-y-6">
                {/* Наслов и период */}
                <div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight text-gray-900">{t('dashboard.title')}</h1>
                        <p className="mt-1 text-sm text-gray-500">{t('dashboard.subtitle')}</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="flex items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-2 py-1">
                            <span className="text-xs text-gray-500">{t('dashboard.from')}</span>
                            <DateInput wrapperClassName="w-[140px]" value={fromDate} onChange={(e) => setFromDate(e.target.value)} className="h-7 w-[132px] border-0 px-1 text-sm shadow-none focus-visible:ring-0 focus-visible:ring-offset-0" />
                            <span className="text-xs text-gray-500">{t('dashboard.to')}</span>
                            <DateInput wrapperClassName="w-[140px]" value={toDate} onChange={(e) => setToDate(e.target.value)} className="h-7 w-[132px] border-0 px-1 text-sm shadow-none focus-visible:ring-0 focus-visible:ring-offset-0" />
                        </div>
                        <Button size="sm" className="h-9" onClick={applyFilter}>{t('dashboard.apply')}</Button>
                    </div>
                </div>

                {onboarding && onboarding.some((s) => !s.done) && <OnboardingCard steps={onboarding} />}

                <ObligationsCard obligations={obligations} vatThreshold={vatThreshold} />

                {/* Клучни бројки — резултатот е единствената истакната картичка */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div className="rounded-xl bg-slate-900 p-5 text-white shadow-sm">
                        <div className="flex items-center justify-between">
                            <p className="text-sm text-slate-300">{t('dashboard.profit')}</p>
                            {margin !== null && (
                                <span className={cn('rounded-md px-1.5 py-0.5 text-xs font-medium tabular-nums', profit < 0 ? 'bg-red-500/15 text-red-300' : 'bg-emerald-500/15 text-emerald-300')}>
                                    {t('dashboard.margin')} {margin}%
                                </span>
                            )}
                        </div>
                        <p className={cn('mt-2 text-3xl font-semibold tabular-nums tracking-tight', profit < 0 && 'text-red-300')}>
                            {formatNumber(profit, 0)}<span className="ml-1.5 text-base font-normal text-slate-400">{displayCurrency}</span>
                        </p>
                        <div className="mt-4 space-y-2 text-xs">
                            {[
                                { label: t('dashboard.revenue'), value: totalRevenue, bar: 'bg-blue-400' },
                                { label: t('dashboard.expenses_label'), value: totalExpenses, bar: 'bg-slate-500' },
                            ].map((r) => (
                                <div key={r.label}>
                                    <div className="flex justify-between text-slate-400">
                                        <span>{r.label}</span>
                                        <span className="tabular-nums text-slate-200">{formatNumber(r.value, 0)}</span>
                                    </div>
                                    <div className="mt-1 h-1 rounded-full bg-white/10">
                                        <div className={cn('h-1 rounded-full', r.bar)} style={{ width: `${(r.value / flowMax) * 100}%` }} />
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className="flex flex-col rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                        <div className="flex items-center gap-2 text-sm text-gray-600">
                            <span className="flex h-7 w-7 items-center justify-center rounded-md bg-blue-50 text-blue-600"><Wallet className="h-4 w-4" /></span>
                            {t('dashboard.collected')}
                        </div>
                        <p className="mt-3 text-2xl font-semibold tabular-nums tracking-tight text-gray-900">
                            {formatNumber(totalRevenue, 0)}<span className="ml-1.5 text-sm font-normal text-gray-400">{displayCurrency}</span>
                        </p>
                        <p className="text-xs text-gray-500">{t(hasBusiness ? 'dashboard.invoices_and_shopify' : 'navigation.invoices')}</p>
                        <div className="mt-auto pt-3"><Sparkline values={monthlyData.map((m) => m.revenue)} stroke="stroke-blue-600" fill="fill-blue-50" /></div>
                    </div>

                    <div className="flex flex-col rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                        <div className="flex items-center gap-2 text-sm text-gray-600">
                            <span className="flex h-7 w-7 items-center justify-center rounded-md bg-gray-100 text-gray-600"><Receipt className="h-4 w-4" /></span>
                            {t('dashboard.total_expenses')}
                        </div>
                        <p className="mt-3 text-2xl font-semibold tabular-nums tracking-tight text-gray-900">
                            {formatNumber(totalExpenses, 0)}<span className="ml-1.5 text-sm font-normal text-gray-400">{displayCurrency}</span>
                        </p>
                        <p className="text-xs text-gray-500">{t('dashboard.expenses_note')}</p>
                        <div className="mt-auto pt-3"><Sparkline values={monthlyData.map((m) => m.expenses)} stroke="stroke-gray-500" fill="fill-gray-100" /></div>
                    </div>

                    <Link href="/invoices" className="group flex flex-col rounded-xl border border-gray-200 bg-white p-5 shadow-sm transition-colors hover:border-gray-300">
                        <div className="flex items-center gap-2 text-sm text-gray-600">
                            <span className="flex h-7 w-7 items-center justify-center rounded-md bg-gray-100 text-gray-600"><FileText className="h-4 w-4" /></span>
                            {t('dashboard.total_invoices')}
                            <ChevronRight className="ml-auto h-4 w-4 text-gray-300 group-hover:text-gray-500" />
                        </div>
                        <p className="mt-3 text-2xl font-semibold tabular-nums tracking-tight text-gray-900">{totalInvoices}</p>
                        <p className="text-xs text-gray-500">{totalClients} {t('dashboard.clients')}</p>
                        <div className="mt-auto pt-3">
                            <div className="flex h-1.5 overflow-hidden rounded-full bg-gray-100">
                                {statuses.map((st) => <div key={st.key} className={st.bar} style={{ width: `${share(st.count)}%` }} />)}
                            </div>
                            <div className="mt-2 flex gap-3 text-xs text-gray-500">
                                {statuses.map((st) => (
                                    <span key={st.key} className="flex items-center gap-1"><span className={cn('h-1.5 w-1.5 rounded-full', st.bar)} />{st.count}</span>
                                ))}
                            </div>
                        </div>
                    </Link>
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    {/* Приходи и трошоци по месец */}
                    <Panel
                        className="lg:col-span-2"
                        title={t('dashboard.monthly_overview')}
                        subtitle={t('dashboard.revenue_and_expenses')}
                        action={<BarLegend series={chartSeries} />}
                    >
                        <MonthlyBars rows={monthlyData.map((m) => ({ label: m.month, values: [m.revenue, m.expenses] }))} series={chartSeries} unit={displayCurrency} emptyText={t('dashboard.no_invoices')} />
                    </Panel>

                    {/* Статус на фактури */}
                    <Panel title={t('dashboard.invoice_status')} subtitle={t('dashboard.status_distribution')}>
                        <div className="px-5 py-5">
                            <div className="flex h-2 overflow-hidden rounded-full bg-gray-100">
                                {statuses.map((s) => <div key={s.key} className={s.bar} style={{ width: `${share(s.count)}%` }} />)}
                            </div>
                            <ul className="mt-5 divide-y divide-gray-100">
                                {statuses.map((s) => (
                                    <li key={s.key} className="flex items-center gap-3 py-2.5 text-sm">
                                        <span className={cn('h-2 w-2 shrink-0 rounded-full', s.bar)} />
                                        <span className="flex-1 text-gray-700">{s.label}</span>
                                        <span className="w-10 text-right text-xs tabular-nums text-gray-400">{Math.round(share(s.count))}%</span>
                                        <span className="w-8 text-right font-semibold tabular-nums text-gray-900">{s.count}</span>
                                    </li>
                                ))}
                            </ul>
                            <div className="mt-3 flex items-center justify-between rounded-lg bg-gray-50 px-3 py-2.5 text-sm">
                                <span className="text-gray-600">{t('dashboard.collection_rate')}</span>
                                <span className="font-semibold tabular-nums text-gray-900">{successRate}%</span>
                            </div>
                        </div>
                    </Panel>
                </div>

                {/* Последни фактури */}
                <Panel
                    title={t('dashboard.recent_invoices')}
                    subtitle={t('dashboard.recent_invoices_subtitle')}
                    action={
                        <Link href="/invoices" className="flex shrink-0 items-center gap-1 text-sm font-medium text-blue-600 hover:text-blue-700">
                            {t('dashboard.view_all')}<ChevronRight className="h-4 w-4" />
                        </Link>
                    }
                >
                    {recentInvoices.length === 0 ? (
                        <div className="flex flex-col items-center px-6 py-10 text-center">
                            <FileText className="h-6 w-6 text-gray-300" />
                            <p className="mt-2 text-sm text-gray-500">{t('dashboard.no_invoices')}</p>
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b border-gray-100 bg-gray-50/60 text-left text-xs text-gray-500">
                                        <th className="px-5 py-2.5 font-medium">{t('dashboard.invoice')}</th>
                                        <th className="px-3 py-2.5 font-medium">{t('dashboard.client')}</th>
                                        <th className="hidden px-3 py-2.5 font-medium md:table-cell">{t('dashboard.date')}</th>
                                        <th className="px-3 py-2.5 text-right font-medium">{t('dashboard.amount')}</th>
                                        <th className="px-5 py-2.5 text-right font-medium">{t('dashboard.status')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-100">
                                    {recentInvoices.map((invoice) => (
                                        <tr key={invoice.id} className="cursor-pointer hover:bg-gray-50" onClick={() => router.visit(`/invoices/${invoice.id}`)}>
                                            <td className="whitespace-nowrap px-5 py-3">
                                                <Link href={`/invoices/${invoice.id}`} className="font-medium text-gray-900 hover:text-blue-600" onClick={(e) => e.stopPropagation()}>
                                                    {invoice.invoice_number}
                                                </Link>
                                            </td>
                                            <td className="max-w-[220px] px-3 py-3">
                                                <p className="truncate text-gray-900">{invoice.client?.company || invoice.client?.name}</p>
                                                {invoice.client?.company && invoice.client?.name && <p className="truncate text-xs text-gray-500">{invoice.client.name}</p>}
                                            </td>
                                            <td className="hidden whitespace-nowrap px-3 py-3 md:table-cell">
                                                <p className="text-gray-900">{formatDate(invoice.issue_date)}</p>
                                                <p className="text-xs text-gray-500">{t('dashboard.due')}: {formatDate(invoice.due_date)}</p>
                                            </td>
                                            <td className="whitespace-nowrap px-3 py-3 text-right font-medium tabular-nums text-gray-900">
                                                {formatNumber(invoice.converted_total ?? invoice.total, 2)} <span className="text-xs font-normal text-gray-400">{displayCurrency}</span>
                                            </td>
                                            <td className="whitespace-nowrap px-5 py-3 text-right">
                                                <Badge variant={statusBadgeVariants[invoice.status] || 'gray'}>{t(`dashboard.status_${invoice.status}`)}</Badge>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Panel>
            </div>
        </AppLayout>
    );
}

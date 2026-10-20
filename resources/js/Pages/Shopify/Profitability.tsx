import { useState, useMemo } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import StatCard from '@/Components/StatCard';
import Panel from '@/Components/Dashboard/Panel';
import MonthlyBars, { BarLegend } from '@/Components/Dashboard/MonthlyBars';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatNumber } from '@/lib/utils';
import { AlertTriangle, ArrowDown, ArrowUp, ArrowUpDown, ChevronLeft, ChevronRight, Package } from 'lucide-react';

interface ArticleData {
    name: string;
    mapped: boolean;
    qty_sold: number;
    revenue: number;
}

interface CustomerData {
    name: string;
    email: string | null;
    orders: number;
    total: number;
    items: number;
}

interface Props {
    articles: ArticleData[];
    customers: CustomerData[];
    totalRevenue: number;
    totalOrders: number;
    totalItems: number;
    avgOrderValue: number;
    monthly: { month: string; revenue: number; orders: number }[];
    repeatCustomers: number;
    displayCurrency: string;
    from: string;
    to: string;
}

type ArticleSortKey = 'name' | 'qty_sold' | 'revenue';
type CustomerSortKey = 'name' | 'orders' | 'total' | 'items';

export default function Profitability({
    articles,
    customers,
    totalRevenue,
    totalOrders,
    totalItems,
    avgOrderValue,
    monthly = [],
    repeatCustomers = 0,
    displayCurrency,
    from,
    to,
}: Props) {
    const { t } = useTranslation();
    const [fromDate, setFromDate] = useState(from);
    const [toDate, setToDate] = useState(to);
    const [articleSortKey, setArticleSortKey] = useState<ArticleSortKey>('revenue');
    const [articleSortDir, setArticleSortDir] = useState<'asc' | 'desc'>('desc');
    const [customerSortKey, setCustomerSortKey] = useState<CustomerSortKey>('total');
    const [customerSortDir, setCustomerSortDir] = useState<'asc' | 'desc'>('desc');
    const [articlePage, setArticlePage] = useState(1);
    const [customerPage, setCustomerPage] = useState(1);
    const perPage = 10;

    const applyFilter = () => {
        router.get('/shopify/profitability', { from: fromDate, to: toDate }, { preserveState: true });
    };

    const handleArticleSort = (key: ArticleSortKey) => {
        if (articleSortKey === key) {
            setArticleSortDir(articleSortDir === 'asc' ? 'desc' : 'asc');
        } else {
            setArticleSortKey(key);
            setArticleSortDir('desc');
        }
        setArticlePage(1);
    };

    const handleCustomerSort = (key: CustomerSortKey) => {
        if (customerSortKey === key) {
            setCustomerSortDir(customerSortDir === 'asc' ? 'desc' : 'asc');
        } else {
            setCustomerSortKey(key);
            setCustomerSortDir('desc');
        }
        setCustomerPage(1);
    };

    const sortedArticles = useMemo(() => {
        return [...articles].sort((a, b) => {
            const aVal = a[articleSortKey] ?? -Infinity;
            const bVal = b[articleSortKey] ?? -Infinity;
            if (typeof aVal === 'string' && typeof bVal === 'string') {
                return articleSortDir === 'asc' ? aVal.localeCompare(bVal) : bVal.localeCompare(aVal);
            }
            return articleSortDir === 'asc' ? (aVal as number) - (bVal as number) : (bVal as number) - (aVal as number);
        });
    }, [articles, articleSortKey, articleSortDir]);

    const sortedCustomers = useMemo(() => {
        return [...customers].sort((a, b) => {
            const aVal = a[customerSortKey] ?? -Infinity;
            const bVal = b[customerSortKey] ?? -Infinity;
            if (typeof aVal === 'string' && typeof bVal === 'string') {
                return customerSortDir === 'asc' ? aVal.localeCompare(bVal) : bVal.localeCompare(aVal);
            }
            return customerSortDir === 'asc' ? (aVal as number) - (bVal as number) : (bVal as number) - (aVal as number);
        });
    }, [customers, customerSortKey, customerSortDir]);

    const articleTotalPages = Math.ceil(sortedArticles.length / perPage);
    const paginatedArticles = sortedArticles.slice((articlePage - 1) * perPage, articlePage * perPage);

    const customerTotalPages = Math.ceil(sortedCustomers.length / perPage);
    const paginatedCustomers = sortedCustomers.slice((customerPage - 1) * perPage, customerPage * perPage);

    const unmapped = articles.filter((a) => !a.mapped).length;
    const maxRevenue = Math.max(1, ...articles.map((a) => a.revenue));
    const chartSeries = [{ label: t('shopify.revenue'), color: 'bg-blue-600' }];
    const bestMonth = monthly.reduce<(typeof monthly)[number] | null>((b, m) => (!b || m.revenue > b.revenue ? m : b), null);

    const sortHead = (label: string, active: boolean, dir: 'asc' | 'desc', onClick: () => void, right = false) => (
        <th className={cn('px-3 py-2.5 font-medium first:pl-5 last:pr-5', right ? 'text-right' : 'text-left')}>
            <button type="button" onClick={onClick} className={cn('inline-flex items-center gap-1 hover:text-gray-800', active && 'text-gray-900')}>
                {label}
                {active ? (dir === 'asc' ? <ArrowUp className="h-3 w-3" /> : <ArrowDown className="h-3 w-3" />) : <ArrowUpDown className="h-3 w-3 text-gray-300" />}
            </button>
        </th>
    );

    const pager = (page: number, pages: number, total: number, onChange: (p: number) => void) => pages > 1 && (
        <div className="flex items-center justify-between border-t border-gray-100 px-5 py-3 text-xs text-gray-500">
            <span className="tabular-nums">{(page - 1) * perPage + 1}–{Math.min(page * perPage, total)} {t('general.of')} {total}</span>
            <div className="flex gap-1">
                <Button type="button" variant="outline" size="icon" className="h-8 w-8" disabled={page <= 1} onClick={() => onChange(page - 1)}><ChevronLeft className="h-4 w-4" /></Button>
                <Button type="button" variant="outline" size="icon" className="h-8 w-8" disabled={page >= pages} onClick={() => onChange(page + 1)}><ChevronRight className="h-4 w-4" /></Button>
            </div>
        </div>
    );

    return (
        <AppLayout>
            <Head title={t('shopify.profitability_title')} />

            <div className="space-y-6">
                <div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight text-gray-900">{t('shopify.profitability_title')}</h1>
                        <p className="mt-1 text-sm text-gray-500">{t('shopify.profitability_subtitle')}</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="flex items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-2 py-1">
                            <span className="text-xs text-gray-500">{t('profitability.from')}</span>
                            <Input type="date" value={fromDate} onChange={(e) => setFromDate(e.target.value)} className="h-7 w-[132px] border-0 px-1 text-sm shadow-none focus-visible:ring-0 focus-visible:ring-offset-0" />
                            <span className="text-xs text-gray-500">{t('profitability.to')}</span>
                            <Input type="date" value={toDate} onChange={(e) => setToDate(e.target.value)} className="h-7 w-[132px] border-0 px-1 text-sm shadow-none focus-visible:ring-0 focus-visible:ring-offset-0" />
                        </div>
                        <Button size="sm" className="h-9" onClick={applyFilter}>{t('profitability.apply')}</Button>
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div className="rounded-xl bg-slate-900 p-5 text-white shadow-sm">
                        <p className="text-sm text-slate-300">{t('shopify.total_sales')}</p>
                        <p className="mt-2 text-3xl font-semibold tabular-nums tracking-tight">
                            {formatNumber(totalRevenue, 0)}<span className="ml-1.5 text-base font-normal text-slate-400">{displayCurrency}</span>
                        </p>
                        {bestMonth && bestMonth.revenue > 0 && (
                            <p className="mt-1 text-xs text-slate-400">{t('shopify.best_month')}: <span className="text-slate-200">{bestMonth.month}</span> · {formatNumber(bestMonth.revenue, 0)}</p>
                        )}
                    </div>
                    <StatCard label={t('shopify.total_orders_count')} value={formatNumber(totalOrders, 0)}
                        note={`${t('shopify.unique_customers')}: ${formatNumber(customers.length, 0)} · ${t('shopify.repeat_customers')}: ${repeatCustomers}`} />
                    <StatCard label={t('shopify.total_items_sold')} value={formatNumber(totalItems, 0)} note={`${t('shopify.products')}: ${articles.length}`} />
                    <StatCard label={t('shopify.avg_order_value')} value={formatNumber(avgOrderValue, 0)} unit={displayCurrency}
                        note={totalOrders > 0 ? `${formatNumber(totalItems / totalOrders, 1)} ${t('shopify.items_per_order')}` : undefined} />
                </div>

                {totalOrders === 0 ? (
                    <div className="flex flex-col items-center rounded-xl border border-gray-200 bg-white px-6 py-16 text-center shadow-sm">
                        <Package className="h-8 w-8 text-gray-300" />
                        <h3 className="mt-3 text-sm font-medium text-gray-900">{t('shopify.no_sales_data')}</h3>
                        <p className="mt-1 text-sm text-gray-500">{t('shopify.no_sales_data_description')}</p>
                    </div>
                ) : (
                    <>
                        <Panel title={t('shopify.sales_by_month')} subtitle={t('shopify.sales_by_month_hint')} action={<BarLegend series={chartSeries} />}>
                            <MonthlyBars rows={monthly.map((m) => ({ label: m.month, values: [m.revenue] }))} series={chartSeries} unit={displayCurrency} emptyText={t('shopify.no_sales_data')} />
                        </Panel>

                        {unmapped > 0 && (
                            <div className="flex flex-col gap-2 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 sm:flex-row sm:items-center sm:justify-between">
                                <span className="flex items-start gap-2"><AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />{t('shopify.unmapped_warning', { count: String(unmapped) })}</span>
                                <Link href="/settings/shopify" className="shrink-0 font-medium underline">{t('shopify.map_products')}</Link>
                            </div>
                        )}

                        <div className="grid grid-cols-1 gap-6 xl:grid-cols-2">
                            <Panel title={t('shopify.sales_by_article')}>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b border-gray-100 bg-gray-50/60 text-xs text-gray-500">
                                                {sortHead(t('shopify.product'), articleSortKey === 'name', articleSortDir, () => handleArticleSort('name'))}
                                                {sortHead(t('shopify.qty'), articleSortKey === 'qty_sold', articleSortDir, () => handleArticleSort('qty_sold'), true)}
                                                {sortHead(t('shopify.revenue'), articleSortKey === 'revenue', articleSortDir, () => handleArticleSort('revenue'), true)}
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-gray-100">
                                            {paginatedArticles.map((a, i) => (
                                                <tr key={i} className="hover:bg-gray-50">
                                                    <td className="max-w-[260px] py-2.5 pl-5 pr-3">
                                                        <p className="flex items-center gap-2">
                                                            <span className="truncate font-medium text-gray-900">{a.name}</span>
                                                            {!a.mapped && <span className="shrink-0 rounded border border-amber-200 bg-amber-50 px-1 text-[10px] font-medium text-amber-700">{t('shopify.unmapped')}</span>}
                                                        </p>
                                                        <div className="mt-1.5 h-1 rounded-full bg-gray-100"><div className="h-1 rounded-full bg-blue-600" style={{ width: `${(a.revenue / maxRevenue) * 100}%` }} /></div>
                                                    </td>
                                                    <td className="whitespace-nowrap px-3 py-2.5 text-right tabular-nums text-gray-600">{formatNumber(a.qty_sold, 0)}</td>
                                                    <td className="whitespace-nowrap py-2.5 pl-3 pr-5 text-right font-medium tabular-nums text-gray-900">
                                                        {formatNumber(a.revenue, 0)}
                                                        <span className="block text-xs font-normal text-gray-400">{totalRevenue > 0 ? formatNumber((a.revenue / totalRevenue) * 100, 1) : 0}%</span>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                {pager(articlePage, articleTotalPages, sortedArticles.length, setArticlePage)}
                            </Panel>

                            <Panel title={t('shopify.stats_by_customer')}>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b border-gray-100 bg-gray-50/60 text-xs text-gray-500">
                                                {sortHead(t('shopify.customer'), customerSortKey === 'name', customerSortDir, () => handleCustomerSort('name'))}
                                                {sortHead(t('shopify.orders_count'), customerSortKey === 'orders', customerSortDir, () => handleCustomerSort('orders'), true)}
                                                {sortHead(t('shopify.items_count'), customerSortKey === 'items', customerSortDir, () => handleCustomerSort('items'), true)}
                                                {sortHead(t('shopify.total'), customerSortKey === 'total', customerSortDir, () => handleCustomerSort('total'), true)}
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-gray-100">
                                            {paginatedCustomers.map((c, i) => (
                                                <tr key={i} className="hover:bg-gray-50">
                                                    <td className="max-w-[240px] py-2.5 pl-5 pr-3">
                                                        <p className="truncate font-medium text-gray-900">{c.name}</p>
                                                        {c.email && c.email !== c.name && <p className="truncate text-xs text-gray-500">{c.email}</p>}
                                                    </td>
                                                    <td className="whitespace-nowrap px-3 py-2.5 text-right tabular-nums text-gray-600">
                                                        {c.orders}
                                                        {c.orders > 1 && <span className="ml-1.5 rounded bg-gray-100 px-1 text-[10px] text-gray-600">{t('shopify.repeat')}</span>}
                                                    </td>
                                                    <td className="whitespace-nowrap px-3 py-2.5 text-right tabular-nums text-gray-600">{formatNumber(c.items, 0)}</td>
                                                    <td className="whitespace-nowrap py-2.5 pl-3 pr-5 text-right font-medium tabular-nums text-gray-900">{formatNumber(c.total, 0)}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                {pager(customerPage, customerTotalPages, sortedCustomers.length, setCustomerPage)}
                            </Panel>
                        </div>
                    </>
                )}
            </div>
        </AppLayout>
    );
}

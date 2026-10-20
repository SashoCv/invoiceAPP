import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import Panel from '@/Components/Dashboard/Panel';
import MonthlyBars, { BarLegend } from '@/Components/Dashboard/MonthlyBars';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import Pagination from '@/Components/Pagination';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatNumber, formatDate } from '@/lib/utils';
import type { PaginatedData } from '@/types';
import { Package, AlertTriangle, CheckCircle, ChevronRight, ClipboardList, Plus, type LucideIcon } from 'lucide-react';

interface Article {
    id: number;
    name: string;
    unit: string;
    stock_quantity: number;
    price: number;
    stock_value?: number;
    low_stock_threshold: number;
    stock_status: string;
}

interface Movement {
    id: number;
    type: string;
    quantity: number;
    quantity_before: number;
    quantity_after: number;
    notes: string | null;
    created_at: string;
    article: { id: number; name: string } | null;
    reference_type: string | null;
    reference_id: number | null;
    invoice_number?: string;
    invoice_id?: number;
}

interface MonthlyMovement {
    month: string;
    receipts: number;
    issues: number;
}

interface StockDistribution {
    in_stock: number;
    low_stock: number;
    out_of_stock: number;
}

interface Props {
    totalItems: number;
    totalStockValue: number;
    totalReceiptsValue: number;
    lowStockCount: number;
    outOfStockCount: number;
    stockDistribution: StockDistribution;
    topItemsByValue: Article[];
    lowStockItems: Article[];
    recentMovements: PaginatedData<Movement>;
    monthlyMovements: MonthlyMovement[];
}

/** Signed change from the before/after balances (some older issues were stored with a positive quantity) */
const delta = (m: { quantity: number; quantity_before: number; quantity_after: number }) => Number(m.quantity_after) - Number(m.quantity_before);

export default function WarehouseDashboard({
    totalItems,
    totalStockValue,
    totalReceiptsValue,
    lowStockCount,
    outOfStockCount,
    stockDistribution,
    topItemsByValue,
    lowStockItems,
    recentMovements,
    monthlyMovements,
}: Props) {
    const { t } = useTranslation();

    const share = (n: number) => (totalItems > 0 ? (n / totalItems) * 100 : 0);
    const attention = lowStockCount + outOfStockCount;
    const stockLevels = [
        { key: 'in_stock', label: t('inventory.in_stock'), count: stockDistribution.in_stock, bar: 'bg-emerald-400' },
        { key: 'low_stock', label: t('inventory.low_stock'), count: stockDistribution.low_stock, bar: 'bg-amber-400' },
        { key: 'out_of_stock', label: t('inventory.out_of_stock'), count: stockDistribution.out_of_stock, bar: 'bg-red-400' },
    ];
    const chartSeries = [
        { label: t('inventory.dashboard_receipts'), color: 'bg-blue-600' },
        { label: t('inventory.dashboard_issues'), color: 'bg-gray-300' },
    ];

    return (
        <AppLayout>
            <Head title={t('inventory.dashboard_title')} />

            <div className="space-y-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight text-gray-900">{t('inventory.dashboard_title')}</h1>
                        <p className="mt-1 text-sm text-gray-500">{t('inventory.dashboard_subtitle')}</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="outline" asChild><Link href="/goods-issues/create">{t('inventory.new_goods_issue')}</Link></Button>
                        <Button asChild><Link href="/goods-receipts/create" className="flex items-center gap-1.5"><Plus className="h-4 w-4" />{t('inventory.new_goods_receipt')}</Link></Button>
                    </div>
                </div>

                {/* Клучни бројки — вредноста на залихата е истакната */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div className="rounded-xl bg-slate-900 p-5 text-white shadow-sm">
                        <p className="text-sm text-slate-300">{t('inventory.dashboard_stock_value')}</p>
                        <p className="mt-2 text-3xl font-semibold tabular-nums tracking-tight">
                            {formatNumber(totalStockValue, 0)}<span className="ml-1.5 text-base font-normal text-slate-400">MKD</span>
                        </p>
                        <p className="text-xs text-slate-400">{t('inventory.dashboard_total_value')}</p>
                        <div className="mt-4 flex h-1.5 overflow-hidden rounded-full bg-white/10">
                            {stockLevels.map((l) => <div key={l.key} className={l.bar} style={{ width: `${share(l.count)}%` }} />)}
                        </div>
                        <div className="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-slate-400">
                            {stockLevels.map((l) => (
                                <span key={l.key} className="flex items-center gap-1"><span className={cn('h-1.5 w-1.5 rounded-full', l.bar)} />{l.label} <span className="tabular-nums text-slate-200">{l.count}</span></span>
                            ))}
                        </div>
                    </div>

                    <StatTile href="/inventory" icon={Package} label={t('inventory.dashboard_total_items')} value={String(totalItems)} note={t('inventory.dashboard_tracked')} />
                    <StatTile href="/goods-receipts" icon={ClipboardList} label={t('inventory.total_receipts_value')} value={formatNumber(totalReceiptsValue, 0)} unit="MKD" note={t('inventory.total_receipts_value_desc')} />
                    <StatTile href="/inventory" icon={AlertTriangle} label={t('inventory.dashboard_needs_restock')} value={String(attention)} alert={outOfStockCount > 0}
                        note={`${lowStockCount} ${t('inventory.low_stock').toLowerCase()} · ${outOfStockCount} ${t('inventory.out_of_stock').toLowerCase()}`} />
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Panel className="lg:col-span-2" title={t('inventory.dashboard_monthly_movement')} subtitle={t('inventory.dashboard_receipts_issues')} action={<BarLegend series={chartSeries} />}>
                        <MonthlyBars rows={monthlyMovements.map((m) => ({ label: m.month, values: [m.receipts, m.issues] }))} series={chartSeries} emptyText={t('inventory.no_movements')} />
                    </Panel>

                    {/* Предупредувања за залиха */}
                    <Panel title={t('inventory.dashboard_alerts')} subtitle={t('inventory.dashboard_alerts_desc')}>
                        {lowStockItems.length === 0 ? (
                            <div className="flex flex-col items-center px-6 py-10 text-center">
                                <CheckCircle className="h-6 w-6 text-gray-300" />
                                <p className="mt-2 text-sm text-gray-500">{t('inventory.dashboard_all_stocked')}</p>
                            </div>
                        ) : (
                            <ul className="divide-y divide-gray-100">
                                {lowStockItems.map((item) => {
                                    const out = item.stock_status === 'out_of_stock';
                                    const pct = item.low_stock_threshold > 0 ? Math.min(100, (item.stock_quantity / item.low_stock_threshold) * 100) : 0;
                                    return (
                                        <li key={item.id}>
                                            <Link href={`/inventory/${item.id}`} className="block px-5 py-3 hover:bg-gray-50">
                                                <div className="flex items-baseline justify-between gap-3">
                                                    <span className="truncate text-sm font-medium text-gray-900">{item.name}</span>
                                                    <span className={cn('shrink-0 text-sm font-semibold tabular-nums', out ? 'text-red-600' : 'text-gray-900')}>
                                                        {formatNumber(item.stock_quantity, 0)} <span className="text-xs font-normal text-gray-400">/ {formatNumber(item.low_stock_threshold, 0)} {item.unit}</span>
                                                    </span>
                                                </div>
                                                <div className="mt-1.5 h-1 rounded-full bg-gray-100">
                                                    <div className={cn('h-1 rounded-full', out ? 'bg-red-500' : 'bg-amber-400')} style={{ width: `${pct}%` }} />
                                                </div>
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </Panel>
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    {/* Најголема вредност на залиха */}
                    <Panel title={t('inventory.dashboard_top_items')} subtitle={t('inventory.dashboard_top_items_desc')}>
                        {topItemsByValue.length === 0 ? (
                            <p className="px-5 py-10 text-center text-sm text-gray-500">{t('inventory.no_items')}</p>
                        ) : (
                            <ul className="divide-y divide-gray-100">
                                {topItemsByValue.map((item) => {
                                    const value = item.stock_value ?? item.stock_quantity * item.price;
                                    return (
                                        <li key={item.id}>
                                            <Link href={`/inventory/${item.id}`} className="flex items-center justify-between gap-3 px-5 py-3 hover:bg-gray-50">
                                                <div className="min-w-0">
                                                    <p className="truncate text-sm font-medium text-gray-900">{item.name}</p>
                                                    <p className="text-xs tabular-nums text-gray-500">{formatNumber(item.stock_quantity)} {item.unit} × {formatNumber(item.price, 2)}</p>
                                                </div>
                                                <span className="shrink-0 text-sm font-semibold tabular-nums text-gray-900">{formatNumber(value, 0)} <span className="text-xs font-normal text-gray-400">MKD</span></span>
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </Panel>

                    {/* Последни движења */}
                    <Panel className="lg:col-span-2" title={t('inventory.dashboard_recent_movements')} subtitle={t('inventory.dashboard_recent_movements_desc')}
                        action={<Link href="/inventory" className="flex shrink-0 items-center gap-1 text-sm font-medium text-blue-600 hover:text-blue-700">{t('dashboard.view_all')}<ChevronRight className="h-4 w-4" /></Link>}>
                        {recentMovements.data.length === 0 ? (
                            <p className="px-5 py-10 text-center text-sm text-gray-500">{t('inventory.no_movements')}</p>
                        ) : (
                            <>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b border-gray-100 bg-gray-50/60 text-left text-xs text-gray-500">
                                                <th className="px-5 py-2.5 font-medium">{t('inventory.movement_date')}</th>
                                                <th className="px-3 py-2.5 font-medium">{t('inventory.movement_item')}</th>
                                                <th className="hidden px-3 py-2.5 font-medium sm:table-cell">{t('inventory.movement_type')}</th>
                                                <th className="hidden px-3 py-2.5 font-medium md:table-cell">{t('inventory.dashboard_reference')}</th>
                                                <th className="px-3 py-2.5 text-right font-medium">{t('inventory.movement_quantity')}</th>
                                                <th className="hidden px-5 py-2.5 text-right font-medium sm:table-cell">{t('inventory.movement_after')}</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-gray-100">
                                            {recentMovements.data.map((m) => (
                                                <tr key={m.id} className="hover:bg-gray-50">
                                                    <td className="whitespace-nowrap px-5 py-2.5 text-gray-600">{formatDate(m.created_at)}</td>
                                                    <td className="max-w-[220px] truncate px-3 py-2.5 font-medium text-gray-900">
                                                        {m.article ? <Link href={`/inventory/${m.article.id}`} className="hover:text-blue-600">{m.article.name}</Link> : '-'}
                                                    </td>
                                                    <td className="hidden whitespace-nowrap px-3 py-2.5 text-gray-600 sm:table-cell">{t(`inventory.type_${m.type}`)}</td>
                                                    <td className="hidden max-w-[200px] truncate px-3 py-2.5 md:table-cell">
                                                        {m.invoice_number ? (
                                                            <Link href={`/invoices/${m.invoice_id}`} className="text-blue-600 hover:text-blue-700">{m.invoice_number}</Link>
                                                        ) : m.notes && m.type === 'shopify_deduction' ? (
                                                            <span className="text-gray-500">{m.notes}</span>
                                                        ) : <span className="text-gray-300">—</span>}
                                                    </td>
                                                    <td className={cn('whitespace-nowrap px-3 py-2.5 text-right font-medium tabular-nums', delta(m) < 0 ? 'text-red-600' : 'text-emerald-700')}>
                                                        {delta(m) > 0 ? '+' : ''}{formatNumber(delta(m), 2)}
                                                    </td>
                                                    <td className="hidden whitespace-nowrap px-5 py-2.5 text-right tabular-nums text-gray-500 sm:table-cell">{formatNumber(m.quantity_after)}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                <div className="flex flex-col gap-3 border-t border-gray-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div className="flex items-center gap-2 whitespace-nowrap text-xs text-gray-500">
                                        <span>{t('general.per_page')}</span>
                                        <Select value={String(recentMovements.per_page)} onValueChange={(v) => router.get('/warehouse', { per_page: v }, { preserveState: true, preserveScroll: true })}>
                                            <SelectTrigger className="h-8 w-[72px] text-xs"><SelectValue /></SelectTrigger>
                                            <SelectContent>{[10, 25, 50, 100].map((v) => <SelectItem key={v} value={String(v)}>{v}</SelectItem>)}</SelectContent>
                                        </Select>
                                    </div>
                                    {recentMovements.last_page > 1 && (
                                        <Pagination links={recentMovements.links} from={recentMovements.from} to={recentMovements.to} total={recentMovements.total} />
                                    )}
                                </div>
                            </>
                        )}
                    </Panel>
                </div>
            </div>
        </AppLayout>
    );
}

function StatTile({ href, icon: Icon, label, value, unit, note, alert }: {
    href: string; icon: LucideIcon; label: string; value: string; unit?: string; note?: string; alert?: boolean;
}) {
    return (
        <Link href={href} className={cn('group flex flex-col rounded-xl border bg-white p-5 shadow-sm transition-colors', alert ? 'border-red-200 hover:border-red-300' : 'border-gray-200 hover:border-gray-300')}>
            <div className={cn('flex items-center gap-2 text-sm', alert ? 'text-red-700' : 'text-gray-600')}>
                <span className={cn('flex h-7 w-7 items-center justify-center rounded-md', alert ? 'bg-red-50 text-red-600' : 'bg-gray-100 text-gray-600')}><Icon className="h-4 w-4" /></span>
                {label}
                <ChevronRight className="ml-auto h-4 w-4 text-gray-300 group-hover:text-gray-500" />
            </div>
            <p className={cn('mt-3 text-2xl font-semibold tabular-nums tracking-tight', alert ? 'text-red-600' : 'text-gray-900')}>
                {value}{unit && <span className="ml-1.5 text-sm font-normal text-gray-400">{unit}</span>}
            </p>
            {note && <p className="text-xs text-gray-500">{note}</p>}
        </Link>
    );
}

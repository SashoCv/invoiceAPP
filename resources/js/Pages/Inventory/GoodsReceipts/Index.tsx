import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import Pagination from '@/Components/Pagination';
import StatCard from '@/Components/StatCard';
import ListTabs from '@/Components/List/ListTabs';
import { ClearFilters, DateRange, ListToolbar, SearchBox } from '@/Components/List/ListToolbar';
import ActionDropdown from '@/Components/ActionDropdown';
import EmptyState from '@/Components/EmptyState';
import { useTranslation } from '@/hooks/use-translation';
import { formatNumber, formatDate } from '@/lib/utils';
import type { PaginatedData } from '@/types';
import { Plus, Package, Eye, FileSpreadsheet, Download } from 'lucide-react';

interface GoodsReceipt {
    id: number;
    receipt_number: string;
    type: 'purchase' | 'customer_return' | 'opening' | null;
    date: string;
    notes: string | null;
    total_cost: number;
    movements_count: number;
    supplier: { id: number; name: string; company: string | null } | null;
    incoming_invoice: { id: number; invoice_number: string | null } | null;
    invoice: { id: number; invoice_number: string } | null;
}

interface Props {
    receipts: PaginatedData<GoodsReceipt>;
    totalCost: number;
    purchaseTotal: number;
    typeCounts: { all: number; purchase: number; customer_return: number; opening: number };
    filters: { date_from: string; date_to: string; search: string; type: string };
}

export default function GoodsReceiptsIndex({ receipts, totalCost, purchaseTotal, typeCounts, filters }: Props) {
    const { t } = useTranslation();

    const apply = (patch: Partial<Props['filters']>) => {
        const next = { ...filters, ...patch };
        const params = Object.fromEntries(Object.entries(next).filter(([, v]) => v)) as Record<string, string>;
        router.get('/goods-receipts', params, { preserveState: true, preserveScroll: true, replace: true });
    };

    const hasFilters = !!(filters.date_from || filters.date_to || filters.search);
    const exportParams = new URLSearchParams(Object.fromEntries(Object.entries({ date_from: filters.date_from, date_to: filters.date_to }).filter(([, v]) => v)) as Record<string, string>);

    return (
        <AppLayout>
            <Head title={t('inventory.goods_receipts')} />

            <div className="space-y-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight text-gray-900">{t('inventory.goods_receipts')}</h1>
                        <p className="mt-1 text-sm text-gray-500">{t('inventory.create_goods_receipt_subtitle')}</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="ghost" className="text-gray-600" asChild>
                            <a href={`/goods-receipts/export/csv?${exportParams.toString()}`} className="flex items-center gap-1.5"><FileSpreadsheet className="h-4 w-4" />{t('inventory.export_excel')}</a>
                        </Button>
                        <Button asChild>
                            <Link href="/goods-receipts/create" className="flex items-center gap-1.5"><Plus className="h-4 w-4" />{t('inventory.new_goods_receipt')}</Link>
                        </Button>
                    </div>
                </div>

                <div className="grid grid-cols-2 gap-4 xl:grid-cols-4">
                    <StatCard label={t('inventory.receipts_value')} value={formatNumber(totalCost, 2)} unit="MKD"
                        note={t('inventory.receipts_value_note', { count: String(receipts.total) })} />
                    <StatCard label={t('inventory.purchases_value')} value={formatNumber(purchaseTotal, 2)} unit="MKD" note={t('inventory.purchases_note')} />
                </div>

                <section className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <ListTabs
                        active={filters.type || ''}
                        onChange={(v) => apply({ type: v })}
                        tabs={[
                            { value: '', label: t('inventory.tab_all_receipts'), count: typeCounts.all },
                            { value: 'purchase', label: t('inventory.receipt_type_purchase'), count: typeCounts.purchase },
                            { value: 'customer_return', label: t('inventory.receipt_type_customer_return'), count: typeCounts.customer_return },
                            { value: 'opening', label: t('inventory.receipt_type_opening'), count: typeCounts.opening },
                        ]}
                    />
                    <ListToolbar>
                        <SearchBox value={filters.search} onSearch={(v) => apply({ search: v })} placeholder={t('inventory.search_receipt')} />
                        <DateRange from={filters.date_from} to={filters.date_to} onChange={(from, to) => apply({ date_from: from || '', date_to: to || '' })} />
                        {hasFilters && <ClearFilters onClear={() => apply({ search: '', date_from: '', date_to: '' })} />}
                    </ListToolbar>

                    {receipts.data.length === 0 ? (
                        <EmptyState icon={Package} title={t('inventory.no_receipts')} description={hasFilters ? undefined : t('inventory.no_receipts_desc')}
                            action={hasFilters ? undefined : { label: t('inventory.new_goods_receipt'), href: '/goods-receipts/create' }} />
                    ) : (
                        <>
                            <Table>
                                <TableHeader>
                                    <TableRow className="hover:bg-transparent">
                                        <TableHead>{t('inventory.receipt_number')}</TableHead>
                                        <TableHead className="hidden sm:table-cell">{t('inventory.receipt_date')}</TableHead>
                                        <TableHead className="hidden md:table-cell">{t('inventory.col_partner_doc')}</TableHead>
                                        <TableHead className="hidden text-right lg:table-cell">{t('inventory.col_items')}</TableHead>
                                        <TableHead className="text-right">{t('inventory.total_cost')}</TableHead>
                                        <TableHead className="w-12"><span className="sr-only">{t('inventory.actions')}</span></TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {receipts.data.map((r) => {
                                        const type = r.type || 'purchase';
                                        const partner = r.supplier ? r.supplier.company || r.supplier.name : null;
                                        const doc = r.incoming_invoice?.invoice_number
                                            ? t('inventory.incoming_doc', { number: r.incoming_invoice.invoice_number })
                                            : r.invoice ? t('inventory.linked_invoice', { number: r.invoice.invoice_number }) : null;
                                        return (
                                            <TableRow key={r.id} className="cursor-pointer" onClick={() => router.visit(`/goods-receipts/${r.id}`)}>
                                                <TableCell className="whitespace-nowrap">
                                                    <Link href={`/goods-receipts/${r.id}`} onClick={(e) => e.stopPropagation()} className="text-sm font-medium text-gray-900 hover:text-blue-600">{r.receipt_number}</Link>
                                                    {type !== 'purchase' && (
                                                        <span className="ml-1.5 rounded border border-gray-200 px-1 text-[10px] font-medium text-gray-600">{t(`inventory.receipt_type_${type}`)}</span>
                                                    )}
                                                    <p className="text-xs text-gray-500 sm:hidden">{formatDate(r.date)}</p>
                                                </TableCell>
                                                <TableCell className="hidden whitespace-nowrap text-sm text-gray-600 sm:table-cell">{formatDate(r.date)}</TableCell>
                                                <TableCell className="hidden max-w-[300px] md:table-cell">
                                                    <p className="truncate text-sm text-gray-900">{partner || <span className="text-gray-300">—</span>}</p>
                                                    {(doc || r.notes) && <p className="truncate text-xs text-gray-500">{[doc, r.notes].filter(Boolean).join(' · ')}</p>}
                                                </TableCell>
                                                <TableCell className="hidden text-right text-sm tabular-nums text-gray-600 lg:table-cell">{r.movements_count}</TableCell>
                                                <TableCell className="whitespace-nowrap text-right text-sm font-medium tabular-nums text-gray-900">
                                                    {formatNumber(Number(r.total_cost), 2)} <span className="text-xs font-normal text-gray-400">MKD</span>
                                                </TableCell>
                                                <TableCell className="text-right" onClick={(e) => e.stopPropagation()}>
                                                    <ActionDropdown
                                                        actions={[
                                                            { label: t('inventory.view'), icon: Eye, href: `/goods-receipts/${r.id}` },
                                                            { label: t('inventory.download_pdf'), icon: Download, href: `/goods-receipts/${r.id}/pdf`, external: true, target: '_blank' },
                                                        ]}
                                                    />
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                            <div className="flex items-center justify-end border-t border-gray-100 px-4 py-3">
                                {receipts.last_page > 1 ? (
                                    <Pagination links={receipts.links} from={receipts.from} to={receipts.to} total={receipts.total} className="w-full" />
                                ) : <span className="text-xs text-gray-500">{receipts.total} {t('inventory.list_receipts')}</span>}
                            </div>
                        </>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}

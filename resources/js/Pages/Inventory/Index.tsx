import { useEffect, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { useSubscription } from '@/hooks/use-subscription';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import StatCard from '@/Components/StatCard';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogFooter,
} from '@/Components/ui/dialog';
import Pagination from '@/Components/Pagination';
import DeleteConfirmDialog from '@/Components/DeleteConfirmDialog';
import ActionDropdown from '@/Components/ActionDropdown';
import EmptyState from '@/Components/EmptyState';
import SortableTableHead from '@/Components/SortableTableHead';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatNumber, formatDate } from '@/lib/utils';
import {
    Plus, Pencil, Trash2, Warehouse, Eye,
    ArrowUpDown, Package, Layers, Download, CalendarClock, CalendarDays, Search, X
} from 'lucide-react';
import type { Article, Bundle, StockMovement, PaginatedData } from '@/types';
import { DateInput } from '@/Components/ui/date-input';

interface InventoryIndexProps {
    items: PaginatedData<Article>;
    untrackedArticles: Article[];
    bundles: Bundle[];
    movements: StockMovement[];
    summary: { items: number; value: number; low: number; out: number };
    filters: {
        tab?: string;
        search?: string;
        stock_status?: string;
        per_page?: number;
        sort?: string;
        dir?: 'asc' | 'desc';
        movement_type?: string;
        movement_from?: string;
        movement_to?: string;
        as_of_date?: string;
    };
}

const stockDot: Record<string, string> = { in_stock: 'bg-emerald-500', low_stock: 'bg-amber-400', out_of_stock: 'bg-red-500' };

/** Signed change from the before/after balances (some older issues were stored with a positive quantity) */
const delta = (m: { quantity: number; quantity_before: number; quantity_after: number }) => Number(m.quantity_after) - Number(m.quantity_before);

export default function InventoryIndex({ items, untrackedArticles, bundles, movements, summary, filters }: InventoryIndexProps) {
    const { isActive } = useSubscription();
    const { t } = useTranslation();

    const [tab, setTab] = useState<'items' | 'bundles' | 'movements'>(
        (['items', 'bundles', 'movements'] as const).find((v) => v === filters.tab) ?? (filters.movement_type || filters.movement_from || filters.movement_to ? 'movements' : 'items'),
    );
    const [search, setSearch] = useState(filters.search || '');
    const [deleteItem, setDeleteItem] = useState<Article | null>(null);
    const [deleteBundle, setDeleteBundle] = useState<Bundle | null>(null);

    // Add to warehouse dialog
    const [addDialogOpen, setAddDialogOpen] = useState(false);
    const addForm = useForm({
        article_id: '',
        stock_quantity: 0,
        low_stock_threshold: 5,
        cost_price: '',
        date: new Date().toISOString().slice(0, 10),
    });

    const apply = (patch: Record<string, string | undefined>) => {
        const next: Record<string, string | undefined> = {
            tab, search: filters.search, stock_status: filters.stock_status, as_of_date: filters.as_of_date,
            sort: filters.sort, dir: filters.dir, per_page: filters.per_page ? String(filters.per_page) : undefined,
            movement_type: filters.movement_type, movement_from: filters.movement_from, movement_to: filters.movement_to,
            ...patch,
        };
        if (next.tab === 'items') delete next.tab;
        const params = Object.fromEntries(Object.entries(next).filter(([, v]) => v !== undefined && v !== '' && v !== '__all__')) as Record<string, string>;
        router.get('/inventory', params, { preserveState: true, preserveScroll: true, replace: true });
    };

    const switchTab = (value: typeof tab) => {
        setTab(value);
        const url = new URL(window.location.href);
        if (value === 'items') url.searchParams.delete('tab'); else url.searchParams.set('tab', value);
        window.history.replaceState(window.history.state, '', url.toString());
    };

    useEffect(() => {
        if (search === (filters.search || '')) return;
        const id = setTimeout(() => apply({ search: search || undefined }), 400);
        return () => clearTimeout(id);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    const itemParams = Object.fromEntries(
        Object.entries({ search: filters.search, stock_status: filters.stock_status, as_of_date: filters.as_of_date }).filter(([, v]) => v),
    ) as Record<string, string>;
    const exportPdfUrl = `/inventory/export/pdf?${new URLSearchParams(itemParams).toString()}`;
    const hasItemFilters = !!(filters.search || filters.stock_status || filters.as_of_date);
    const hasMovementFilters = !!(filters.movement_type || filters.movement_from || filters.movement_to);

    const handleAddToWarehouse = (e: React.FormEvent) => {
        e.preventDefault();
        addForm.post('/inventory', {
            onSuccess: () => {
                setAddDialogOpen(false);
                addForm.reset();
            },
        });
    };

    const tabs = [
        { value: 'items' as const, label: t('inventory.items_tab'), icon: Package, count: summary.items },
        { value: 'bundles' as const, label: t('inventory.bundles_tab'), icon: Layers, count: bundles.length },
        { value: 'movements' as const, label: t('inventory.movements_tab'), icon: ArrowUpDown, count: undefined },
    ];

    const toolbar = 'flex flex-wrap items-center gap-2 border-b border-gray-100 bg-gray-50/60 px-4 py-3';
    const dateInput = 'h-[34px] min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-gray-700 focus:outline-none focus:ring-0 sm:w-[128px] sm:flex-none';

    return (
        <AppLayout>
            <Head title={t('inventory.title')} />

            <div className="space-y-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight text-gray-900">{t('inventory.title')}</h1>
                        <p className="mt-1 text-sm text-gray-500">{t('inventory.subtitle')}</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {tab === 'items' && (
                            <>
                                <Button variant="ghost" className="text-gray-600" asChild>
                                    <a href={exportPdfUrl} target="_blank" rel="noopener noreferrer" className="flex items-center gap-1.5"><Download className="h-4 w-4" />{t('inventory.export_pdf')}</a>
                                </Button>
                                <Button disabled={!isActive || untrackedArticles.length === 0} onClick={() => setAddDialogOpen(true)} className="flex items-center gap-1.5"
                                    title={untrackedArticles.length === 0 ? t('inventory.all_articles_tracked') : undefined}>
                                    <Plus className="h-4 w-4" />{t('inventory.add_to_warehouse')}
                                </Button>
                            </>
                        )}
                        {tab === 'bundles' && (
                            <Button asChild={isActive} disabled={!isActive}>
                                {isActive ? (
                                    <Link href="/bundles/create" className="flex items-center gap-1.5"><Plus className="h-4 w-4" />{t('inventory.new_bundle')}</Link>
                                ) : <span className="flex items-center gap-1.5"><Plus className="h-4 w-4" />{t('inventory.new_bundle')}</span>}
                            </Button>
                        )}
                        {tab === 'movements' && (
                            <Button asChild><Link href="/goods-receipts/create" className="flex items-center gap-1.5"><Plus className="h-4 w-4" />{t('inventory.new_goods_receipt')}</Link></Button>
                        )}
                    </div>
                </div>

                <div className="grid grid-cols-2 gap-4 xl:grid-cols-4">
                    <StatCard label={t('inventory.dashboard_stock_value')} value={formatNumber(summary.value, 2)} unit="MKD"
                        note={filters.as_of_date ? `${t('inventory.stock_as_of')} ${formatDate(filters.as_of_date)}` : t('inventory.dashboard_total_value')} />
                    <StatCard label={t('inventory.dashboard_total_items')} value={String(summary.items)} note={t('inventory.dashboard_tracked')} />
                    <StatCard label={t('inventory.low_stock')} value={String(summary.low)} note={t('inventory.dashboard_needs_restock')}
                        onClick={summary.low > 0 ? () => { switchTab('items'); apply({ tab: 'items', stock_status: 'low_stock' }); } : undefined} />
                    <StatCard label={t('inventory.out_of_stock')} value={String(summary.out)} tone={summary.out > 0 ? 'alert' : undefined} note={t('inventory.dashboard_unavailable')}
                        onClick={summary.out > 0 ? () => { switchTab('items'); apply({ tab: 'items', stock_status: 'out_of_stock' }); } : undefined} />
                </div>

                <section className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div className="flex items-center gap-1 overflow-x-auto border-b border-gray-100 px-3 pt-2">
                        {tabs.map((tb) => {
                            const active = tab === tb.value;
                            return (
                                <button key={tb.value} type="button" onClick={() => switchTab(tb.value)}
                                    className={cn('-mb-px flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-2.5 text-sm transition-colors',
                                        active ? 'border-blue-600 font-medium text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-800')}>
                                    <tb.icon className="h-4 w-4 text-gray-400" />{tb.label}
                                    {tb.count !== undefined && (
                                        <span className={cn('rounded-full px-1.5 text-xs tabular-nums', active ? 'bg-gray-900 text-white' : 'bg-gray-100 text-gray-600')}>{tb.count}</span>
                                    )}
                                </button>
                            );
                        })}
                    </div>

                    {/* Артикли во магацин */}
                    {tab === 'items' && (
                        <>
                            <div className={toolbar}>
                                <div className="relative w-full sm:w-64 sm:shrink-0">
                                    <Search className="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-gray-400" />
                                    <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('inventory.search_placeholder')} className="h-9 bg-white pl-9" />
                                </div>
                                <div className="w-full sm:w-48 sm:shrink-0">
                                    <Select value={filters.stock_status || '__all__'} onValueChange={(v) => apply({ stock_status: v })}>
                                        <SelectTrigger className="h-9 bg-white"><SelectValue /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="__all__">{t('inventory.all_stock_statuses')}</SelectItem>
                                            <SelectItem value="in_stock">{t('inventory.in_stock')}</SelectItem>
                                            <SelectItem value="low_stock">{t('inventory.low_stock')}</SelectItem>
                                            <SelectItem value="out_of_stock">{t('inventory.out_of_stock')}</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                <label className="flex w-full items-center gap-1.5 rounded-md border border-input bg-white px-2 text-xs text-gray-500 sm:w-auto sm:shrink-0" title={t('inventory.as_of_date')}>
                                    <CalendarClock className="h-4 w-4 shrink-0 text-gray-400" />
                                    <span className="whitespace-nowrap">{t('inventory.stock_as_of')}</span>
                                    <DateInput wrapperClassName="w-40"  value={filters.as_of_date || ''} max={new Date().toISOString().slice(0, 10)} onChange={(e) => apply({ as_of_date: e.target.value || undefined })} className={dateInput} />
                                </label>
                                {hasItemFilters && (
                                    <Button type="button" variant="ghost" size="sm" className="h-9 text-gray-500" onClick={() => { setSearch(''); apply({ search: undefined, stock_status: undefined, as_of_date: undefined }); }}>
                                        <X className="mr-1 h-4 w-4" />{t('inventory.clear_filters')}
                                    </Button>
                                )}
                            </div>

                            {items.data.length === 0 ? (
                                <EmptyState icon={Warehouse} title={t('inventory.no_items')} description={hasItemFilters ? undefined : t('inventory.create_first_description')} />
                            ) : (
                                <>
                                    <Table>
                                        <TableHeader>
                                            <TableRow className="hover:bg-transparent">
                                                <TableHead className="hidden w-24 md:table-cell">{t('inventory.article_code')}</TableHead>
                                                <SortableTableHead column="name" currentSort={filters.sort} currentDirection={filters.dir} baseUrl="/inventory">{t('inventory.name')}</SortableTableHead>
                                                <SortableTableHead column="stock_quantity" currentSort={filters.sort} currentDirection={filters.dir} baseUrl="/inventory" className="text-right">{t('inventory.stock_quantity')}</SortableTableHead>
                                                <TableHead className="hidden text-right lg:table-cell">{t('inventory.col_unit_cost')}</TableHead>
                                                <TableHead className="hidden text-right sm:table-cell">{t('inventory.col_value')}</TableHead>
                                                <SortableTableHead column="price" currentSort={filters.sort} currentDirection={filters.dir} baseUrl="/inventory" className="hidden text-right lg:table-cell">{t('inventory.col_sale_price')}</SortableTableHead>
                                                <TableHead className="w-12"><span className="sr-only">{t('inventory.actions')}</span></TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {items.data.map((item) => {
                                                const row = item as Article & { unit_cost?: number | null; stock_value?: number | null };
                                                return (
                                                    <TableRow key={item.id}>
                                                        <TableCell className="hidden text-sm tabular-nums text-gray-500 md:table-cell">{item.code || item.sku || item.id}</TableCell>
                                                        <TableCell className="max-w-[280px]">
                                                            <Link href={`/inventory/${item.id}`} className="block truncate text-sm font-medium text-gray-900 hover:text-blue-600">{item.name}</Link>
                                                            <p className="flex items-center gap-1.5 text-xs text-gray-500">
                                                                <span className={cn('h-1.5 w-1.5 rounded-full', stockDot[item.stock_status] || 'bg-gray-300')} />{t(`inventory.${item.stock_status}`)}
                                                            </p>
                                                        </TableCell>
                                                        <TableCell className={cn('whitespace-nowrap text-right text-sm font-medium tabular-nums', item.stock_status === 'out_of_stock' ? 'text-red-600' : 'text-gray-900')}>
                                                            {formatNumber(Number(item.stock_quantity), 2)} <span className="text-xs font-normal text-gray-400">{item.unit}</span>
                                                        </TableCell>
                                                        <TableCell className="hidden whitespace-nowrap text-right text-sm tabular-nums text-gray-600 lg:table-cell">{row.unit_cost != null ? formatNumber(row.unit_cost, 2) : <span className="text-gray-300">—</span>}</TableCell>
                                                        <TableCell className="hidden whitespace-nowrap text-right text-sm tabular-nums text-gray-900 sm:table-cell">{row.stock_value != null ? formatNumber(row.stock_value, 2) : <span className="text-gray-300">—</span>}</TableCell>
                                                        <TableCell className="hidden whitespace-nowrap text-right text-sm tabular-nums text-gray-600 lg:table-cell">{formatNumber(Number(item.price), 2)}</TableCell>
                                                        <TableCell className="text-right">
                                                            <ActionDropdown
                                                                actions={[
                                                                    { label: t('inventory.view'), icon: Eye, href: `/inventory/${item.id}` },
                                                                    { label: t('articles.edit'), icon: Pencil, href: `/articles/${item.id}/edit`, disabled: !isActive },
                                                                    { label: t('inventory.disable_tracking'), icon: Trash2, onClick: () => setDeleteItem(item), variant: 'destructive', disabled: !isActive },
                                                                ]}
                                                            />
                                                        </TableCell>
                                                    </TableRow>
                                                );
                                            })}
                                        </TableBody>
                                    </Table>
                                    <div className="flex flex-col gap-3 border-t border-gray-100 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                                        <div className="flex items-center gap-2 whitespace-nowrap text-xs text-gray-500">
                                            <span>{t('general.per_page')}</span>
                                            <Select value={String(filters.per_page || 10)} onValueChange={(v) => apply({ per_page: v })}>
                                                <SelectTrigger className="h-8 w-[72px] text-xs"><SelectValue /></SelectTrigger>
                                                <SelectContent>{[10, 25, 50, 100].map((v) => <SelectItem key={v} value={String(v)}>{v}</SelectItem>)}</SelectContent>
                                            </Select>
                                        </div>
                                        {items.last_page > 1 ? (
                                            <Pagination links={items.links} from={items.from} to={items.to} total={items.total} />
                                        ) : <span className="text-xs text-gray-500">{items.total} {t('articles.list_count')}</span>}
                                    </div>
                                </>
                            )}
                        </>
                    )}

                    {/* Пакети */}
                    {tab === 'bundles' && (
                        bundles.length === 0 ? (
                            <EmptyState icon={Layers} title={t('inventory.no_bundles')} description={t('inventory.create_first_bundle')}
                                action={isActive ? { label: t('inventory.new_bundle'), href: '/bundles/create' } : undefined} />
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow className="hover:bg-transparent">
                                        <TableHead className="hidden w-24 md:table-cell">{t('inventory.article_code')}</TableHead>
                                        <TableHead>{t('inventory.name')}</TableHead>
                                        <TableHead className="hidden lg:table-cell">{t('inventory.description')}</TableHead>
                                        <TableHead className="text-right">{t('inventory.component_count')}</TableHead>
                                        <TableHead className="text-right">{t('inventory.price')}</TableHead>
                                        <TableHead className="w-12"><span className="sr-only">{t('inventory.actions')}</span></TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {bundles.map((bundle) => (
                                        <TableRow key={bundle.id} className={cn(!bundle.is_active && 'text-gray-400')}>
                                            <TableCell className="hidden text-sm tabular-nums text-gray-500 md:table-cell">{bundle.code || `П${bundle.id}`}</TableCell>
                                            <TableCell>
                                                <span className="flex items-center gap-2">
                                                    <Link href={`/bundles/${bundle.id}/edit`} className={cn('text-sm font-medium hover:text-blue-600', bundle.is_active ? 'text-gray-900' : 'text-gray-500')}>{bundle.name}</Link>
                                                    {!bundle.is_active && <span className="rounded bg-gray-100 px-1 text-[10px] font-medium text-gray-500">{t('inventory.inactive')}</span>}
                                                </span>
                                                {bundle.bundle_items && bundle.bundle_items.length > 0 && (
                                                    <p className="max-w-[320px] truncate text-xs text-gray-500">
                                                        {bundle.bundle_items.map((bi) => `${formatNumber(Number(bi.quantity), 0)}× ${bi.article?.name ?? ''}`).join(', ')}
                                                    </p>
                                                )}
                                            </TableCell>
                                            <TableCell className="hidden max-w-[260px] truncate text-sm text-gray-500 lg:table-cell">{bundle.description || <span className="text-gray-300">—</span>}</TableCell>
                                            <TableCell className="text-right text-sm tabular-nums text-gray-600">{bundle.bundle_items?.length || 0}</TableCell>
                                            <TableCell className="whitespace-nowrap text-right text-sm font-medium tabular-nums text-gray-900">{formatNumber(Number(bundle.price), 2)}</TableCell>
                                            <TableCell className="text-right">
                                                <ActionDropdown
                                                    actions={[
                                                        { label: t('inventory.edit'), icon: Pencil, href: `/bundles/${bundle.id}/edit`, disabled: !isActive },
                                                        { label: t('inventory.delete'), icon: Trash2, onClick: () => setDeleteBundle(bundle), variant: 'destructive', disabled: !isActive },
                                                    ]}
                                                />
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )
                    )}

                    {/* Движења */}
                    {tab === 'movements' && (
                        <>
                            <div className={toolbar}>
                                <div className="w-full sm:w-52 sm:shrink-0">
                                    <Select value={filters.movement_type || '__all__'} onValueChange={(v) => apply({ tab: 'movements', movement_type: v })}>
                                        <SelectTrigger className="h-9 bg-white"><SelectValue /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="__all__">{t('inventory.movement_all_types')}</SelectItem>
                                            {['receipt', 'issue', 'adjustment', 'invoice_deduction', 'shopify_deduction'].map((ty) => (
                                                <SelectItem key={ty} value={ty}>{t(`inventory.type_${ty}`)}</SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="flex w-full items-center gap-1.5 rounded-md border border-input bg-white px-2 sm:w-auto sm:shrink-0">
                                    <CalendarDays className="h-4 w-4 shrink-0 text-gray-400" />
                                    <DateInput wrapperClassName="w-40"  value={filters.movement_from || ''} onChange={(e) => apply({ tab: 'movements', movement_from: e.target.value || undefined })} aria-label={t('inventory.movement_from')} className={dateInput} />
                                    <span className="text-gray-300">–</span>
                                    <DateInput wrapperClassName="w-40"  value={filters.movement_to || ''} onChange={(e) => apply({ tab: 'movements', movement_to: e.target.value || undefined })} aria-label={t('inventory.movement_to')} className={dateInput} />
                                </div>
                                {hasMovementFilters && (
                                    <Button type="button" variant="ghost" size="sm" className="h-9 text-gray-500" onClick={() => apply({ tab: 'movements', movement_type: undefined, movement_from: undefined, movement_to: undefined })}>
                                        <X className="mr-1 h-4 w-4" />{t('inventory.clear_filters')}
                                    </Button>
                                )}
                                <span className="ml-auto text-xs text-gray-400">{t('inventory.movements_limit')}</span>
                            </div>
                            {movements.length === 0 ? (
                                <p className="px-6 py-12 text-center text-sm text-gray-500">{t('inventory.no_movements')}</p>
                            ) : (
                                <Table>
                                    <TableHeader>
                                        <TableRow className="hover:bg-transparent">
                                            <TableHead>{t('inventory.movement_date')}</TableHead>
                                            <TableHead>{t('inventory.movement_item')}</TableHead>
                                            <TableHead className="hidden sm:table-cell">{t('inventory.movement_type')}</TableHead>
                                            <TableHead className="text-right">{t('inventory.movement_quantity')}</TableHead>
                                            <TableHead className="hidden text-right md:table-cell">{t('inventory.movement_before')}</TableHead>
                                            <TableHead className="hidden text-right md:table-cell">{t('inventory.movement_after')}</TableHead>
                                            <TableHead className="hidden lg:table-cell">{t('inventory.movement_notes')}</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {movements.map((m) => (
                                            <TableRow key={m.id}>
                                                <TableCell className="whitespace-nowrap text-sm text-gray-600">{formatDate(m.created_at)}</TableCell>
                                                <TableCell className="max-w-[220px] truncate text-sm font-medium text-gray-900">
                                                    {m.article ? <Link href={`/inventory/${m.article.id}`} className="hover:text-blue-600">{m.article.name}</Link> : '-'}
                                                    <p className="text-xs font-normal text-gray-500 sm:hidden">{t(`inventory.type_${m.type}`)}</p>
                                                </TableCell>
                                                <TableCell className="hidden whitespace-nowrap text-sm text-gray-600 sm:table-cell">{t(`inventory.type_${m.type}`)}</TableCell>
                                                <TableCell className={cn('whitespace-nowrap text-right text-sm font-medium tabular-nums', delta(m) < 0 ? 'text-red-600' : 'text-emerald-700')}>
                                                    {delta(m) > 0 ? '+' : ''}{formatNumber(delta(m), 2)}
                                                </TableCell>
                                                <TableCell className="hidden whitespace-nowrap text-right text-sm tabular-nums text-gray-500 md:table-cell">{formatNumber(Number(m.quantity_before), 2)}</TableCell>
                                                <TableCell className="hidden whitespace-nowrap text-right text-sm tabular-nums text-gray-500 md:table-cell">{formatNumber(Number(m.quantity_after), 2)}</TableCell>
                                                <TableCell className="hidden max-w-xs truncate text-sm text-gray-500 lg:table-cell">{m.notes || <span className="text-gray-300">—</span>}</TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </>
                    )}
                </section>
            </div>

            {/* Add to Warehouse Dialog */}
            <Dialog open={addDialogOpen} onOpenChange={setAddDialogOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('inventory.add_to_warehouse')}</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={handleAddToWarehouse} className="space-y-4">
                        <div>
                            <Label>{t('inventory.select_article')}</Label>
                            <Select
                                value={addForm.data.article_id}
                                onValueChange={(val) => addForm.setData('article_id', val)}
                            >
                                <SelectTrigger className="mt-1">
                                    <SelectValue placeholder={t('inventory.select_article')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {untrackedArticles.map((article) => (
                                        <SelectItem key={article.id} value={String(article.id)}>
                                            {article.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {addForm.errors.article_id && (
                                <p className="text-sm text-red-600 mt-1">{addForm.errors.article_id}</p>
                            )}
                        </div>
                        <div>
                            <Label>{t('inventory.initial_stock')}</Label>
                            <Input
                                type="number"
                                step="1"
                                min="0"
                                value={addForm.data.stock_quantity}
                                onChange={(e) => addForm.setData('stock_quantity', parseFloat(e.target.value) || 0)}
                                className="mt-1"
                            />
                        </div>
                        {addForm.data.stock_quantity > 0 && (
                            <div className="grid grid-cols-2 gap-3">
                                <div>
                                    <Label>{t('inventory.purchase_price')}</Label>
                                    <Input
                                        type="number"
                                        step="0.0001"
                                        min="0"
                                        value={addForm.data.cost_price}
                                        onChange={(e) => addForm.setData('cost_price', e.target.value)}
                                        className="mt-1"
                                        error={addForm.errors.cost_price}
                                    />
                                </div>
                                <div>
                                    <Label>{t('inventory.document_date')}</Label>
                                    <DateInput
                                        max={new Date().toISOString().slice(0, 10)}
                                        value={addForm.data.date}
                                        onChange={(e) => addForm.setData('date', e.target.value)}
                                        className="mt-1"
                                        error={addForm.errors.date}
                                   />
                                </div>
                                <p className="col-span-2 -mt-1 text-xs text-gray-500">{t('inventory.initial_stock_price_hint')}</p>
                            </div>
                        )}
                        <div>
                            <Label>{t('inventory.low_stock_threshold')}</Label>
                            <Input
                                type="number"
                                step="1"
                                min="0"
                                value={addForm.data.low_stock_threshold}
                                onChange={(e) => addForm.setData('low_stock_threshold', parseFloat(e.target.value) || 0)}
                                className="mt-1"
                            />
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setAddDialogOpen(false)}>
                                {t('general.cancel')}
                            </Button>
                            <Button type="submit" disabled={addForm.processing} loading={addForm.processing}>
                                {t('inventory.enable_tracking')}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <DeleteConfirmDialog
                open={!!deleteItem}
                onOpenChange={() => setDeleteItem(null)}
                title={t('inventory.disable_tracking')}
                description={t('inventory.disable_tracking_confirm')}
                deleteUrl={deleteItem ? `/inventory/${deleteItem.id}` : ''}
            />

            <DeleteConfirmDialog
                open={!!deleteBundle}
                onOpenChange={() => setDeleteBundle(null)}
                title={t('inventory.delete_bundle')}
                description={t('inventory.delete_bundle_confirm')}
                deleteUrl={deleteBundle ? `/bundles/${deleteBundle.id}` : ''}
            />
        </AppLayout>
    );
}

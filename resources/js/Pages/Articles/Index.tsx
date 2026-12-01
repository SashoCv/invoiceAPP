import { useEffect, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { useSubscription } from '@/hooks/use-subscription';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import Pagination from '@/Components/Pagination';
import DeleteConfirmDialog from '@/Components/DeleteConfirmDialog';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatNumber } from '@/lib/utils';
import { Plus, Pencil, Trash2, Package, Search, X, Warehouse } from 'lucide-react';
import ActionDropdown from '@/Components/ActionDropdown';
import EmptyState from '@/Components/EmptyState';
import SortableTableHead from '@/Components/SortableTableHead';
import type { Article, PaginatedData } from '@/types';

interface ArticlesIndexProps {
    articles: PaginatedData<Article>;
    typeCounts: { all_count: number; product: number; service: number };
    filters: {
        search?: string;
        status?: string;
        type?: string;
        per_page?: number;
        sort?: string;
        dir?: 'asc' | 'desc';
    };
}

const TYPE_TABS = [
    { value: '', count: 'all_count', label: 'articles.tab_all' },
    { value: 'product', count: 'product', label: 'articles.tab_product' },
    { value: 'service', count: 'service', label: 'articles.tab_service' },
] as const;

const stockDot: Record<string, string> = { in_stock: 'bg-emerald-500', low_stock: 'bg-amber-400', out_of_stock: 'bg-red-500' };

/** Prices keep up to 4 decimals only when they have them */
const price = (v: number) => formatNumber(Number(v), Math.round(Number(v) * 100) === Number(v) * 100 ? 2 : 4);

export default function ArticlesIndex({ articles, typeCounts, filters }: ArticlesIndexProps) {
    // Пакет „Фактурирање“: без магацин — артиклите се само листа, без залиха
    const { isActive, hasBusiness } = useSubscription();
    const { t } = useTranslation();
    const [search, setSearch] = useState(filters.search || '');
    const [deleteArticle, setDeleteArticle] = useState<Article | null>(null);

    const apply = (patch: Record<string, string | undefined>) => {
        const next: Record<string, string | undefined> = {
            search: filters.search, status: filters.status, type: filters.type, sort: filters.sort, dir: filters.dir,
            per_page: filters.per_page ? String(filters.per_page) : undefined,
            ...patch,
        };
        const params = Object.fromEntries(Object.entries(next).filter(([, v]) => v !== undefined && v !== '' && v !== '__all__')) as Record<string, string>;
        router.get('/articles', params, { preserveState: true, preserveScroll: true, replace: true });
    };

    useEffect(() => {
        if (search === (filters.search || '')) return;
        const id = setTimeout(() => apply({ search: search || undefined }), 400);
        return () => clearTimeout(id);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    const hasFilters = !!(filters.search || filters.status);

    return (
        <AppLayout>
            <Head title={t('articles.title')} />

            <div className="space-y-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight text-gray-900">{t('articles.title')}</h1>
                        <p className="mt-1 text-sm text-gray-500">{t('articles.subtitle')}</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {hasBusiness && (
                            <Button variant="ghost" className="text-gray-600" asChild>
                                <Link href="/inventory" className="flex items-center gap-1.5"><Warehouse className="h-4 w-4" />{t('navigation.inventory')}</Link>
                            </Button>
                        )}
                        <Button asChild={isActive} disabled={!isActive}>
                            {isActive ? (
                                <Link href="/articles/create" className="flex items-center gap-1.5"><Plus className="h-4 w-4" />{t('articles.new_article')}</Link>
                            ) : (
                                <span className="flex items-center gap-1.5"><Plus className="h-4 w-4" />{t('articles.new_article')}</span>
                            )}
                        </Button>
                    </div>
                </div>

                <section className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div className="flex items-center gap-1 overflow-x-auto border-b border-gray-100 px-3 pt-2">
                        {TYPE_TABS.map((tab) => {
                            const active = (filters.type || '') === tab.value;
                            return (
                                <button key={tab.value || 'all'} type="button" onClick={() => apply({ type: tab.value || undefined })}
                                    className={cn('-mb-px flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-2.5 text-sm transition-colors',
                                        active ? 'border-blue-600 font-medium text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-800')}>
                                    {t(tab.label)}
                                    <span className={cn('rounded-full px-1.5 text-xs tabular-nums', active ? 'bg-gray-900 text-white' : 'bg-gray-100 text-gray-600')}>{typeCounts[tab.count]}</span>
                                </button>
                            );
                        })}
                    </div>

                    <div className="flex flex-wrap items-center gap-2 border-b border-gray-100 bg-gray-50/60 px-4 py-3">
                        <div className="relative w-full sm:w-72 sm:shrink-0">
                            <Search className="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-gray-400" />
                            <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('articles.search_article')} className="h-9 bg-white pl-9" />
                        </div>
                        <div className="w-full sm:w-44 sm:shrink-0">
                            <Select value={filters.status || '__all__'} onValueChange={(v) => apply({ status: v })}>
                                <SelectTrigger className="h-9 bg-white"><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="__all__">{t('articles.all_statuses')}</SelectItem>
                                    <SelectItem value="active">{t('articles.status_active')}</SelectItem>
                                    <SelectItem value="inactive">{t('articles.status_inactive')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        {hasFilters && (
                            <Button type="button" variant="ghost" size="sm" className="h-9 text-gray-500" onClick={() => { setSearch(''); apply({ search: undefined, status: undefined }); }}>
                                <X className="mr-1 h-4 w-4" />{t('articles.clear_filters')}
                            </Button>
                        )}
                    </div>

                    {articles.data.length === 0 ? (
                        <EmptyState
                            icon={Package}
                            title={t('articles.no_articles')}
                            description={hasFilters ? undefined : t('articles.create_first_description')}
                            action={hasFilters ? undefined : { label: t('articles.new_article'), href: '/articles/create' }}
                        />
                    ) : (
                        <>
                            <Table>
                                <TableHeader>
                                    <TableRow className="hover:bg-transparent">
                                        <SortableTableHead column="name" currentSort={filters.sort} currentDirection={filters.dir} baseUrl="/articles">{t('articles.article')}</SortableTableHead>
                                        <SortableTableHead column="code" currentSort={filters.sort} currentDirection={filters.dir} baseUrl="/articles" className="hidden md:table-cell">{t('articles.code')}</SortableTableHead>
                                        <TableHead className="hidden sm:table-cell">{t('articles.unit')}</TableHead>
                                        <SortableTableHead column="price" currentSort={filters.sort} currentDirection={filters.dir} baseUrl="/articles" className="text-right">{t('articles.col_price_net')}</SortableTableHead>
                                        <TableHead className="hidden text-right lg:table-cell">{t('articles.tax')}</TableHead>
                                        <TableHead className="hidden text-right lg:table-cell">{t('articles.col_price_gross')}</TableHead>
                                        {hasBusiness && <SortableTableHead column="stock_quantity" currentSort={filters.sort} currentDirection={filters.dir} baseUrl="/articles" className="hidden text-right md:table-cell">{t('articles.col_stock')}</SortableTableHead>}
                                        <TableHead className="w-12"><span className="sr-only">{t('articles.actions')}</span></TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {articles.data.map((article) => {
                                        const gross = Number(article.price) * (1 + Number(article.tax_rate) / 100);
                                        return (
                                            <TableRow key={article.id} className={cn(!article.is_active && 'text-gray-400')}>
                                                <TableCell className="max-w-[320px]">
                                                    <div className="flex items-center gap-2">
                                                        <Link href={`/articles/${article.id}/edit`} className={cn('truncate text-sm font-medium hover:text-blue-600', article.is_active ? 'text-gray-900' : 'text-gray-500')}>{article.name}</Link>
                                                        {article.type === 'service' && (
                                                            <span className="shrink-0 rounded border border-gray-200 px-1 text-[10px] font-medium text-gray-600">{t('articles.type_service')}</span>
                                                        )}
                                                        {!article.is_active && (
                                                            <span className="shrink-0 rounded bg-gray-100 px-1 text-[10px] font-medium text-gray-500">{t('articles.status_inactive')}</span>
                                                        )}
                                                    </div>
                                                    {article.description && <p className="truncate text-xs text-gray-500">{article.description}</p>}
                                                </TableCell>
                                                <TableCell className="hidden whitespace-nowrap text-sm tabular-nums text-gray-600 md:table-cell">
                                                    {article.code || article.sku || <span className="text-gray-300">—</span>}
                                                    {article.code && article.sku && <p className="text-xs text-gray-400">{article.sku}</p>}
                                                </TableCell>
                                                <TableCell className="hidden text-sm text-gray-600 sm:table-cell">{article.unit}</TableCell>
                                                <TableCell className="whitespace-nowrap text-right text-sm font-medium tabular-nums text-gray-900">{price(article.price)}</TableCell>
                                                <TableCell className="hidden whitespace-nowrap text-right text-sm tabular-nums text-gray-500 lg:table-cell">{formatNumber(Number(article.tax_rate), 0)}%</TableCell>
                                                <TableCell className="hidden whitespace-nowrap text-right text-sm tabular-nums text-gray-600 lg:table-cell">{formatNumber(gross, 2)}</TableCell>
                                                {hasBusiness && <TableCell className="hidden whitespace-nowrap text-right md:table-cell">
                                                    {article.track_inventory ? (
                                                        <Link href={`/inventory/${article.id}`} className="inline-flex items-center gap-1.5 text-sm tabular-nums text-gray-900 hover:text-blue-600">
                                                            <span className={cn('h-1.5 w-1.5 rounded-full', stockDot[article.stock_status] || 'bg-gray-300')} title={t(`inventory.${article.stock_status}`)} />
                                                            {formatNumber(Number(article.stock_quantity), 2)} <span className="text-xs text-gray-400">{article.unit}</span>
                                                        </Link>
                                                    ) : <span className="text-xs text-gray-400">{t('articles.not_tracked')}</span>}
                                                </TableCell>}
                                                <TableCell className="text-right">
                                                    <ActionDropdown
                                                        actions={[
                                                            { label: t('articles.edit'), icon: Pencil, href: `/articles/${article.id}/edit`, disabled: !isActive },
                                                            ...(hasBusiness && article.track_inventory ? [{ label: t('navigation.inventory'), icon: Warehouse, href: `/inventory/${article.id}` }] : []),
                                                            { label: t('articles.delete'), icon: Trash2, onClick: () => setDeleteArticle(article), variant: 'destructive' as const, disabled: !isActive },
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
                                {articles.last_page > 1 ? (
                                    <Pagination links={articles.links} from={articles.from} to={articles.to} total={articles.total} />
                                ) : (
                                    <span className="text-xs text-gray-500">{articles.total} {t('articles.list_count')}</span>
                                )}
                            </div>
                        </>
                    )}
                </section>
            </div>

            <DeleteConfirmDialog
                open={!!deleteArticle}
                onOpenChange={() => setDeleteArticle(null)}
                title={t('articles.delete_article')}
                description={t('articles.delete_confirm')}
                deleteUrl={deleteArticle ? `/articles/${deleteArticle.id}` : ''}
            />
        </AppLayout>
    );
}

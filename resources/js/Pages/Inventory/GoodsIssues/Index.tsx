import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import Pagination from '@/Components/Pagination';
import StatCard from '@/Components/StatCard';
import { ClearFilters, DateRange, ListToolbar, SearchBox } from '@/Components/List/ListToolbar';
import ActionDropdown from '@/Components/ActionDropdown';
import EmptyState from '@/Components/EmptyState';
import { useTranslation } from '@/hooks/use-translation';
import { formatDate } from '@/lib/utils';
import type { PaginatedData } from '@/types';
import { Plus, PackageMinus, Eye, Download, Pencil } from 'lucide-react';

interface GoodsIssue {
    id: number;
    issue_number: string;
    date: string;
    notes: string | null;
    movements_count: number;
    client: { id: number; name: string; company: string | null } | null;
    created_at: string;
}

interface Props {
    issues: PaginatedData<GoodsIssue>;
    summary: { count: number; this_month: number };
    filters: { date_from: string; date_to: string; search: string };
}

export default function GoodsIssuesIndex({ issues, summary, filters }: Props) {
    const { t } = useTranslation();

    const apply = (patch: Partial<Props['filters']>) => {
        const next = { ...filters, ...patch };
        const params = Object.fromEntries(Object.entries(next).filter(([, v]) => v)) as Record<string, string>;
        router.get('/goods-issues', params, { preserveState: true, preserveScroll: true, replace: true });
    };

    const hasFilters = !!(filters.date_from || filters.date_to || filters.search);

    return (
        <AppLayout>
            <Head title={t('inventory.goods_issues')} />

            <div className="space-y-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight text-gray-900">{t('inventory.goods_issues')}</h1>
                        <p className="mt-1 text-sm text-gray-500">{t('inventory.create_goods_issue_subtitle')}</p>
                    </div>
                    <Button asChild>
                        <Link href="/goods-issues/create" className="flex items-center gap-1.5"><Plus className="h-4 w-4" />{t('inventory.new_goods_issue')}</Link>
                    </Button>
                </div>

                <div className="grid grid-cols-2 gap-4 xl:grid-cols-4">
                    <StatCard label={t('inventory.issues_count')} value={String(summary.count)} note={t('inventory.issues_note')} />
                    <StatCard label={t('inventory.issues_this_month')} value={String(summary.this_month)} note={t('inventory.goods_issues').toLowerCase()} />
                </div>

                <section className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <ListToolbar>
                        <SearchBox value={filters.search} onSearch={(v) => apply({ search: v })} placeholder={t('inventory.search_issue')} />
                        <DateRange from={filters.date_from} to={filters.date_to} onChange={(from, to) => apply({ date_from: from || '', date_to: to || '' })} />
                        {hasFilters && <ClearFilters onClear={() => apply({ search: '', date_from: '', date_to: '' })} />}
                    </ListToolbar>

                    {issues.data.length === 0 ? (
                        <EmptyState icon={PackageMinus} title={t('inventory.no_issues')} description={hasFilters ? undefined : t('inventory.no_issues_desc')}
                            action={hasFilters ? undefined : { label: t('inventory.new_goods_issue'), href: '/goods-issues/create' }} />
                    ) : (
                        <>
                            <Table>
                                <TableHeader>
                                    <TableRow className="hover:bg-transparent">
                                        <TableHead>{t('inventory.issue_number')}</TableHead>
                                        <TableHead className="hidden sm:table-cell">{t('inventory.receipt_date')}</TableHead>
                                        <TableHead className="hidden md:table-cell">{t('inventory.col_client')}</TableHead>
                                        <TableHead className="hidden lg:table-cell">{t('inventory.receipt_notes')}</TableHead>
                                        <TableHead className="text-right">{t('inventory.col_items')}</TableHead>
                                        <TableHead className="w-12"><span className="sr-only">{t('inventory.actions')}</span></TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {issues.data.map((issue) => (
                                        <TableRow key={issue.id} className="cursor-pointer" onClick={() => router.visit(`/goods-issues/${issue.id}`)}>
                                            <TableCell className="whitespace-nowrap">
                                                <Link href={`/goods-issues/${issue.id}`} onClick={(e) => e.stopPropagation()} className="text-sm font-medium text-gray-900 hover:text-blue-600">{issue.issue_number}</Link>
                                                <p className="text-xs text-gray-500 sm:hidden">{formatDate(issue.date)}</p>
                                            </TableCell>
                                            <TableCell className="hidden whitespace-nowrap text-sm text-gray-600 sm:table-cell">{formatDate(issue.date)}</TableCell>
                                            <TableCell className="hidden max-w-[260px] truncate text-sm text-gray-900 md:table-cell">
                                                {issue.client ? issue.client.company || issue.client.name : <span className="text-gray-300">—</span>}
                                            </TableCell>
                                            <TableCell className="hidden max-w-[260px] truncate text-sm text-gray-500 lg:table-cell">{issue.notes || <span className="text-gray-300">—</span>}</TableCell>
                                            <TableCell className="text-right text-sm tabular-nums text-gray-900">{issue.movements_count}</TableCell>
                                            <TableCell className="text-right" onClick={(e) => e.stopPropagation()}>
                                                <ActionDropdown
                                                    actions={[
                                                        { label: t('inventory.view'), icon: Eye, href: `/goods-issues/${issue.id}` },
                                                        { label: t('inventory.edit'), icon: Pencil, href: `/goods-issues/${issue.id}/edit` },
                                                        { label: t('inventory.download_pdf'), icon: Download, href: `/goods-issues/${issue.id}/pdf`, external: true, target: '_blank' },
                                                    ]}
                                                />
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                            <div className="flex items-center justify-end border-t border-gray-100 px-4 py-3">
                                {issues.last_page > 1 ? (
                                    <Pagination links={issues.links} from={issues.from} to={issues.to} total={issues.total} className="w-full" />
                                ) : <span className="text-xs text-gray-500">{issues.total} {t('inventory.list_issues')}</span>}
                            </div>
                        </>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}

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
import StatCard from '@/Components/StatCard';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import { Plus, Archive, Pencil, Trash2, Users, Download, Eye, Search, X, FilePlus2, BookOpen } from 'lucide-react';
import ActionDropdown from '@/Components/ActionDropdown';
import EmptyState from '@/Components/EmptyState';
import SortableTableHead from '@/Components/SortableTableHead';
import type { Client, PaginatedData } from '@/types';

interface ClientRow extends Client {
    invoices_count: number;
    receivable: number | string;
    overdue: number | string;
    payable: number | string;
    last_invoice_at: string | null;
    foreign_open: { currency: string; open: number }[];
}

interface ClientsIndexProps {
    clients: PaginatedData<ClientRow>;
    archivedCount: number;
    tabCounts: { all_count: number; customers: number; suppliers: number; individuals: number };
    totals: { receivable: number; overdue: number; payable: number; debtors: number };
    cities: string[];
    filters: {
        search?: string;
        city?: string;
        per_page?: number;
        sort?: string;
        dir?: 'asc' | 'desc';
        type?: string;
    };
}

const PARTNER_TABS = [
    { value: '', count: 'all_count' },
    { value: 'customers', count: 'customers' },
    { value: 'suppliers', count: 'suppliers' },
    { value: 'individuals', count: 'individuals' },
] as const;

const initials = (name: string) =>
    name.split(/\s+/).filter(Boolean).map((p) => p.charAt(0)).join('').slice(0, 2).toUpperCase() || '?';

export default function ClientsIndex({ clients, archivedCount, tabCounts, totals, cities, filters }: ClientsIndexProps) {
    const { isActive } = useSubscription();
    const { t } = useTranslation();
    const [search, setSearch] = useState(filters.search || '');
    const [deleteClient, setDeleteClient] = useState<ClientRow | null>(null);

    const apply = (patch: Record<string, string | undefined>) => {
        const next: Record<string, string | undefined> = {
            search: filters.search, city: filters.city, type: filters.type, sort: filters.sort, dir: filters.dir,
            per_page: filters.per_page ? String(filters.per_page) : undefined,
            ...patch,
        };
        const params = Object.fromEntries(Object.entries(next).filter(([, v]) => v !== undefined && v !== '' && v !== '__all__')) as Record<string, string>;
        router.get('/clients', params, { preserveState: true, preserveScroll: true, replace: true });
    };

    // Search as you type, after a short pause
    useEffect(() => {
        if (search === (filters.search || '')) return;
        const id = setTimeout(() => apply({ search: search || undefined }), 400);
        return () => clearTimeout(id);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    const hasFilters = !!(filters.search || filters.city);
    const n = (v: number | string) => Number(v) || 0;

    return (
        <AppLayout>
            <Head title={t('clients.title')} />

            <div className="space-y-6">
                {/* Наслов и акции */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight text-gray-900">{t('clients.title')}</h1>
                        <p className="mt-1 text-sm text-gray-500">{t('clients.subtitle')}</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="ghost" className="text-gray-600" asChild>
                            <a href="/clients/export/csv" className="flex items-center gap-1.5"><Download className="h-4 w-4" />{t('general.export_csv')}</a>
                        </Button>
                        <Button asChild={isActive} disabled={!isActive}>
                            {isActive ? (
                                <Link href="/clients/create" className="flex items-center gap-1.5"><Plus className="h-4 w-4" />{t('clients.add_client')}</Link>
                            ) : (
                                <span className="flex items-center gap-1.5"><Plus className="h-4 w-4" />{t('clients.add_client')}</span>
                            )}
                        </Button>
                    </div>
                </div>

                {/* Салда кон сите партнери */}
                <div className="grid grid-cols-2 gap-4 xl:grid-cols-4">
                    <StatCard label={t('clients.list_receivable')} value={formatNumber(totals.receivable, 2)} unit="MKD"
                        note={t('clients.list_debtors', { count: String(totals.debtors) })}
                        onClick={totals.receivable > 0 ? () => apply({ type: 'customers', sort: 'receivable', dir: 'desc' }) : undefined} />
                    <StatCard label={t('clients.list_overdue')} value={formatNumber(totals.overdue, 2)} unit="MKD" tone={totals.overdue > 0 ? 'alert' : undefined}
                        note={totals.overdue > 0 ? undefined : t('clients.list_overdue_none')}
                        onClick={totals.overdue > 0 ? () => router.get('/invoices', { status: 'due' }) : undefined} />
                    <StatCard label={t('clients.list_payable')} value={formatNumber(totals.payable, 2)} unit="MKD" note={t('clients.list_payable_note')}
                        onClick={totals.payable > 0 ? () => apply({ type: 'suppliers', sort: 'payable', dir: 'desc' }) : undefined} />
                    <StatCard label={t('clients.list_partners')} value={String(tabCounts.all_count)}
                        note={t('clients.list_partners_note', { customers: String(tabCounts.customers), suppliers: String(tabCounts.suppliers) })} />
                </div>

                <section className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    {/* Купувачи / Добавувачи / Физички лица */}
                    <div className="flex items-center gap-1 overflow-x-auto border-b border-gray-100 px-3 pt-2">
                        {PARTNER_TABS.map((tab) => {
                            const active = (filters.type || '') === tab.value;
                            return (
                                <button key={tab.value || 'all'} type="button" onClick={() => apply({ type: tab.value || undefined })}
                                    className={cn('-mb-px flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-2.5 text-sm transition-colors',
                                        active ? 'border-blue-600 font-medium text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-800')}>
                                    {t(`partners.tab_${tab.value || 'all'}`)}
                                    <span className={cn('rounded-full px-1.5 text-xs tabular-nums', active ? 'bg-gray-900 text-white' : 'bg-gray-100 text-gray-600')}>
                                        {tabCounts[tab.count]}
                                    </span>
                                </button>
                            );
                        })}
                        {archivedCount > 0 && (
                            <Link href="/clients/archived" className="ml-auto flex shrink-0 items-center gap-1.5 px-3 py-2.5 text-sm text-gray-400 hover:text-gray-700">
                                <Archive className="h-3.5 w-3.5" />{t('clients.archived_link')} <span className="tabular-nums">{archivedCount}</span>
                            </Link>
                        )}
                    </div>

                    {/* Пребарување и град */}
                    <div className="flex flex-wrap items-center gap-2 border-b border-gray-100 bg-gray-50/60 px-4 py-3">
                        <div className="relative w-full sm:w-72 sm:shrink-0">
                            <Search className="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-gray-400" />
                            <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('clients.search_partner')} className="h-9 bg-white pl-9" />
                        </div>
                        {cities.length > 0 && (
                            <div className="w-full sm:w-52 sm:shrink-0">
                                <Select value={filters.city || '__all__'} onValueChange={(v) => apply({ city: v })}>
                                    <SelectTrigger className="h-9 bg-white"><SelectValue placeholder={t('clients.all_cities')} /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="__all__">{t('clients.all_cities')}</SelectItem>
                                        {cities.map((c) => <SelectItem key={c} value={c}>{c}</SelectItem>)}
                                    </SelectContent>
                                </Select>
                            </div>
                        )}
                        {hasFilters && (
                            <Button type="button" variant="ghost" size="sm" className="h-9 text-gray-500" onClick={() => { setSearch(''); apply({ search: undefined, city: undefined }); }}>
                                <X className="mr-1 h-4 w-4" />{t('clients.clear_filters')}
                            </Button>
                        )}
                    </div>

                    {clients.data.length === 0 ? (
                        <EmptyState
                            icon={Users}
                            title={t('clients.no_clients')}
                            description={hasFilters ? undefined : t('clients.add_first_client_description')}
                            action={hasFilters ? undefined : { label: t('clients.add_client'), href: '/clients/create' }}
                        />
                    ) : (
                        <>
                            <Table>
                                <TableHeader>
                                    <TableRow className="hover:bg-transparent">
                                        <SortableTableHead column="company" currentSort={filters.sort} currentDirection={filters.dir} baseUrl="/clients">
                                            {t('clients.col_partner')}
                                        </SortableTableHead>
                                        <TableHead className="hidden lg:table-cell">{t('clients.contact')}</TableHead>
                                        <TableHead className="hidden md:table-cell">{t('clients.tax_number')}</TableHead>
                                        <SortableTableHead column="last_invoice_at" currentSort={filters.sort} currentDirection={filters.dir} baseUrl="/clients" className="hidden xl:table-cell">
                                            {t('clients.col_last_invoice')}
                                        </SortableTableHead>
                                        <SortableTableHead column="receivable" currentSort={filters.sort} currentDirection={filters.dir} baseUrl="/clients" className="text-right">
                                            {t('clients.col_owes')}
                                        </SortableTableHead>
                                        <SortableTableHead column="payable" currentSort={filters.sort} currentDirection={filters.dir} baseUrl="/clients" className="hidden text-right sm:table-cell">
                                            {t('clients.col_we_owe')}
                                        </SortableTableHead>
                                        <TableHead className="w-12"><span className="sr-only">{t('clients.actions')}</span></TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {clients.data.map((client) => {
                                        const title = client.company || client.name;
                                        const receivable = n(client.receivable);
                                        const overdue = n(client.overdue);
                                        const payable = n(client.payable);
                                        return (
                                            <TableRow key={client.id}>
                                                <TableCell>
                                                    <div className="flex items-center gap-3">
                                                        <span className="hidden h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gray-100 text-xs font-semibold text-gray-600 sm:flex">
                                                            {initials(title)}
                                                        </span>
                                                        <div className="min-w-0">
                                                            <Link href={`/clients/${client.id}`} className="block max-w-[150px] truncate text-sm font-medium text-gray-900 hover:text-blue-600 sm:max-w-[260px]">{title}</Link>
                                                            <p className="flex max-w-[150px] items-center gap-1.5 truncate text-xs text-gray-500 sm:max-w-[260px]">
                                                                {client.partner_type && client.partner_type !== 'customer' && (
                                                                    <span className="shrink-0 rounded border border-gray-200 px-1 text-[10px] font-medium text-gray-600">{t(`partners.type_${client.partner_type}`)}</span>
                                                                )}
                                                                <span className="truncate">{[client.company ? client.name : null, client.city].filter(Boolean).join(', ')}</span>
                                                            </p>
                                                        </div>
                                                    </div>
                                                </TableCell>
                                                <TableCell className="hidden max-w-[220px] lg:table-cell">
                                                    {client.email && <p className="truncate text-sm text-gray-600">{client.email}</p>}
                                                    {client.phone && <p className="text-xs text-gray-400">{client.phone}</p>}
                                                    {!client.email && !client.phone && <span className="text-sm text-gray-300">—</span>}
                                                </TableCell>
                                                <TableCell className="hidden whitespace-nowrap text-sm tabular-nums text-gray-600 md:table-cell">{client.tax_number || <span className="text-gray-300">—</span>}</TableCell>
                                                <TableCell className="hidden whitespace-nowrap xl:table-cell">
                                                    {client.last_invoice_at ? (
                                                        <>
                                                            <p className="text-sm text-gray-600">{formatDate(client.last_invoice_at)}</p>
                                                            <p className="text-xs text-gray-400">{client.invoices_count} {t('clients.invoices_count').toLowerCase()}</p>
                                                        </>
                                                    ) : <span className="text-sm text-gray-300">—</span>}
                                                </TableCell>
                                                <TableCell className="whitespace-nowrap text-right">
                                                    {receivable > 0.009 ? (
                                                        <>
                                                            <p className="text-sm font-medium tabular-nums text-gray-900">{formatNumber(receivable, 2)} <span className="text-xs font-normal text-gray-400">MKD</span></p>
                                                            {overdue > 0.009 && <p className="text-xs font-medium tabular-nums text-red-600">{t('clients.col_overdue_part', { amount: formatNumber(overdue, 2) })}</p>}
                                                        </>
                                                    ) : client.foreign_open.length === 0 && <span className="text-sm text-gray-300">—</span>}
                                                    {client.foreign_open.map((f) => (
                                                        <p key={f.currency} className="text-xs tabular-nums text-gray-600">{formatNumber(f.open, 2)} {f.currency}</p>
                                                    ))}
                                                </TableCell>
                                                <TableCell className="hidden whitespace-nowrap text-right sm:table-cell">
                                                    {payable > 0.009
                                                        ? <span className="text-sm font-medium tabular-nums text-gray-900">{formatNumber(payable, 2)} <span className="text-xs font-normal text-gray-400">MKD</span></span>
                                                        : <span className="text-sm text-gray-300">—</span>}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <ActionDropdown
                                                        actions={[
                                                            { label: t('clients.view'), icon: Eye, href: `/clients/${client.id}` },
                                                            { label: t('clients.card_pdf'), icon: BookOpen, href: `/clients/${client.id}/card.pdf`, external: true, target: '_blank' },
                                                            { label: t('invoices.new_invoice'), icon: FilePlus2, href: `/invoices/create?client_id=${client.id}`, disabled: !isActive },
                                                            { label: t('clients.edit'), icon: Pencil, href: `/clients/${client.id}/edit`, disabled: !isActive },
                                                            { label: t('clients.archive'), icon: Trash2, onClick: () => setDeleteClient(client), variant: 'destructive', disabled: !isActive },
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
                                {clients.last_page > 1 ? (
                                    <Pagination links={clients.links} from={clients.from} to={clients.to} total={clients.total} />
                                ) : (
                                    <span className="text-xs text-gray-500">{clients.total} {t('clients.list_partners').toLowerCase()}</span>
                                )}
                            </div>
                        </>
                    )}
                </section>
            </div>

            <DeleteConfirmDialog
                open={!!deleteClient}
                onOpenChange={() => setDeleteClient(null)}
                title={t('clients.archive_title')}
                description={t('clients.archive_description')}
                deleteUrl={deleteClient ? `/clients/${deleteClient.id}` : ''}
            />
        </AppLayout>
    );
}

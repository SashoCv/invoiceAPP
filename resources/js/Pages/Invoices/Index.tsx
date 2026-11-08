import { useEffect, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { useSubscription } from '@/hooks/use-subscription';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Badge } from '@/Components/ui/badge';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import Pagination from '@/Components/Pagination';
import DeleteConfirmDialog from '@/Components/DeleteConfirmDialog';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import { Plus, Eye, Copy, Pencil, Trash2, FileText, RotateCcw, Download, RefreshCw, Printer, Calculator, FileCode2, ArrowLeft, ChevronDown, FileClock, FileMinus, FilePlus, Search, CalendarDays, X } from 'lucide-react';
import ActionDropdown from '@/Components/ActionDropdown';
import EmptyState from '@/Components/EmptyState';
import StatCard from '@/Components/StatCard';
import SortableTableHead from '@/Components/SortableTableHead';
import type { Invoice, Client, PaginatedData } from '@/types';
import { DateInput } from '@/Components/ui/date-input';

interface InvoicesIndexProps {
    invoices: PaginatedData<Invoice>;
    clients: Client[];
    showDeleted: boolean;
    summary: { currency: string; count: number; invoiced: number; paid: number; open: number; overdue: number }[];
    counts: { all_count: number; draft: number; open: number; due: number; paid: number; cancelled: number } | null;
    filters: {
        invoice?: string;
        client?: string;
        status?: string;
        date_from?: string;
        date_to?: string;
        per_page?: number;
        sort?: string;
        dir?: 'asc' | 'desc';
    };
}

const statusVariants: Record<string, 'success' | 'info' | 'gray' | 'destructive' | 'warning'> = {
    draft: 'gray',
    sent: 'info',
    paid: 'success',
    overdue: 'destructive',
    cancelled: 'gray',
};

/** Still to collect: nothing once marked paid, otherwise total less the allocated payments */
const remainingOf = (invoice: Invoice) =>
    invoice.status === 'paid' ? 0 : Math.max(0, Number(invoice.total) - Number((invoice as { paid_amount?: number | string }).paid_amount ?? 0));

/** Filters may hold d.m.Y (older links) — date inputs need Y-m-d */
const toIso = (v?: string) => (v && /^\d{2}\.\d{2}\.\d{4}$/.test(v) ? v.split('.').reverse().join('-') : v || '');

export default function InvoicesIndex({ invoices, clients, showDeleted, summary = [], counts = null, filters }: InvoicesIndexProps) {
    const { t } = useTranslation();
    const { isActive } = useSubscription();
    const [invoiceSearch, setInvoiceSearch] = useState(filters.invoice || '');
    const [clientFilter, setClientFilter] = useState(filters.client || '__all__');
    const [deleteInvoice, setDeleteInvoice] = useState<Invoice | null>(null);
    const [forceDeleteInvoice, setForceDeleteInvoice] = useState<Invoice | null>(null);

    // Status change dialog
    const [statusInvoice, setStatusInvoice] = useState<Invoice | null>(null);
    const [newStatus, setNewStatus] = useState('');

    const openStatusDialog = (invoice: Invoice) => {
        setStatusInvoice(invoice);
        setNewStatus(invoice.status === 'draft' ? 'sent' : invoice.status === 'paid' ? 'paid' : 'sent');
    };

    const submitStatusChange = () => {
        if (!statusInvoice) return;
        router.patch(`/invoices/${statusInvoice.id}/status`, { status: newStatus }, {
            preserveScroll: true,
            onSuccess: () => setStatusInvoice(null),
        });
    };

    // Send email dialog
    const [sendInvoice, setSendInvoice] = useState<Invoice | null>(null);
    const [sendForm, setSendForm] = useState({ to: '', subject: '', body: '' });
    const [sendErrors, setSendErrors] = useState<Record<string, string>>({});
    const [sendLoading, setSendLoading] = useState(false);

    const openSendDialog = (invoice: Invoice) => {
        setSendInvoice(invoice);
        setSendForm({
            to: invoice.client?.email || '',
            subject: `${t('invoices.invoice')} ${invoice.invoice_number}`,
            body: t('invoices.email_default_body').replace(/\\n/g, '\n'),
        });
        setSendErrors({});
    };

    const submitSend = () => {
        if (!sendInvoice) return;
        setSendLoading(true);
        router.post(`/invoices/${sendInvoice.id}/send`, sendForm, {
            preserveScroll: true,
            onSuccess: () => {
                setSendInvoice(null);
                setSendLoading(false);
            },
            onError: (errors) => {
                setSendErrors(errors);
                setSendLoading(false);
            },
        });
    };

    const apply = (patch: Record<string, string | undefined>) => {
        const next: Record<string, string | undefined> = {
            invoice: filters.invoice, client: filters.client, status: filters.status,
            date_from: filters.date_from, date_to: filters.date_to, sort: filters.sort, dir: filters.dir,
            per_page: filters.per_page ? String(filters.per_page) : undefined,
            ...patch,
        };
        const params = Object.fromEntries(Object.entries(next).filter(([, v]) => v !== undefined && v !== '' && v !== '__all__')) as Record<string, string>;
        if (showDeleted) params.deleted = '1';
        router.get('/invoices', params, { preserveState: true, preserveScroll: true, replace: true });
    };

    // Search as you type, after a short pause
    useEffect(() => {
        if (invoiceSearch === (filters.invoice || '')) return;
        const id = setTimeout(() => apply({ invoice: invoiceSearch || undefined }), 400);
        return () => clearTimeout(id);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [invoiceSearch]);

    const clearFilters = () => {
        setInvoiceSearch('');
        setClientFilter('__all__');
        router.get('/invoices', showDeleted ? { deleted: '1' } : {});
    };

    const handleRestore = (id: number) => {
        router.post(`/invoices/${id}/restore`);
    };

    const hasFilters = !!(filters.invoice || filters.client || filters.date_from || filters.date_to);
    const activeStatus = filters.status || '';
    const exportQuery = new URLSearchParams(
        Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== undefined && v !== '')) as Record<string, string>,
    ).toString();

    const quickFilters = [
        { value: '', label: t('invoices.filter_all'), count: counts?.all_count },
        { value: 'open', label: t('invoices.filter_open'), count: counts?.open },
        { value: 'due', label: t('invoices.filter_due'), count: counts?.due, alert: true },
        { value: 'draft', label: t('invoices.filter_draft'), count: counts?.draft },
        { value: 'paid', label: t('invoices.filter_paid'), count: counts?.paid },
        { value: 'cancelled', label: t('invoices.filter_cancelled'), count: counts?.cancelled },
    ];

    const main = summary[0];
    const others = summary.slice(1);
    const collectedPct = main && main.invoiced > 0 ? Math.round((main.paid / main.invoiced) * 100) : 0;
    const today = new Date(new Date().toDateString());

    const dueInfo = (invoice: Invoice) => {
        const remaining = remainingOf(invoice);
        if (!invoice.due_date || remaining <= 0.009 || ['draft', 'cancelled', 'paid'].includes(invoice.status)) return null;
        const days = Math.round((new Date(new Date(invoice.due_date).toDateString()).getTime() - today.getTime()) / 86400000);
        if (days < 0) return { text: t('invoices.days_late', { days: String(-days) }), late: true };
        if (days === 0) return { text: t('invoices.due_today'), late: false };
        return { text: t('invoices.due_in', { days: String(days) }), late: false };
    };

    return (
        <AppLayout>
            <Head title={t('invoices.title')} />

            <div className="space-y-6">
                {/* Наслов и акции */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight text-gray-900">{showDeleted ? t('invoices.trash') : t('invoices.title')}</h1>
                        <p className="mt-1 text-sm text-gray-500">{showDeleted ? t('invoices.trash_hint') : t('invoices.subtitle')}</p>
                    </div>
                    {showDeleted ? (
                        <Button variant="outline" asChild>
                            <Link href="/invoices" className="flex items-center gap-1.5"><ArrowLeft className="h-4 w-4" />{t('invoices.back_to_list')}</Link>
                        </Button>
                    ) : (
                        <div className="flex flex-wrap items-center gap-2">
                            <Button variant="ghost" className="text-gray-600" asChild>
                                <a href={`/invoices/export/csv?${exportQuery}`} className="flex items-center gap-1.5"><Download className="h-4 w-4" />{t('general.export_csv')}</a>
                            </Button>
                            {isActive && (
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button variant="outline" className="gap-1.5">{t('invoices.other_document')}<ChevronDown className="h-4 w-4 text-gray-400" /></Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end" className="w-56">
                                        <DropdownMenuItem asChild><Link href="/advance-invoices/create" className="flex items-center gap-2"><FileClock className="h-4 w-4 text-gray-500" />{t('documents.type_advance')}</Link></DropdownMenuItem>
                                        <DropdownMenuItem asChild><Link href="/invoice-notes/create?type=credit_note" className="flex items-center gap-2"><FileMinus className="h-4 w-4 text-gray-500" />{t('documents.type_credit_note')}</Link></DropdownMenuItem>
                                        <DropdownMenuItem asChild><Link href="/invoice-notes/create?type=debit_note" className="flex items-center gap-2"><FilePlus className="h-4 w-4 text-gray-500" />{t('documents.type_debit_note')}</Link></DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            )}
                            <Button asChild={isActive} disabled={!isActive}>
                                {isActive ? (
                                    <Link href="/invoices/create" className="flex items-center gap-1.5"><Plus className="h-4 w-4" />{t('invoices.new_invoice')}</Link>
                                ) : (
                                    <span className="flex items-center gap-1.5"><Plus className="h-4 w-4" />{t('invoices.new_invoice')}</span>
                                )}
                            </Button>
                        </div>
                    )}
                </div>

                {/* Збир на прикажаните фактури */}
                {!showDeleted && main && (
                    <div className="grid grid-cols-2 gap-4 xl:grid-cols-4">
                        <StatCard label={t('invoices.summary_invoiced')} value={formatNumber(main.invoiced, 2)} unit={main.currency} note={t('invoices.summary_docs', { count: String(main.count) })} />
                        <StatCard label={t('invoices.summary_collected')} value={formatNumber(main.paid, 2)} unit={main.currency} note={t('invoices.summary_of_invoiced', { percent: String(collectedPct) })}>
                            <div className="mt-3 h-1.5 rounded-full bg-gray-100"><div className="h-1.5 rounded-full bg-blue-600" style={{ width: `${collectedPct}%` }} /></div>
                        </StatCard>
                        <StatCard label={t('invoices.summary_open')} value={formatNumber(main.open, 2)} unit={main.currency} note={t('invoices.summary_hint')} onClick={() => apply({ status: 'open' })} />
                        <StatCard label={t('invoices.summary_overdue')} value={formatNumber(main.overdue, 2)} unit={main.currency} tone={main.overdue > 0 ? 'alert' : undefined}
                            note={main.overdue > 0 ? t('invoices.filter_due') + ` · ${counts?.due ?? 0}` : t('invoices.summary_overdue_none')} onClick={main.overdue > 0 ? () => apply({ status: 'due' }) : undefined} />
                    </div>
                )}
                {!showDeleted && others.length > 0 && (
                    <div className="-mt-2 flex flex-wrap gap-x-5 gap-y-1 text-xs text-gray-500">
                        {others.map((o) => (
                            <span key={o.currency}>
                                <span className="font-medium text-gray-700">{o.currency}</span>: {t('invoices.summary_invoiced').toLowerCase()} {formatNumber(o.invoiced, 2)}, {t('invoices.summary_open').toLowerCase()} {formatNumber(o.open, 2)}
                                {o.overdue > 0 && <span className="text-red-600">, {t('invoices.summary_overdue').toLowerCase()} {formatNumber(o.overdue, 2)}</span>}
                            </span>
                        ))}
                    </div>
                )}

                {/* Листа */}
                <section className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    {/* Брзи филтри по статус */}
                    {!showDeleted && (
                        <div className="flex items-center gap-1 overflow-x-auto border-b border-gray-100 px-3 pt-2">
                            {quickFilters.map((f) => {
                                const active = activeStatus === f.value;
                                return (
                                    <button key={f.value || 'all'} type="button" onClick={() => apply({ status: f.value || undefined })}
                                        className={cn('-mb-px flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-2.5 text-sm transition-colors',
                                            active ? 'border-blue-600 font-medium text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-800')}>
                                        {f.label}
                                        {f.count !== undefined && (
                                            <span className={cn('rounded-full px-1.5 text-xs tabular-nums',
                                                f.alert && f.count > 0 ? 'bg-red-50 text-red-700' : active ? 'bg-gray-900 text-white' : 'bg-gray-100 text-gray-600')}>{f.count}</span>
                                        )}
                                    </button>
                                );
                            })}
                            <Link href="/invoices?deleted=1" className="ml-auto flex shrink-0 items-center gap-1.5 px-3 py-2.5 text-sm text-gray-400 hover:text-gray-700">
                                <Trash2 className="h-3.5 w-3.5" />{t('invoices.trash')}
                            </Link>
                        </div>
                    )}

                    {/* Пребарување и филтри */}
                    <div className="flex flex-wrap items-center gap-2 border-b border-gray-100 bg-gray-50/60 px-4 py-3">
                        <div className="relative w-full sm:w-64 sm:shrink-0">
                            <Search className="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-gray-400" />
                            <Input value={invoiceSearch} onChange={(e) => setInvoiceSearch(e.target.value)} placeholder={t('invoices.search_number')} className="h-9 bg-white pl-9" />
                        </div>
                        <div className="w-full sm:w-60 sm:shrink-0">
                            <Select value={clientFilter} onValueChange={(v) => { setClientFilter(v); apply({ client: v === '__all__' ? undefined : v }); }}>
                                <SelectTrigger className="h-9 bg-white"><SelectValue placeholder={t('invoices.client_all')} /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="__all__">{t('invoices.client_all')}</SelectItem>
                                    {clients.map((c) => <SelectItem key={c.id} value={c.id.toString()}>{c.company || c.name}</SelectItem>)}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="flex w-full items-center gap-1.5 rounded-md border border-input bg-white px-2 sm:w-auto sm:shrink-0">
                            <CalendarDays className="h-4 w-4 shrink-0 text-gray-400" />
                            <DateInput wrapperClassName="w-40"  value={toIso(filters.date_from)} onChange={(e) => apply({ date_from: e.target.value || undefined })} aria-label={t('invoices.date_from')}
                                className="h-[34px] min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-gray-700 focus:outline-none focus:ring-0 sm:w-[128px] sm:flex-none" />
                            <span className="text-gray-300">–</span>
                            <DateInput wrapperClassName="w-40"  value={toIso(filters.date_to)} onChange={(e) => apply({ date_to: e.target.value || undefined })} aria-label={t('invoices.date_to')}
                                className="h-[34px] min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-gray-700 focus:outline-none focus:ring-0 sm:w-[128px] sm:flex-none" />
                        </div>
                        {hasFilters && (
                            <Button type="button" variant="ghost" size="sm" className="h-9 text-gray-500" onClick={clearFilters}>
                                <X className="mr-1 h-4 w-4" />{t('invoices.clear_filters')}
                            </Button>
                        )}
                    </div>

                    {invoices.data.length === 0 ? (
                        <EmptyState
                            icon={FileText}
                            title={showDeleted ? t('invoices.no_deleted_invoices') : t('invoices.no_invoices')}
                            description={!showDeleted && !hasFilters && !activeStatus ? t('invoices.create_first_description') : undefined}
                            action={!showDeleted && !hasFilters && !activeStatus ? { label: t('invoices.new_invoice'), href: '/invoices/create' } : undefined}
                        />
                    ) : (
                        <>
                            <Table>
                                <TableHeader>
                                    <TableRow className="hover:bg-transparent">
                                        <SortableTableHead column="invoice_number" currentSort={filters.sort} currentDirection={filters.dir} baseUrl="/invoices">
                                            {t('invoices.invoice')}
                                        </SortableTableHead>
                                        <TableHead className="hidden md:table-cell">{t('invoices.client')}</TableHead>
                                        <SortableTableHead column="issue_date" currentSort={filters.sort} currentDirection={filters.dir} baseUrl="/invoices" className="hidden lg:table-cell">
                                            {t('invoices.date')}
                                        </SortableTableHead>
                                        <SortableTableHead column="due_date" currentSort={filters.sort} currentDirection={filters.dir} baseUrl="/invoices" className="hidden lg:table-cell">
                                            {t('invoices.due')}
                                        </SortableTableHead>
                                        <SortableTableHead column="total" currentSort={filters.sort} currentDirection={filters.dir} baseUrl="/invoices" className="text-right">
                                            {t('invoices.amount')}
                                        </SortableTableHead>
                                        <TableHead className="hidden sm:table-cell">{t('invoices.status')}</TableHead>
                                        <TableHead className="w-12"><span className="sr-only">{t('invoices.actions')}</span></TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {invoices.data.map((invoice) => {
                                        const docType = (invoice as { document_type?: string }).document_type;
                                        const efaktura = (invoice as { efaktura_status?: string | null }).efaktura_status;
                                        const remaining = remainingOf(invoice);
                                        const currency = invoice.currency || 'MKD';
                                        const due = dueInfo(invoice);
                                        const partly = remaining > 0.009 && remaining < Number(invoice.total) - 0.009 && invoice.status !== 'paid';
                                        return (
                                            <TableRow key={invoice.id} className="group">
                                                <TableCell className="whitespace-nowrap">
                                                    <Link href={`/invoices/${invoice.id}`} className="font-medium text-gray-900 hover:text-blue-600">{invoice.invoice_number}</Link>
                                                    {docType && docType !== 'invoice' && (
                                                        <span className="ml-1.5 rounded border border-gray-200 px-1 text-[10px] font-medium text-gray-600" title={t(`documents.type_${docType}`)}>{t(`documents.short_${docType}`)}</span>
                                                    )}
                                                    {efaktura && (
                                                        <span className="ml-1 rounded border border-blue-200 px-1 text-[10px] font-medium text-blue-700" title={t('efaktura.title')}>е-Ф</span>
                                                    )}
                                                    <p className="max-w-[150px] truncate text-xs text-gray-500 md:hidden">{invoice.client?.company || invoice.client?.name}</p>
                                                    <Badge variant={statusVariants[invoice.status] || 'gray'} className="mt-1 sm:hidden">{t(`invoices.status_${invoice.status}`)}</Badge>
                                                </TableCell>
                                                <TableCell className="hidden max-w-[260px] md:table-cell">
                                                    <p className="truncate text-sm text-gray-900">{invoice.client?.company || invoice.client?.name || '-'}</p>
                                                    {invoice.client?.tax_number && <p className="text-xs text-gray-400">{invoice.client.tax_number}</p>}
                                                </TableCell>
                                                <TableCell className="hidden whitespace-nowrap text-sm text-gray-600 lg:table-cell">{formatDate(invoice.issue_date)}</TableCell>
                                                <TableCell className="hidden whitespace-nowrap lg:table-cell">
                                                    <p className="text-sm text-gray-600">{invoice.due_date ? formatDate(invoice.due_date) : '-'}</p>
                                                    {due && <p className={cn('text-xs', due.late ? 'font-medium text-red-600' : 'text-gray-400')}>{due.text}</p>}
                                                </TableCell>
                                                <TableCell className="whitespace-nowrap text-right">
                                                    <p className="text-sm font-medium tabular-nums text-gray-900">
                                                        {formatNumber(Number(invoice.total), 2)} <span className="text-xs font-normal text-gray-400">{currency}</span>
                                                    </p>
                                                    {partly && <p className="text-xs tabular-nums text-gray-500">{t('invoices.remaining', { amount: formatNumber(remaining, 2) })}</p>}
                                                </TableCell>
                                                <TableCell className="hidden sm:table-cell">
                                                    <Badge variant={statusVariants[invoice.status] || 'gray'}>{t(`invoices.status_${invoice.status}`)}</Badge>
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    {showDeleted ? (
                                                        <div className="flex items-center justify-end gap-1">
                                                            <Button variant="ghost" size="icon" onClick={() => handleRestore(invoice.id)} title={t('invoices.restore')}>
                                                                <RotateCcw className="h-4 w-4 text-gray-600" />
                                                            </Button>
                                                            <Button variant="ghost" size="icon" onClick={() => setForceDeleteInvoice(invoice)} title={t('invoices.delete_permanently')}>
                                                                <Trash2 className="h-4 w-4 text-destructive" />
                                                            </Button>
                                                        </div>
                                                    ) : (
                                                    <ActionDropdown
                                                        actions={[
                                                            {
                                                                label: t('invoices.view'),
                                                                icon: Eye,
                                                                href: `/invoices/${invoice.id}/pdf/preview`,
                                                                external: true,
                                                                target: '_blank',
                                                            },
                                                            // Се менува и брише само нацрт; издадена фактура: сторно / книжно одобрение
                                                            ...(invoice.status === 'draft' ? [{
                                                                label: t('invoices.edit_invoice'),
                                                                icon: Pencil,
                                                                href: `/invoices/${invoice.id}/edit`,
                                                                disabled: !isActive,
                                                            }] : []),
                                                            {
                                                                label: t('invoices.duplicate'),
                                                                icon: Copy,
                                                                href: `/invoices/${invoice.id}/duplicate`,
                                                                disabled: !isActive,
                                                            },
                                                            {
                                                                label: t('invoices.download_pdf'),
                                                                icon: Download,
                                                                href: `/invoices/${invoice.id}/pdf`,
                                                                external: true,
                                                            },
                                                            {
                                                                label: t('invoices.print_pdf'),
                                                                icon: Printer,
                                                                href: `/invoices/${invoice.id}/pdf/preview`,
                                                                external: true,
                                                                target: '_blank',
                                                            },
                                                            {
                                                                label: t('invoices.output_calculation'),
                                                                icon: Calculator,
                                                                href: `/invoices/${invoice.id}/output-calculation/preview`,
                                                                external: true,
                                                                target: '_blank',
                                                            },
                                                            // е-Фактура и статус само за издадена (нацртот прво се издава; откажаната е конечна)
                                                            ...(invoice.status !== 'draft' && invoice.status !== 'cancelled' ? [{
                                                                label: (invoice as { efaktura_status?: string | null }).efaktura_status ? t('efaktura.open') : t('efaktura.make'),
                                                                icon: FileCode2,
                                                                onClick: () => ((invoice as { efaktura_status?: string | null }).efaktura_status
                                                                    ? router.visit('/e-invoices')
                                                                    : router.post('/e-invoices', { ids: [invoice.id] })),
                                                                disabled: !isActive,
                                                            }] : []),
                                                            ...(invoice.status !== 'cancelled' ? [{
                                                                label: invoice.status === 'draft' ? t('invoices.issue') : t('invoices.change_status'),
                                                                icon: RefreshCw,
                                                                onClick: () => openStatusDialog(invoice),
                                                                disabled: !isActive,
                                                            }] : []),
                                                            // TODO: Enable when email sending is implemented
                                                            // {
                                                            //     label: t('invoices.send_invoice'),
                                                            //     icon: Send,
                                                            //     onClick: () => openSendDialog(invoice),
                                                            //     disabled: !isActive,
                                                            // },
                                                            ...(invoice.status === 'draft' ? [{
                                                                label: t('invoices.delete'),
                                                                icon: Trash2,
                                                                onClick: () => setDeleteInvoice(invoice),
                                                                variant: 'destructive' as const,
                                                                disabled: !isActive,
                                                            }] : []),
                                                        ]}
                                                    />
                                                    )}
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
                                        <SelectContent>{[10, 25, 50, 100].map((n) => <SelectItem key={n} value={String(n)}>{n}</SelectItem>)}</SelectContent>
                                    </Select>
                                </div>
                                {invoices.last_page > 1 ? (
                                    <Pagination links={invoices.links} from={invoices.from} to={invoices.to} total={invoices.total} />
                                ) : (
                                    <span className="text-xs text-gray-500">{invoices.total} {t('invoices.title').toLowerCase()}</span>
                                )}
                            </div>
                        </>
                    )}
                </section>
            </div>

            <DeleteConfirmDialog
                open={!!deleteInvoice}
                onOpenChange={() => setDeleteInvoice(null)}
                title={t('invoices.delete_invoice')}
                description={t('invoices.delete_confirm')}
                deleteUrl={deleteInvoice ? `/invoices/${deleteInvoice.id}` : ''}
            />

            <DeleteConfirmDialog
                open={!!forceDeleteInvoice}
                onOpenChange={() => setForceDeleteInvoice(null)}
                title={t('invoices.delete_permanently')}
                description={t('invoices.delete_permanently_confirm')}
                deleteUrl={forceDeleteInvoice ? `/invoices/${forceDeleteInvoice.id}/force-delete` : ''}
            />

            {/* Change Status Dialog */}
            <Dialog open={!!statusInvoice} onOpenChange={() => setStatusInvoice(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('invoices.change_status')}</DialogTitle>
                        <DialogDescription>
                            {statusInvoice?.invoice_number}
                        </DialogDescription>
                    </DialogHeader>
                    <div>
                        <Label className="mb-2 block">{t('invoices.status')}</Label>
                        <Select value={newStatus} onValueChange={setNewStatus}>
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {/* Нацрт: издади или откажи. Издадена: рачно „платена“ или назад во „издадена“.
                                    Откажување на издадена = сторно (од деталите на фактурата). */}
                                {statusInvoice?.status === 'draft' ? (
                                    <>
                                        <SelectItem value="sent">{t('invoices.status_issue_option')}</SelectItem>
                                        <SelectItem value="cancelled">{t('invoices.status_cancelled')}</SelectItem>
                                    </>
                                ) : (
                                    <>
                                        <SelectItem value="sent">{t('invoices.status_sent')}</SelectItem>
                                        <SelectItem value="paid">{t('invoices.status_paid')}</SelectItem>
                                    </>
                                )}
                            </SelectContent>
                        </Select>
                    </div>
                    <DialogFooter className="gap-2 sm:gap-0">
                        <Button variant="outline" onClick={() => setStatusInvoice(null)}>
                            {t('general.cancel')}
                        </Button>
                        <Button onClick={submitStatusChange}>
                            {t('general.save')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* TODO: Send Email Dialog - Enable when email sending is implemented */}
        </AppLayout>
    );
}

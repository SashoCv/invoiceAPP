import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import Pagination from '@/Components/Pagination';
import { EF_TONE } from '@/Components/EFakturaCard';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Checkbox } from '@/Components/ui/checkbox';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate, formatNumber, formatDateTime } from '@/lib/utils';
import { AlertTriangle, Download, FileCode2, FileJson, FileText, MoreHorizontal, QrCode, RefreshCw, Send, Settings } from 'lucide-react';
import type { PaginatedData } from '@/types';
import { DateInput } from '@/Components/ui/date-input';

interface Row {
    id: number; invoice_number: string; issue_date: string; total: number; currency: string;
    efaktura_status: string | null; efaktura_status_code: string | null; efaktura_id: string | null; efaktura_qr_link: string | null;
    efaktura_error: string | null; efaktura_sent_at: string | null;
    client: { name: string; company: string | null; tax_number: string | null } | null;
}
interface Incoming { id: number; supplier_name: string; invoice_number: string | null; date: string; amount: number; currency: string; efaktura_euid: string; efaktura_status_code: string | null }
interface Props {
    invoices: PaginatedData<Row>;
    tab: string;
    counts: Record<string, number>;
    filters: { search?: string };
    ujp: { ready: boolean; environment: string | null; last_sync_at: string | null };
    incoming: Incoming[];
}

const TABS = ['all', 'ready', 'sent', 'accepted', 'rejected', 'cancelled', 'none'];
const today = () => new Date().toISOString().slice(0, 10);
const monthAgo = () => new Date(Date.now() - 30 * 864e5).toISOString().slice(0, 10);

export default function EInvoicesIndex({ invoices, tab, counts, filters, ujp, incoming }: Props) {
    const { t } = useTranslation();
    const [selected, setSelected] = useState<number[]>([]);
    const [search, setSearch] = useState(filters.search ?? '');
    const [from, setFrom] = useState(monthAgo());
    const [to, setTo] = useState(today());
    const toggle = (id: number) => setSelected((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]));
    const allIds = invoices.data.map((i) => i.id);
    const sendable = invoices.data.filter((r) => selected.includes(r.id) && (!r.efaktura_id || r.efaktura_status === 'rejected')).map((r) => r.id);
    const setStatus = (r: Row, status: string | null) => router.put(`/e-invoices/${r.id}`, { efaktura_status: status, efaktura_id: r.efaktura_id }, { preserveScroll: true });

    return (
        <AppLayout>
            <Head title={t('efaktura.nav')} />
            <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900">{t('efaktura.nav')}</h1>
                    <p className="mt-1 max-w-3xl text-sm text-gray-500">{t('efaktura.page_hint')}</p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {ujp.ready && <Button variant="outline" onClick={() => router.post('/e-invoices/refresh', {}, { preserveScroll: true })}><RefreshCw className="mr-2 h-4 w-4" />{t('efaktura.refresh')}</Button>}
                    {tab === 'none' && (
                        <Button variant="outline" disabled={selected.length === 0} onClick={() => router.post('/e-invoices', { ids: selected }, { onSuccess: () => setSelected([]) })}>
                            <FileCode2 className="mr-2 h-4 w-4" />{t('efaktura.make_selected', { count: String(selected.length) })}
                        </Button>
                    )}
                    <Button disabled={!ujp.ready || sendable.length === 0} onClick={() => router.post('/e-invoices/send', { ids: sendable }, { preserveScroll: true, onSuccess: () => setSelected([]) })}
                        title={!ujp.ready ? t('efaktura.not_configured') : undefined}>
                        <Send className="mr-2 h-4 w-4" />{t('efaktura.send_selected', { count: String(sendable.length) })}
                    </Button>
                </div>
            </div>

            {!ujp.ready ? (
                <div className="mb-4 flex flex-wrap items-center gap-2 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                    <AlertTriangle className="h-4 w-4" />{t('efaktura.not_configured')}
                    <Link href="/settings/efaktura" className="ml-auto inline-flex items-center gap-1 font-medium underline"><Settings className="h-4 w-4" />{t('efaktura.nav_settings')}</Link>
                </div>
            ) : (
                <p className="mb-4 text-xs text-gray-500">
                    {t('efaktura.connected', { env: ujp.environment === 'production' ? t('efaktura.env_production') : t('efaktura.env_test') })}
                    {ujp.last_sync_at ? ` · ${t('efaktura.last_sync')}: ${formatDateTime(ujp.last_sync_at)}` : ''}
                </p>
            )}

            <div className="mb-4 flex flex-wrap items-end justify-between gap-3 border-b border-gray-200">
                <div className="flex flex-wrap">
                    {TABS.map((x) => (
                        <Link key={x} href="/e-invoices" data={{ tab: x }}
                            className={cn('border-b-2 px-3 py-2 text-sm font-medium', tab === x ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700')}>
                            {t(`efaktura.tab_${x}`)} <span className="ml-1 rounded bg-gray-100 px-1.5 text-xs text-gray-600">{counts[x] ?? 0}</span>
                        </Link>
                    ))}
                </div>
                <form className="pb-2" onSubmit={(e) => { e.preventDefault(); router.get('/e-invoices', { tab, search }, { preserveState: true }); }}>
                    <Input className="h-8 w-56" placeholder={t('efaktura.search')} value={search} onChange={(e) => setSearch(e.target.value)} />
                </form>
            </div>

            <Card className="mb-8">
                <CardContent className="p-0">
                    {invoices.data.length === 0 ? (
                        <div className="py-12 text-center text-gray-500">{tab === 'all' ? t('efaktura.empty_all') : t('efaktura.empty')}</div>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="w-8">
                                        <Checkbox checked={selected.length > 0 && allIds.every((id) => selected.includes(id))} onCheckedChange={(v) => setSelected(v ? allIds : [])} />
                                    </TableHead>
                                    <TableHead>{t('efaktura.invoice')}</TableHead>
                                    <TableHead>{t('efaktura.date')}</TableHead>
                                    <TableHead>{t('efaktura.buyer')}</TableHead>
                                    <TableHead className="text-right">{t('efaktura.total')}</TableHead>
                                    <TableHead>{t('efaktura.status')}</TableHead>
                                    <TableHead>EUID</TableHead>
                                    <TableHead className="w-36" />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {invoices.data.map((r) => (
                                    <TableRow key={r.id}>
                                        <TableCell><Checkbox checked={selected.includes(r.id)} onCheckedChange={() => toggle(r.id)} /></TableCell>
                                        <TableCell><Link href={`/invoices/${r.id}`} className="font-medium text-blue-600 hover:underline">{r.invoice_number}</Link></TableCell>
                                        <TableCell className="text-gray-500">{formatDate(r.issue_date)}</TableCell>
                                        <TableCell>{r.client?.company || r.client?.name}<div className="font-mono text-xs text-gray-400">{r.client?.tax_number}</div></TableCell>
                                        <TableCell className="text-right">{formatNumber(r.total, 2)} {r.currency}</TableCell>
                                        <TableCell className="max-w-xs">
                                            {r.efaktura_status ? (
                                                <span className={cn('rounded px-2 py-0.5 text-xs', EF_TONE[r.efaktura_status])}>{t(`efaktura.status_${r.efaktura_status}`)}</span>
                                            ) : (
                                                <span className="text-xs text-gray-400">{t('efaktura.not_created')}</span>
                                            )}
                                            {r.efaktura_sent_at && <div className="text-[11px] text-gray-400">{formatDate(r.efaktura_sent_at)}</div>}
                                            {r.efaktura_error && <div className="mt-1 line-clamp-2 text-[11px] text-red-600" title={r.efaktura_error}>{r.efaktura_error}</div>}
                                        </TableCell>
                                        <TableCell className="font-mono text-[11px] text-gray-500">{r.efaktura_id ?? ''}</TableCell>
                                        <TableCell className="whitespace-nowrap text-right">
                                            {(!r.efaktura_id || r.efaktura_status === 'rejected') && (
                                                <Button size="sm" disabled={!ujp.ready} onClick={() => router.post('/e-invoices/send', { ids: [r.id] }, { preserveScroll: true })}>
                                                    <Send className="mr-1 h-3.5 w-3.5" />{t('efaktura.send_one')}
                                                </Button>
                                            )}
                                            <DropdownMenu>
                                                <DropdownMenuTrigger asChild><Button variant="ghost" size="sm"><MoreHorizontal className="h-4 w-4" /></Button></DropdownMenuTrigger>
                                                <DropdownMenuContent align="end">
                                                    <DropdownMenuItem asChild><a href={`/invoices/${r.id}/efaktura.json`}><FileJson className="mr-2 h-4 w-4" />JSON</a></DropdownMenuItem>
                                                    {r.efaktura_id && <DropdownMenuItem asChild><a href={`/invoices/${r.id}/efaktura.pdf`} target="_blank" rel="noreferrer"><FileText className="mr-2 h-4 w-4" />{t('efaktura.ujp_pdf')}</a></DropdownMenuItem>}
                                                    {r.efaktura_qr_link && <DropdownMenuItem asChild><a href={r.efaktura_qr_link} target="_blank" rel="noreferrer"><QrCode className="mr-2 h-4 w-4" />{t('efaktura.verify')}</a></DropdownMenuItem>}
                                                    {!r.efaktura_status && <DropdownMenuItem onClick={() => router.post('/e-invoices', { ids: [r.id] })}><FileCode2 className="mr-2 h-4 w-4" />{t('efaktura.make')}</DropdownMenuItem>}
                                                    {r.efaktura_status && !r.efaktura_id && <DropdownMenuItem onClick={() => setStatus(r, null)} className="text-red-600">{t('efaktura.remove')}</DropdownMenuItem>}
                                                </DropdownMenuContent>
                                            </DropdownMenu>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </CardContent>
            </Card>
            <div className="mb-8"><Pagination links={invoices.links} from={invoices.from} to={invoices.to} total={invoices.total} /></div>

            <Card>
                <CardHeader className="flex flex-row flex-wrap items-end justify-between gap-3 space-y-0">
                    <CardTitle>{t('efaktura.incoming_title')}</CardTitle>
                    <div className="flex flex-wrap items-end gap-2">
                        <DateInput className="h-8 w-40" value={from} onChange={(e) => setFrom(e.target.value)} />
                        <DateInput className="h-8 w-40" value={to} onChange={(e) => setTo(e.target.value)} />
                        <Button size="sm" disabled={!ujp.ready} onClick={() => router.post('/e-invoices/incoming', { from, to }, { preserveScroll: true })}>
                            <Download className="mr-1.5 h-4 w-4" />{t('efaktura.import_incoming')}
                        </Button>
                    </div>
                </CardHeader>
                <CardContent className="p-0">
                    {incoming.length === 0 ? (
                        <div className="py-8 text-center text-sm text-gray-500">{t('efaktura.incoming_none')}</div>
                    ) : (
                        <Table>
                            <TableBody>
                                {incoming.map((i) => (
                                    <TableRow key={i.id}>
                                        <TableCell className="text-gray-500">{formatDate(i.date)}</TableCell>
                                        <TableCell>{i.supplier_name}<div className="text-xs text-gray-400">{i.invoice_number}</div></TableCell>
                                        <TableCell className="text-right">{formatNumber(i.amount, 2)} {i.currency}</TableCell>
                                        <TableCell className="font-mono text-[11px] text-gray-500">{i.efaktura_euid}</TableCell>
                                        <TableCell className="whitespace-nowrap text-right">
                                            {i.efaktura_status_code === '03' ? <span className="text-xs text-green-700">{t('efaktura.status_accepted')}</span>
                                                : i.efaktura_status_code === '05' ? <span className="text-xs text-red-600">{t('efaktura.status_rejected')}</span>
                                                : (
                                                    <>
                                                        <Button size="sm" variant="outline" className="mr-1" onClick={() => router.post(`/e-invoices/incoming/${i.id}`, { accept: true }, { preserveScroll: true })}>{t('efaktura.accept')}</Button>
                                                        <Button size="sm" variant="ghost" onClick={() => {
                                                            const comment = window.prompt(t('efaktura.reject_reason')) ?? '';
                                                            if (comment) router.post(`/e-invoices/incoming/${i.id}`, { accept: false, reason: 'O-2', comment }, { preserveScroll: true });
                                                        }}>{t('efaktura.reject')}</Button>
                                                    </>
                                                )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </CardContent>
            </Card>
        </AppLayout>
    );
}

import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import Pagination from '@/Components/Pagination';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Checkbox } from '@/Components/ui/checkbox';
import { Card, CardContent } from '@/Components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import { Download, FileCode2, MoreHorizontal, Send } from 'lucide-react';
import type { PaginatedData } from '@/types';

interface Row {
    id: number; invoice_number: string; issue_date: string; total: number; currency: string;
    efaktura_status: string | null; efaktura_id: string | null; efaktura_sent_at: string | null;
    client: { name: string; company: string | null; tax_number: string | null } | null;
}
interface Props { invoices: PaginatedData<Row>; tab: string; counts: Record<string, number>; filters: { search?: string } }

const TABS = ['all', 'ready', 'sent', 'accepted', 'rejected', 'none'];
export const EF_TONE: Record<string, string> = {
    ready: 'bg-gray-100 text-gray-700', sent: 'bg-blue-100 text-blue-700', accepted: 'bg-green-100 text-green-700', rejected: 'bg-red-100 text-red-700',
};

export default function EInvoicesIndex({ invoices, tab, counts, filters }: Props) {
    const { t } = useTranslation();
    const [selected, setSelected] = useState<number[]>([]);
    const [search, setSearch] = useState(filters.search ?? '');
    const [eids, setEids] = useState<Record<number, string>>({});
    const toggle = (id: number) => setSelected((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]));
    const allIds = invoices.data.map((i) => i.id);
    const setStatus = (r: Row, status: string | null) =>
        router.put(`/e-invoices/${r.id}`, { efaktura_status: status, efaktura_id: eids[r.id] ?? r.efaktura_id }, { preserveScroll: true });

    return (
        <AppLayout>
            <Head title={t('efaktura.nav')} />
            <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900">{t('efaktura.nav')}</h1>
                    <p className="mt-1 max-w-3xl text-sm text-gray-500">{t('efaktura.page_hint')}</p>
                </div>
                <div className="flex gap-2">
                    {tab === 'none' ? (
                        <Button disabled={selected.length === 0} onClick={() => router.post('/e-invoices', { ids: selected }, { onSuccess: () => setSelected([]) })}>
                            <FileCode2 className="mr-2 h-4 w-4" />{t('efaktura.make_selected', { count: String(selected.length) })}
                        </Button>
                    ) : (
                        <Button variant="outline" disabled={selected.length === 0} asChild={selected.length > 0}>
                            {selected.length > 0 ? (
                                <a href={`/e-invoices/zip?ids=${selected.join(',')}`}><Download className="mr-2 h-4 w-4" />{t('efaktura.download_zip', { count: String(selected.length) })}</a>
                            ) : (
                                <span><Download className="mr-2 h-4 w-4" />{t('efaktura.download_zip', { count: '0' })}</span>
                            )}
                        </Button>
                    )}
                    <Button disabled title={t('efaktura.send_pending')}><Send className="mr-2 h-4 w-4" />{t('efaktura.send')}</Button>
                </div>
            </div>

            <div className="mb-4 flex flex-wrap items-end justify-between gap-3 border-b border-gray-200">
                <div className="flex flex-wrap">
                    {TABS.map((x) => (
                        <Link key={x} href="/e-invoices" data={{ tab: x }} preserveState={false}
                            className={cn('border-b-2 px-3 py-2 text-sm font-medium', tab === x ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700')}>
                            {t(`efaktura.tab_${x}`)} <span className="ml-1 rounded bg-gray-100 px-1.5 text-xs text-gray-600">{counts[x] ?? 0}</span>
                        </Link>
                    ))}
                </div>
                <form className="pb-2" onSubmit={(e) => { e.preventDefault(); router.get('/e-invoices', { tab, search }, { preserveState: true }); }}>
                    <Input className="h-8 w-56" placeholder={t('efaktura.search')} value={search} onChange={(e) => setSearch(e.target.value)} />
                </form>
            </div>

            <Card>
                <CardContent className="p-0">
                    {invoices.data.length === 0 ? (
                        <div className="py-12 text-center text-gray-500">{tab === 'all' ? t('efaktura.empty_all') : t('efaktura.empty')}</div>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="w-8">
                                        <Checkbox checked={selected.length > 0 && allIds.every((id) => selected.includes(id))}
                                            onCheckedChange={(v) => setSelected(v ? allIds : [])} />
                                    </TableHead>
                                    <TableHead>{t('efaktura.invoice')}</TableHead>
                                    <TableHead>{t('efaktura.date')}</TableHead>
                                    <TableHead>{t('efaktura.buyer')}</TableHead>
                                    <TableHead className="text-right">{t('efaktura.total')}</TableHead>
                                    <TableHead>{t('efaktura.status')}</TableHead>
                                    <TableHead>{t('efaktura.eid')}</TableHead>
                                    <TableHead className="w-28" />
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
                                        <TableCell>
                                            {r.efaktura_status ? (
                                                <span className={cn('rounded px-2 py-0.5 text-xs', EF_TONE[r.efaktura_status])}>{t(`efaktura.status_${r.efaktura_status}`)}</span>
                                            ) : (
                                                <span className="text-xs text-gray-400">{t('efaktura.not_created')}</span>
                                            )}
                                            {r.efaktura_sent_at && <div className="text-[11px] text-gray-400">{formatDate(r.efaktura_sent_at)}</div>}
                                        </TableCell>
                                        <TableCell>
                                            {r.efaktura_status && (
                                                <Input className="h-8 w-44" placeholder={t('efaktura.eid')} defaultValue={r.efaktura_id ?? ''}
                                                    onChange={(e) => setEids({ ...eids, [r.id]: e.target.value })}
                                                    onBlur={(e) => e.target.value !== (r.efaktura_id ?? '') && setStatus(r, e.target.value ? 'accepted' : r.efaktura_status)} />
                                            )}
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap text-right">
                                            {r.efaktura_status ? (
                                                <>
                                                    <Button variant="ghost" size="sm" asChild title={t('efaktura.download_xml')}>
                                                        <a href={`/invoices/${r.id}/ubl`}><Download className="h-4 w-4" /></a>
                                                    </Button>
                                                    <DropdownMenu>
                                                        <DropdownMenuTrigger asChild><Button variant="ghost" size="sm"><MoreHorizontal className="h-4 w-4" /></Button></DropdownMenuTrigger>
                                                        <DropdownMenuContent align="end">
                                                            {['sent', 'accepted', 'rejected', 'ready'].map((s) => (
                                                                <DropdownMenuItem key={s} onClick={() => setStatus(r, s)}>{t('efaktura.mark_as')}: {t(`efaktura.status_${s}`)}</DropdownMenuItem>
                                                            ))}
                                                            <DropdownMenuItem onClick={() => setStatus(r, null)} className="text-red-600">{t('efaktura.remove')}</DropdownMenuItem>
                                                        </DropdownMenuContent>
                                                    </DropdownMenu>
                                                </>
                                            ) : (
                                                <Button size="sm" variant="outline" onClick={() => router.post('/e-invoices', { ids: [r.id] })}>{t('efaktura.make')}</Button>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </CardContent>
            </Card>
            <div className="mt-4"><Pagination links={invoices.links} from={invoices.from} to={invoices.to} total={invoices.total} /></div>
        </AppLayout>
    );
}

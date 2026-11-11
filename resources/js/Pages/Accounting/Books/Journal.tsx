import { FormEventHandler, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import Pagination from '@/Components/Pagination';
import PeriodFilter from '@/Components/Accounting/PeriodFilter';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Card, CardContent } from '@/Components/ui/card';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import { History, Plus, RefreshCw, Trash2, Upload, X } from 'lucide-react';
import ExportButtons from '@/Components/Accounting/ExportButtons';
import type { PaginatedData } from '@/types';
import { DateInput } from '@/Components/ui/date-input';

interface Line { id: number; account_code: string; debit: number; credit: number; description: string | null; partner: { name: string; company: string | null } | null }
interface Entry { id: number; number: number; date: string; kind: string; doc_type: string | null; description: string; lines: Line[] }
interface Props {
    entries: PaginatedData<Entry>;
    filters: { from: string; to: string; kind?: string; search?: string };
    accountNames: Record<string, string>;
    partners: { id: number; name: string }[];
}

const emptyLine = () => ({ account_code: '', debit: '', credit: '', partner_id: '', description: '' });

export default function Journal({ entries, filters, accountNames, partners }: Props) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState(filters.search ?? '');
    const [openingOpen, setOpeningOpen] = useState(false);
    const opening = useForm<{ date: string; file: File | null }>({ date: `${new Date().getFullYear()}-01-01`, file: null });
    const form = useForm({ date: filters.to, description: '', kind: 'manual', lines: [emptyLine(), emptyLine()] });
    const debit = form.data.lines.reduce((a, l) => a + (parseFloat(l.debit) || 0), 0);
    const credit = form.data.lines.reduce((a, l) => a + (parseFloat(l.credit) || 0), 0);
    const setLine = (i: number, k: string, v: string) => form.setData('lines', form.data.lines.map((l, j) => (j === i ? { ...l, [k]: v } : l)));

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post('/accounting/journal', { preserveScroll: true, onSuccess: () => { setOpen(false); form.reset(); } });
    };

    return (
        <AppLayout>
            <Head title={t('books.journal_title')} />
            <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900">{t('books.journal_title')}</h1>
                    <p className="mt-1 max-w-3xl text-sm text-gray-500">{t('books.journal_hint')}</p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <ExportButtons report="journal" params={{ from: filters.from, to: filters.to }} />
                    <Button variant="ghost" asChild><Link href="/accounting/audit"><History className="mr-2 h-4 w-4" />{t('books.audit_title')}</Link></Button>
                    <Button variant="outline" onClick={() => setOpeningOpen(true)}><Upload className="mr-2 h-4 w-4" />{t('books.opening_import')}</Button>
                    <Button variant="outline" onClick={() => router.post('/accounting/repost', {}, { preserveScroll: true })}><RefreshCw className="mr-2 h-4 w-4" />{t('books.repost')}</Button>
                    <Button onClick={() => setOpen(true)}><Plus className="mr-2 h-4 w-4" />{t('books.new_entry')}</Button>
                </div>
            </div>

            <div className="mb-4 flex flex-wrap items-end gap-3">
                <PeriodFilter url="/accounting/journal" from={filters.from} to={filters.to} extra={{ kind: filters.kind, search: filters.search }} />
                <Select value={filters.kind || '__all__'} onValueChange={(v) => router.get('/accounting/journal', { ...filters, kind: v === '__all__' ? '' : v }, { preserveState: true })}>
                    <SelectTrigger className="h-8 w-44"><SelectValue /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="__all__">{t('books.all_kinds')}</SelectItem>
                        {['auto', 'manual', 'opening', 'closing'].map((k) => <SelectItem key={k} value={k}>{t(`books.kind_${k}`)}</SelectItem>)}
                    </SelectContent>
                </Select>
                <form onSubmit={(e) => { e.preventDefault(); router.get('/accounting/journal', { ...filters, search }, { preserveState: true }); }}>
                    <Input className="h-8 w-56" placeholder={t('books.search')} value={search} onChange={(e) => setSearch(e.target.value)} />
                </form>
            </div>

            <div className="space-y-3">
                {entries.data.length === 0 && <Card><CardContent className="py-12 text-center text-gray-500">{t('books.no_entries')}</CardContent></Card>}
                {entries.data.map((e) => (
                    <Card key={e.id}>
                        <CardContent className="p-0">
                            <div className="flex items-center gap-3 border-b bg-gray-50 px-4 py-2 text-sm">
                                <span className="font-mono font-semibold">#{e.number}</span>
                                <span className="text-gray-500">{formatDate(e.date)}</span>
                                <span className="flex-1 truncate font-medium">{e.description}</span>
                                <span className={cn('rounded px-1.5 py-px text-[10px]', e.kind === 'auto' ? 'bg-blue-50 text-blue-700' : 'bg-amber-50 text-amber-700')}>{t(`books.kind_${e.kind}`)}</span>
                                {e.kind !== 'auto' && (
                                    <button onClick={() => router.delete(`/accounting/journal/${e.id}`, { preserveScroll: true })} className="text-gray-300 hover:text-red-500"><Trash2 className="h-4 w-4" /></button>
                                )}
                            </div>
                            <table className="w-full text-sm">
                                <tbody>
                                    {e.lines.map((l) => (
                                        <tr key={l.id} className="border-b last:border-0">
                                            <td className={cn('w-20 px-4 py-1 font-mono', l.credit > 0 && 'pl-10')}>
                                                <Link href={`/accounting/ledger?account=${l.account_code}&from=${filters.from}&to=${filters.to}`} className="text-blue-600 hover:underline">{l.account_code}</Link>
                                            </td>
                                            <td className="py-1 text-gray-600">
                                                {accountNames[l.account_code]}
                                                {(l.partner || l.description) && <span className="ml-2 text-xs text-gray-400">{l.partner?.company || l.partner?.name} {l.description}</span>}
                                            </td>
                                            <td className="w-32 px-4 py-1 text-right">{l.debit ? formatNumber(l.debit, 2) : ''}</td>
                                            <td className="w-32 px-4 py-1 text-right">{l.credit ? formatNumber(l.credit, 2) : ''}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>
                ))}
            </div>
            <div className="mt-4"><Pagination links={entries.links} from={entries.from} to={entries.to} total={entries.total} /></div>

            <Dialog open={openingOpen} onOpenChange={setOpeningOpen}>
                <DialogContent>
                    <DialogHeader><DialogTitle>{t('books.opening_import')}</DialogTitle></DialogHeader>
                    <p className="text-sm text-gray-500">{t('books.opening_hint')}</p>
                    <div className="grid grid-cols-2 gap-3">
                        <div><Label>{t('books.date')}</Label><DateInput className="mt-1" value={opening.data.date} onChange={(e) => opening.setData('date', e.target.value)} /></div>
                        <div><Label>{t('books.file')}</Label><Input type="file" accept=".csv,.txt" className="mt-1" onChange={(e) => opening.setData('file', e.target.files?.[0] ?? null)} /></div>
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setOpeningOpen(false)}>{t('books.cancel')}</Button>
                        <Button disabled={!opening.data.file || opening.processing} onClick={() => opening.post('/accounting/journal/opening', { forceFormData: true, onSuccess: () => setOpeningOpen(false) })}>{t('books.opening_import')}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-w-4xl">
                    <DialogHeader><DialogTitle>{t('books.new_entry')}</DialogTitle></DialogHeader>
                    <form onSubmit={submit} className="space-y-3">
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-4">
                            <div>
                                <Label>{t('books.date')}</Label>
                                <DateInput className="mt-1" value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} error={form.errors.date} />
                            </div>
                            <div className="sm:col-span-2">
                                <Label>{t('books.description')}</Label>
                                <Input className="mt-1" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} error={form.errors.description} />
                            </div>
                            <div>
                                <Label>&nbsp;</Label>
                                <Select value={form.data.kind} onValueChange={(v) => form.setData('kind', v)}>
                                    <SelectTrigger className="mt-1"><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="manual">{t('books.kind_manual')}</SelectItem>
                                        <SelectItem value="opening">{t('books.kind_opening')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>
                        <div className="space-y-2">
                            {form.data.lines.map((l, i) => (
                                <div key={i} className="grid grid-cols-12 items-center gap-2">
                                    <div className="col-span-2">
                                        <Input list="accounts" placeholder={t('books.account')} value={l.account_code} onChange={(e) => setLine(i, 'account_code', e.target.value)}
                                            error={(form.errors as Record<string, string>)[`lines.${i}.account_code`]} />
                                    </div>
                                    <div className="col-span-3 truncate text-xs text-gray-500">{accountNames[l.account_code] ?? ''}</div>
                                    <div className="col-span-2">
                                        <Select value={l.partner_id || '__none__'} onValueChange={(v) => setLine(i, 'partner_id', v === '__none__' ? '' : v)}>
                                            <SelectTrigger className="h-9"><SelectValue placeholder={t('books.partner')} /></SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="__none__">—</SelectItem>
                                                {partners.map((p) => <SelectItem key={p.id} value={String(p.id)}>{p.name}</SelectItem>)}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div className="col-span-2"><Input type="number" step="0.01" min="0" placeholder={t('books.debit')} value={l.debit} onChange={(e) => setLine(i, 'debit', e.target.value)} /></div>
                                    <div className="col-span-2"><Input type="number" step="0.01" min="0" placeholder={t('books.credit')} value={l.credit} onChange={(e) => setLine(i, 'credit', e.target.value)} /></div>
                                    <div className="col-span-1 text-right">
                                        {form.data.lines.length > 2 && (
                                            <button type="button" onClick={() => form.setData('lines', form.data.lines.filter((_, j) => j !== i))} className="text-gray-400 hover:text-red-500"><X className="h-4 w-4" /></button>
                                        )}
                                    </div>
                                </div>
                            ))}
                            <datalist id="accounts">
                                {Object.entries(accountNames).map(([c, n]) => <option key={c} value={c}>{n}</option>)}
                            </datalist>
                            <Button type="button" variant="ghost" size="sm" onClick={() => form.setData('lines', [...form.data.lines, emptyLine()])}><Plus className="mr-1 h-4 w-4" />{t('books.add_line')}</Button>
                        </div>
                        <div className={cn('flex justify-end gap-6 text-sm', Math.abs(debit - credit) >= 0.01 ? 'text-red-600' : 'text-green-700')}>
                            <span>{t('books.debit')}: {formatNumber(debit, 2)}</span>
                            <span>{t('books.credit')}: {formatNumber(credit, 2)}</span>
                            <span>{t('books.difference')}: {formatNumber(debit - credit, 2)}</span>
                        </div>
                        {form.errors.lines && <p className="text-sm text-red-600">{form.errors.lines}</p>}
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setOpen(false)}>{t('books.cancel')}</Button>
                            <Button type="submit" disabled={form.processing || Math.abs(debit - credit) >= 0.01 || debit <= 0}>{t('books.save')}</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

import { useEffect, useRef, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Card, CardContent } from '@/Components/ui/card';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import ContractSuggestionsCard, { type IncomeTypeOption, type SuggestionGroup } from '@/Components/Bank/ContractSuggestionsCard';
import { AlertTriangle, ArrowLeft, CheckCircle2, FilePlus2, Info, Link2, MoreHorizontal, Paperclip, Receipt, RefreshCw, Trash2, Upload, X } from 'lucide-react';

interface Allocation { id: number; amount: number; label: string; url: string | null }
interface Tx {
    id: number; date: string; type: 'income' | 'expense'; amount: number; currency: string; counterparty: string | null;
    counterparty_account: string | null; reference: string | null; purpose: string | null; client_id: number | null;
    match_status: 'matched' | 'suggested' | 'unmatched' | 'ignored'; category: string | null;
    suggestion: { documents?: { type: string; id: number; number: string; open: number }[]; unallocated?: number; tax_for?: string } | null;
    allocated: number; allocations: Allocation[];
    check: { code: CheckCode; level: 'warning' | 'info'; params?: Record<string, string> } | null;
    document: { name: string; url: string } | null;
}
type CheckCode = 'needs_invoice' | 'needs_invoice_np' | 'needs_receipt' | 'needs_receipt_np' | 'needs_pdd' | 'needs_pdd_tax' | 'pdd_tax_paid' | 'pdd_tax_for' | 'pdd_contract_ready' | 'confirm_tax' | 'confirm_match' | 'unknown_payment';
interface OpenDoc { id: number; type: string; number: string; date: string; due_date: string | null; open: number; partner: string | null }
interface Props {
    statement: {
        id: number; number: string | null; date: string; currency: string; opening_balance: number | null; closing_balance: number | null;
        total_in: number; total_out: number; source: string; file_name: string | null; difference: number | null;
        bank_account: { bank_name: string; account_number: string } | null;
    };
    transactions: Tx[];
    partners: { id: number; name: string; type: string }[];
}

const STATUS_TONE: Record<string, string> = {
    matched: 'bg-green-100 text-green-700',
    suggested: 'bg-amber-100 text-amber-800',
    unmatched: 'bg-gray-100 text-gray-600',
    ignored: 'bg-gray-50 text-gray-400 line-through',
};
const PDD_CODES: CheckCode[] = ['needs_pdd', 'needs_pdd_tax', 'pdd_tax_paid', 'pdd_tax_for', 'pdd_contract_ready'];
const CATEGORIES = ['card_settlement', 'card_purchase', 'expense', 'bank_fee', 'vat', 'payroll_taxes', 'profit_tax', 'tax', 'salary', 'payroll', 'travel', 'transfer', 'loan', 'owner', 'other'];

export default function BankStatementShow({ statement: s, transactions, partners, contractSuggestions = [], incomeTypes = [] }: Props & { contractSuggestions?: SuggestionGroup[]; incomeTypes?: IncomeTypeOption[] }) {
    const { t } = useTranslation();
    const [allocating, setAllocating] = useState<Tx | null>(null);
    const [partnerId, setPartnerId] = useState<string>('');
    const [docs, setDocs] = useState<OpenDoc[]>([]);
    const [amounts, setAmounts] = useState<Record<string, string>>({});
    // Еден скриен file input за сите ставки — знае за која ставка е отворен
    const fileInput = useRef<HTMLInputElement>(null);
    const [uploadFor, setUploadFor] = useState<number | null>(null);
    const pickDocument = (tx: Tx) => { setUploadFor(tx.id); fileInput.current?.click(); };
    const uploadDocument = (file: File | undefined) => {
        if (!file || uploadFor === null) return;
        router.post(`/bank-transactions/${uploadFor}/document`, { file }, { forceFormData: true, preserveScroll: true, onFinish: () => { setUploadFor(null); if (fileInput.current) fileInput.current.value = ''; } });
    };

    // Преглед: колку ставки се затворени автоматски и што уште бара документ
    const active = transactions.filter((x) => x.match_status !== 'ignored');
    const done = active.filter((x) => !x.check).length;
    const warnings = active.filter((x) => x.check?.level === 'warning');
    const byCode = warnings.reduce<Record<string, number>>((a, x) => ({ ...a, [x.check!.code]: (a[x.check!.code] ?? 0) + 1 }), {});

    const balances = useForm({ number: s.number ?? '', opening_balance: s.opening_balance ?? '', closing_balance: s.closing_balance ?? '' });

    const left = allocating ? allocating.amount - allocating.allocated : 0;
    const chosen = Object.values(amounts).reduce((a, v) => a + (parseFloat(v) || 0), 0);

    useEffect(() => {
        if (!allocating) return;
        const pid = partnerId || (allocating.client_id ? String(allocating.client_id) : '');
        fetch(`/bank-transactions/${allocating.id}/open-documents?partner_id=${pid}`, { headers: { Accept: 'application/json' } })
            .then((r) => r.json())
            .then((d: OpenDoc[]) => {
                setDocs(d);
                // Pre-fill oldest first up to the amount still to allocate
                let rest = allocating.amount - allocating.allocated;
                const next: Record<string, string> = {};
                d.forEach((doc) => {
                    const part = Math.min(rest, doc.open);
                    if (part > 0.005 && doc.type !== 'pdd_calculation') {
                        next[`${doc.type}-${doc.id}`] = part.toFixed(2);
                        rest -= part;
                    }
                });
                setAmounts(next);
            });
    }, [allocating, partnerId]);

    const openAllocate = (tx: Tx) => {
        setPartnerId(tx.client_id ? String(tx.client_id) : '');
        setDocs([]);
        setAmounts({});
        setAllocating(tx);
    };

    const saveAllocation = () => {
        if (!allocating) return;
        const items = docs
            .map((d) => ({ type: d.type, id: d.id, amount: parseFloat(amounts[`${d.type}-${d.id}`] || '0') }))
            .filter((i) => i.amount > 0);
        router.post(`/bank-transactions/${allocating.id}/allocate`, { partner_id: partnerId || null, items }, { preserveScroll: true, onSuccess: () => setAllocating(null) });
    };

    const setStatus = (tx: Tx, match_status: string, category: string | null = tx.category) =>
        router.post(`/bank-transactions/${tx.id}/status`, { match_status, category }, { preserveScroll: true });

    return (
        <AppLayout>
            <Head title={`${t('bank.number')} ${s.number ?? ''}`} />
            <Button variant="ghost" size="sm" asChild className="mb-4">
                <Link href="/bank-statements" className="flex items-center gap-2"><ArrowLeft className="h-4 w-4" />{t('bank.statements')}</Link>
            </Button>

            <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900">{t('bank.number')} {s.number ?? '—'} · {formatDate(s.date)}</h1>
                    <p className="text-sm text-gray-500">
                        {s.bank_account ? `${s.bank_account.bank_name} · ${s.bank_account.account_number}` : ''} {s.file_name ? `· ${s.file_name}` : ''}
                    </p>
                </div>
                <div className="flex gap-2">
                    <Button variant="outline" onClick={() => router.post(`/bank-statements/${s.id}/rematch`, {}, { preserveScroll: true })}>
                        <RefreshCw className="mr-2 h-4 w-4" />{t('bank.rematch')}
                    </Button>
                    {s.source !== 'manual' && (
                        <Button variant="outline" onClick={() => router.delete(`/bank-statements/${s.id}`)} title={t('bank.delete')}>
                            <Trash2 className="h-4 w-4 text-red-500" />
                        </Button>
                    )}
                </div>
            </div>

            <input ref={fileInput} type="file" accept=".pdf,.jpg,.jpeg,.png,.heic,.webp" className="hidden" onChange={(e) => uploadDocument(e.target.files?.[0])} />

            <Card className={cn('mb-6 border-l-4', warnings.length ? 'border-l-amber-400' : 'border-l-green-500')}>
                <CardContent className="flex flex-wrap items-center gap-x-8 gap-y-3 py-4">
                    <div className="flex items-center gap-2">
                        {warnings.length ? <AlertTriangle className="h-5 w-5 text-amber-500" /> : <CheckCircle2 className="h-5 w-5 text-green-600" />}
                        <div>
                            <div className="text-sm font-semibold text-gray-900">{warnings.length ? t('bank.check_summary_open', { count: warnings.length }) : t('bank.check_summary_ok')}</div>
                            <div className="text-xs text-gray-500">{t('bank.check_summary_done', { done, total: active.length })}</div>
                        </div>
                    </div>
                    {Object.entries(byCode).map(([code, n]) => (
                        <div key={code} className="text-sm text-gray-700"><span className="font-semibold">{n}</span> · {t(`bank.check_${code}_short`)}</div>
                    ))}
                </CardContent>
            </Card>

            {contractSuggestions.length > 0 && (
                <ContractSuggestionsCard statementId={s.id} groups={contractSuggestions} incomeTypes={incomeTypes} />
            )}

            <Card className="mb-6">
                <CardContent className="grid grid-cols-2 gap-4 pt-6 md:grid-cols-6">
                    <div>
                        <Label className="text-xs">{t('bank.number')}</Label>
                        <Input className="mt-1 h-8" value={balances.data.number} onChange={(e) => balances.setData('number', e.target.value)} />
                    </div>
                    <div>
                        <Label className="text-xs">{t('bank.opening')}</Label>
                        <Input type="number" step="0.01" className="mt-1 h-8" value={balances.data.opening_balance} onChange={(e) => balances.setData('opening_balance', e.target.value)} />
                    </div>
                    <div><div className="text-xs text-gray-500">{t('bank.in')}</div><div className="mt-2 font-semibold text-green-700">+{formatNumber(s.total_in, 2)}</div></div>
                    <div><div className="text-xs text-gray-500">{t('bank.out')}</div><div className="mt-2 font-semibold text-red-600">−{formatNumber(s.total_out, 2)}</div></div>
                    <div>
                        <Label className="text-xs">{t('bank.closing')}</Label>
                        <Input type="number" step="0.01" className="mt-1 h-8" value={balances.data.closing_balance} onChange={(e) => balances.setData('closing_balance', e.target.value)} />
                    </div>
                    <div className="flex items-end">
                        <Button size="sm" variant="outline" onClick={() => balances.put(`/bank-statements/${s.id}`, { preserveScroll: true })}>{t('bank.save')}</Button>
                    </div>
                    <div className="col-span-2 md:col-span-6">
                        {s.difference === null ? (
                            <p className="text-xs text-gray-500">{t('bank.balance_unknown')}</p>
                        ) : Math.abs(s.difference) < 0.01 ? (
                            <p className="flex items-center gap-1.5 text-sm text-green-700"><CheckCircle2 className="h-4 w-4" />{t('bank.balance_ok')}</p>
                        ) : (
                            <p className="flex items-center gap-1.5 text-sm font-medium text-red-600"><AlertTriangle className="h-4 w-4" />{t('bank.balance_diff', { amount: formatNumber(s.difference, 2) })}</p>
                        )}
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardContent className="p-0">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('bank.date')}</TableHead>
                                <TableHead>{t('bank.counterparty')}</TableHead>
                                <TableHead>{t('bank.reference')} / {t('bank.purpose')}</TableHead>
                                <TableHead className="text-right">{t('bank.amount')}</TableHead>
                                <TableHead>{t('bank.status')}</TableHead>
                                <TableHead className="w-24" />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {transactions.map((tx) => (
                                <TableRow key={tx.id} className={cn(tx.match_status === 'ignored' && 'opacity-60')}>
                                    <TableCell className="whitespace-nowrap text-gray-500">{formatDate(tx.date)}</TableCell>
                                    <TableCell>
                                        <div className="font-medium">{tx.counterparty ?? '—'}</div>
                                        {tx.counterparty_account && <div className="text-xs text-gray-400">{tx.counterparty_account}</div>}
                                    </TableCell>
                                    <TableCell className="max-w-sm">
                                        {tx.reference && <div className="font-mono text-xs">{tx.reference}</div>}
                                        <div className="truncate text-xs text-gray-500">{tx.purpose}</div>
                                    </TableCell>
                                    <TableCell className={cn('text-right font-semibold whitespace-nowrap', tx.type === 'income' ? 'text-green-700' : 'text-red-600')}>
                                        {tx.type === 'income' ? '+' : '−'}{formatNumber(tx.amount, 2)}
                                    </TableCell>
                                    <TableCell className="min-w-[14rem]">
                                        <span className={cn('rounded px-1.5 py-0.5 text-xs', STATUS_TONE[tx.match_status])}>{t(`bank.status_${tx.match_status}`)}</span>
                                        {tx.category && <span className="ml-1.5 text-xs text-gray-500">{t(`bank.category_${tx.category}`)}{tx.suggestion?.tax_for ? ` · ${tx.suggestion.tax_for}` : ''}</span>}
                                        {tx.allocations.map((a) => (
                                            <div key={a.id} className="mt-1 flex items-center gap-1 text-xs">
                                                <Link2 className="h-3 w-3 text-gray-400" />
                                                {a.url ? <Link href={a.url} className="text-blue-600 hover:underline">{a.label}</Link> : a.label}
                                                <span className="text-gray-500">{formatNumber(a.amount, 2)}</span>
                                                <button onClick={() => router.delete(`/payment-allocations/${a.id}`, { preserveScroll: true })} className="text-gray-300 hover:text-red-500">
                                                    <X className="h-3 w-3" />
                                                </button>
                                            </div>
                                        ))}
                                        {tx.match_status === 'suggested' && tx.suggestion?.documents && tx.suggestion.documents.length > 0 && (
                                            <div className="mt-1 text-xs text-amber-800">
                                                {t('bank.suggested_docs')} {tx.suggestion.documents.slice(0, 3).map((d) => `${d.number} (${formatNumber(d.open, 0)})`).join(', ')}
                                            </div>
                                        )}
                                        {tx.suggestion?.unallocated && (
                                            <div className="mt-1 text-xs text-amber-700">{t('bank.unallocated_left', { amount: formatNumber(tx.suggestion.unallocated, 2) })}</div>
                                        )}
                                        {tx.document && (
                                            <div className="mt-1 flex items-center gap-1 text-xs">
                                                <Paperclip className="h-3 w-3 text-gray-400" />
                                                <a href={tx.document.url} target="_blank" rel="noreferrer" className="max-w-[12rem] truncate text-blue-600 hover:underline">{tx.document.name}</a>
                                                <button onClick={() => router.delete(`/bank-transactions/${tx.id}/document`, { preserveScroll: true })} className="text-gray-300 hover:text-red-500" title={t('bank.document_remove')}>
                                                    <X className="h-3 w-3" />
                                                </button>
                                            </div>
                                        )}
                                        {tx.check && (
                                            <div className={cn('mt-1.5 rounded-md px-2 py-1.5 text-xs', tx.check.level === 'warning' ? 'bg-amber-50 text-amber-900' : 'bg-gray-50 text-gray-600')}>
                                                <div className="flex items-start gap-1.5">
                                                    {tx.check.level === 'warning' ? <AlertTriangle className="mt-0.5 h-3 w-3 shrink-0" /> : <Info className="mt-0.5 h-3 w-3 shrink-0" />}
                                                    <span>{t(`bank.check_${tx.check.code}`, tx.check.params)}</span>
                                                </div>
                                                <div className="mt-1 flex flex-wrap gap-x-3 gap-y-1 pl-[1.125rem]">
                                                    {(tx.check.code === 'needs_invoice' || tx.check.code === 'needs_invoice_np') && (
                                                        <Link href={`/invoices/create${tx.client_id ? `?client_id=${tx.client_id}` : ''}`} className="inline-flex items-center gap-1 font-medium text-blue-600 hover:underline">
                                                            <FilePlus2 className="h-3 w-3" />{t('bank.action_issue_invoice')}
                                                        </Link>
                                                    )}
                                                    {(tx.check.code === 'needs_receipt' || tx.check.code === 'needs_receipt_np' || tx.check.code === 'unknown_payment') && (
                                                        <Link href="/expenses?tab=incoming" className="inline-flex items-center gap-1 font-medium text-blue-600 hover:underline">
                                                            <Receipt className="h-3 w-3" />{t('bank.action_incoming_invoice')}
                                                        </Link>
                                                    )}
                                                    {tx.check.code === 'pdd_contract_ready' && (
                                                        <button onClick={() => router.post(`/bank-statements/${s.id}/pdd`, {}, { preserveScroll: true })} className="inline-flex items-center gap-1 font-medium text-blue-600 hover:underline">
                                                            <FilePlus2 className="h-3 w-3" />{t('bank.action_make_pdd')}
                                                        </button>
                                                    )}
                                                    {PDD_CODES.includes(tx.check.code) && tx.check.code !== 'pdd_contract_ready' && (
                                                        <Link href="/accounting/payroll?tab=contracts" className="inline-flex items-center gap-1 font-medium text-blue-600 hover:underline">
                                                            <FilePlus2 className="h-3 w-3" />{t('bank.action_contracts')}
                                                        </Link>
                                                    )}
                                                    {!PDD_CODES.includes(tx.check.code) && (
                                                        <button onClick={() => pickDocument(tx)} className="inline-flex items-center gap-1 font-medium text-blue-600 hover:underline">
                                                            <Upload className="h-3 w-3" />{t(tx.type === 'income' ? 'bank.action_attach_proof' : 'bank.action_attach_receipt')}
                                                        </button>
                                                    )}
                                                </div>
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap text-right">
                                        {tx.match_status === 'suggested' && tx.suggestion?.documents && (
                                            <Button size="sm" variant="outline" className="mr-1 h-7" onClick={() => router.post(`/bank-transactions/${tx.id}/confirm`, {}, { preserveScroll: true })}>
                                                {t('bank.confirm')}
                                            </Button>
                                        )}
                                        {tx.allocated < tx.amount - 0.5 && tx.match_status !== 'ignored' && (
                                            <Button size="sm" variant={tx.match_status === 'matched' ? 'ghost' : 'default'} className="h-7" onClick={() => openAllocate(tx)}>
                                                {t('bank.allocate')}
                                            </Button>
                                        )}
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button size="sm" variant="ghost" className="h-7 w-7 p-0"><MoreHorizontal className="h-4 w-4" /></Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                <DropdownMenuItem onClick={() => pickDocument(tx)}><Paperclip className="mr-2 h-4 w-4" />{tx.document ? t('bank.document_replace') : t('bank.document_attach')}</DropdownMenuItem>
                                                {CATEGORIES.map((c) => (
                                                    <DropdownMenuItem key={c} onClick={() => setStatus(tx, 'matched', c)}>{t('bank.mark_as')}: {t(`bank.category_${c}`)}</DropdownMenuItem>
                                                ))}
                                                {tx.match_status === 'ignored' ? (
                                                    <DropdownMenuItem onClick={() => setStatus(tx, 'unmatched', null)}>{t('bank.unignore')}</DropdownMenuItem>
                                                ) : (
                                                    <DropdownMenuItem onClick={() => setStatus(tx, 'ignored', null)}>{t('bank.ignore')}</DropdownMenuItem>
                                                )}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>

            <Dialog open={!!allocating} onOpenChange={(o) => !o && setAllocating(null)}>
                <DialogContent className="max-w-2xl">
                    <DialogHeader><DialogTitle>{t('bank.allocate_title')}</DialogTitle></DialogHeader>
                    {allocating && (
                        <div className="space-y-4">
                            <div className="rounded-md bg-gray-50 p-3 text-sm">
                                <div className="font-medium">{allocating.counterparty} · {formatNumber(allocating.amount, 2)}</div>
                                <div className="text-xs text-gray-500">{allocating.reference} {allocating.purpose}</div>
                            </div>
                            <div>
                                <Label>{t('bank.partner')}</Label>
                                <Select value={partnerId || '__none__'} onValueChange={(v) => setPartnerId(v === '__none__' ? '' : v)}>
                                    <SelectTrigger className="mt-1"><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="__none__">—</SelectItem>
                                        {partners
                                            .filter((p) => (allocating.type === 'income' ? p.type !== 'supplier' : p.type !== 'customer'))
                                            .map((p) => <SelectItem key={p.id} value={String(p.id)}>{p.name}</SelectItem>)}
                                    </SelectContent>
                                </Select>
                            </div>
                            {docs.length === 0 ? (
                                <p className="text-sm text-gray-500">{t('bank.no_open_docs')}</p>
                            ) : (
                                <div className="max-h-72 overflow-y-auto rounded border">
                                    <Table>
                                        <TableBody>
                                            {docs.map((d) => {
                                                const key = `${d.type}-${d.id}`;
                                                return (
                                                    <TableRow key={key}>
                                                        <TableCell>
                                                            <div className="font-medium">{d.number}</div>
                                                            <div className="text-xs text-gray-400">{formatDate(d.date)}{d.partner ? ` · ${d.partner}` : ''}</div>
                                                        </TableCell>
                                                        <TableCell className="text-right text-sm">{t('bank.open_amount')}: {formatNumber(d.open, 2)}</TableCell>
                                                        <TableCell className="w-36">
                                                            <Input type="number" step="0.01" min="0" className="h-8" value={amounts[key] ?? ''} onChange={(e) => setAmounts({ ...amounts, [key]: e.target.value })} />
                                                        </TableCell>
                                                    </TableRow>
                                                );
                                            })}
                                        </TableBody>
                                    </Table>
                                </div>
                            )}
                            <p className={cn('text-sm', chosen > left + 0.5 ? 'font-medium text-red-600' : 'text-gray-600')}>
                                {t('bank.to_allocate', { amount: formatNumber(left - chosen, 2) })}
                            </p>
                        </div>
                    )}
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setAllocating(null)}>{t('bank.cancel')}</Button>
                        <Button disabled={chosen <= 0 || chosen > left + 0.5} onClick={saveAllocation}>{t('bank.allocate')}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

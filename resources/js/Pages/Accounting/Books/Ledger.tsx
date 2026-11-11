import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import PeriodFilter from '@/Components/Accounting/PeriodFilter';
import ExportButtons from '@/Components/Accounting/ExportButtons';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate, formatNumber } from '@/lib/utils';

interface Row { id: number; date: string; number: number | null; entry_id: number; description: string | null; partner: string | null; debit: number; credit: number; balance: number }
interface Props {
    account: { code: string; name: string };
    accounts: { code: string; name: string }[];
    partnerId: number | null;
    filters: { from: string; to: string };
    opening: number;
    rows: Row[];
    totals: { debit: number; credit: number; closing: number };
    byPartner: { id: number; name: string; saldo: number }[];
}

export default function Ledger({ account, accounts, partnerId, filters, opening, rows, totals, byPartner }: Props) {
    const { t } = useTranslation();
    const go = (params: Record<string, string | number | null>) =>
        router.get('/accounting/ledger', Object.fromEntries(Object.entries({ account: account.code, partner_id: partnerId, ...filters, ...params }).filter(([, v]) => v !== null && v !== '')), { preserveState: true });

    return (
        <AppLayout>
            <Head title={`${account.code} ${account.name}`} />
            <div className="mb-1 flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-2xl font-bold text-gray-900">{t('books.ledger_title')}</h1>
                <ExportButtons report="ledger" params={{ account: account.code, partner_id: partnerId, from: filters.from, to: filters.to }} />
            </div>
            <div className="mb-4 flex flex-wrap items-end gap-3">
                <div>
                    <Input
                        list="ledger-accounts"
                        className="h-8 w-80"
                        defaultValue={account.code}
                        onKeyDown={(e) => e.key === 'Enter' && go({ account: (e.target as HTMLInputElement).value.split(' ')[0], partner_id: null })}
                        onChange={(e) => accounts.some((a) => a.code === e.target.value) && go({ account: e.target.value, partner_id: null })}
                    />
                    <datalist id="ledger-accounts">{accounts.map((a) => <option key={a.code} value={a.code}>{a.name}</option>)}</datalist>
                </div>
                <PeriodFilter url="/accounting/ledger" from={filters.from} to={filters.to} extra={{ account: account.code, partner_id: partnerId }} />
            </div>
            <h2 className="mb-3 text-lg font-semibold">{account.code} — {account.name}</h2>

            <div className="grid gap-6 lg:grid-cols-4">
                <Card className="lg:col-span-3">
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('books.date')}</TableHead>
                                    <TableHead>{t('books.number')}</TableHead>
                                    <TableHead>{t('books.description')}</TableHead>
                                    <TableHead className="text-right">{t('books.debit')}</TableHead>
                                    <TableHead className="text-right">{t('books.credit')}</TableHead>
                                    <TableHead className="text-right">{t('books.balance')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow className="bg-gray-50 italic">
                                    <TableCell colSpan={5}>{t('books.opening')}</TableCell>
                                    <TableCell className="text-right">{formatNumber(opening, 2)}</TableCell>
                                </TableRow>
                                {rows.map((r) => (
                                    <TableRow key={r.id}>
                                        <TableCell className="whitespace-nowrap text-gray-500">{formatDate(r.date)}</TableCell>
                                        <TableCell className="font-mono text-xs">{r.number}</TableCell>
                                        <TableCell className="max-w-md">
                                            <div className="truncate">{r.description}</div>
                                            {r.partner && <div className="text-xs text-gray-400">{r.partner}</div>}
                                        </TableCell>
                                        <TableCell className="text-right">{r.debit ? formatNumber(r.debit, 2) : ''}</TableCell>
                                        <TableCell className="text-right">{r.credit ? formatNumber(r.credit, 2) : ''}</TableCell>
                                        <TableCell className={cn('text-right font-medium', r.balance < 0 && 'text-red-600')}>{formatNumber(r.balance, 2)}</TableCell>
                                    </TableRow>
                                ))}
                                <TableRow className="bg-gray-50 font-semibold">
                                    <TableCell colSpan={3}>{t('books.total')} / {t('books.closing')}</TableCell>
                                    <TableCell className="text-right">{formatNumber(totals.debit, 2)}</TableCell>
                                    <TableCell className="text-right">{formatNumber(totals.credit, 2)}</TableCell>
                                    <TableCell className="text-right">{formatNumber(totals.closing, 2)}</TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
                {byPartner.length > 0 && (
                    <Card>
                        <CardHeader><CardTitle className="text-base">{t('books.by_partner')}</CardTitle></CardHeader>
                        <CardContent className="space-y-1 text-sm">
                            {partnerId && <button onClick={() => go({ partner_id: null })} className="mb-2 text-blue-600 hover:underline">← {account.code}</button>}
                            {byPartner.map((p) => (
                                <button key={p.id} onClick={() => go({ partner_id: p.id })} className={cn('flex w-full justify-between rounded px-2 py-1 text-left hover:bg-gray-50', partnerId === p.id && 'bg-blue-50')}>
                                    <span className="truncate">{p.name}</span>
                                    <span className={cn('ml-2 whitespace-nowrap', p.saldo < 0 && 'text-red-600')}>{formatNumber(p.saldo, 0)}</span>
                                </button>
                            ))}
                        </CardContent>
                    </Card>
                )}
            </div>
            <p className="mt-4 text-sm"><Link href="/accounting/trial-balance" className="text-gray-500 hover:underline">← {t('books.trial_title')}</Link></p>
        </AppLayout>
    );
}

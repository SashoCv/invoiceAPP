import { Head, Link, router } from '@inertiajs/react';
import StatementImport from '@/Components/Bank/StatementImport';
import AppLayout from '@/Components/AppLayout';
import Pagination from '@/Components/Pagination';
import { Card, CardContent } from '@/Components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import type { PaginatedData } from '@/types';

interface Statement {
    id: number; number: string | null; date: string; currency: string; opening_balance: number | null; closing_balance: number | null;
    total_in: number; total_out: number; source: string; transactions_count: number; open_count: number;
    bank_account: { bank_name: string; account_number: string } | null;
}

interface Props {
    statements: PaginatedData<Statement>;
    bankAccounts: { id: number; bank_name: string; account_number: string; currency: string }[];
}

export default function BankStatementsIndex({ statements, bankAccounts }: Props) {
    const { t } = useTranslation();
    return (
        <AppLayout>
            <Head title={t('bank.statements')} />
            <div className="mb-6">
                <h1 className="text-2xl font-bold text-gray-900">{t('bank.statements')}</h1>
                <p className="mt-1 text-sm text-gray-500">{t('bank.statements_subtitle')}</p>
            </div>

            <div className="mb-6"><StatementImport bankAccounts={bankAccounts} /></div>

            <Card>
                <CardContent className="p-0">
                    {statements.data.length === 0 ? (
                        <div className="py-12 text-center text-gray-500">{t('bank.no_statements')}</div>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('bank.date')}</TableHead>
                                    <TableHead>{t('bank.number')}</TableHead>
                                    <TableHead>{t('bank.account')}</TableHead>
                                    <TableHead className="text-right">{t('bank.in')}</TableHead>
                                    <TableHead className="text-right">{t('bank.out')}</TableHead>
                                    <TableHead className="text-right">{t('bank.closing')}</TableHead>
                                    <TableHead className="text-right">{t('bank.items')}</TableHead>
                                    <TableHead className="text-right">{t('bank.open_items')}</TableHead>
                                    <TableHead>{t('bank.source')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {statements.data.map((s) => (
                                    <TableRow key={s.id} className="cursor-pointer" onClick={() => router.visit(`/bank-statements/${s.id}`)}>
                                        <TableCell className="whitespace-nowrap">{formatDate(s.date)}</TableCell>
                                        <TableCell className="font-medium text-blue-600">{s.number ?? '—'}</TableCell>
                                        <TableCell className="text-xs text-gray-500">{s.bank_account ? `${s.bank_account.bank_name} · ${s.bank_account.account_number}` : '—'}</TableCell>
                                        <TableCell className="text-right text-green-700">{formatNumber(s.total_in, 2)}</TableCell>
                                        <TableCell className="text-right text-red-600">{formatNumber(s.total_out, 2)}</TableCell>
                                        <TableCell className="text-right">{s.closing_balance !== null ? formatNumber(s.closing_balance, 2) : '—'}</TableCell>
                                        <TableCell className="text-right">{s.transactions_count}</TableCell>
                                        <TableCell className={cn('text-right', s.open_count > 0 && 'font-semibold text-amber-600')}>{s.open_count || ''}</TableCell>
                                        <TableCell className="text-xs text-gray-500">{t(`bank.source_${s.source}`)}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </CardContent>
            </Card>
            <div className="mt-4"><Pagination links={statements.links} from={statements.from} to={statements.to} total={statements.total} /></div>
            <div className="mt-4 text-sm"><Link href="/bank-transactions" className="text-gray-500 hover:underline">{t('bank.manual_entry')} →</Link></div>
        </AppLayout>
    );
}

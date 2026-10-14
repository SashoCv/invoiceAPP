import { FormEventHandler } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import Pagination from '@/Components/Pagination';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import { Upload } from 'lucide-react';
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
    const form = useForm<{ file: File | null; bank_account_id: string }>({ file: null, bank_account_id: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post('/bank-statements/import', { forceFormData: true });
    };

    return (
        <AppLayout>
            <Head title={t('bank.statements')} />
            <div className="mb-6">
                <h1 className="text-2xl font-bold text-gray-900">{t('bank.statements')}</h1>
                <p className="mt-1 text-sm text-gray-500">{t('bank.statements_subtitle')}</p>
            </div>

            <Card className="mb-6">
                <CardHeader>
                    <CardTitle>{t('bank.import')}</CardTitle>
                    <CardDescription>{t('bank.import_hint')} {t('bank.api_hint')}</CardDescription>
                </CardHeader>
                <CardContent>
                    <form onSubmit={submit} className="flex flex-wrap items-end gap-3">
                        <div>
                            <Label>{t('bank.file')}</Label>
                            <Input type="file" accept=".xml,.txt,.sta,.mt940,.940,.csv" className="mt-1" onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} />
                        </div>
                        <div className="w-72">
                            <Label>{t('bank.account')}</Label>
                            <Select value={form.data.bank_account_id || '__auto__'} onValueChange={(v) => form.setData('bank_account_id', v === '__auto__' ? '' : v)}>
                                <SelectTrigger className="mt-1"><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="__auto__">{t('bank.account_auto')}</SelectItem>
                                    {bankAccounts.map((a) => (
                                        <SelectItem key={a.id} value={String(a.id)}>{a.bank_name} · {a.account_number} ({a.currency})</SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <Button type="submit" disabled={!form.data.file || form.processing} loading={form.processing}>
                            <Upload className="mr-2 h-4 w-4" />{t('bank.import')}
                        </Button>
                    </form>
                </CardContent>
            </Card>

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

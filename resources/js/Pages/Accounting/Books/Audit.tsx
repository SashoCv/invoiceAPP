import { Head, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import Pagination from '@/Components/Pagination';
import { Card, CardContent } from '@/Components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import type { PaginatedData } from '@/types';

interface Row { id: number; actor: string | null; action: string; subject_type: string; subject_id: number; label: string | null; changes: Record<string, unknown> | null; ip: string | null; created_at: string }

const TONE: Record<string, string> = { created: 'text-green-700', updated: 'text-blue-700', deleted: 'text-red-600' };

export default function Audit({ rows, types, filters }: { rows: PaginatedData<Row>; types: string[]; filters: { type?: string } }) {
    const { t } = useTranslation();
    const show = (v: unknown) => (v === null || v === undefined ? '—' : typeof v === 'object' ? JSON.stringify(v) : String(v));

    return (
        <AppLayout>
            <Head title={t('books.audit_title')} />
            <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900">{t('books.audit_title')}</h1>
                    <p className="mt-1 text-sm text-gray-500">{t('books.audit_hint')}</p>
                </div>
                <Select value={filters.type || '__all__'} onValueChange={(v) => router.get('/accounting/audit', v === '__all__' ? {} : { type: v })}>
                    <SelectTrigger className="w-56"><SelectValue /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="__all__">{t('books.all_types')}</SelectItem>
                        {types.map((ty) => <SelectItem key={ty} value={ty}>{ty}</SelectItem>)}
                    </SelectContent>
                </Select>
            </div>
            <Card>
                <CardContent className="p-0">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t('books.date')}</TableHead>
                                <TableHead>{t('books.actor')}</TableHead>
                                <TableHead>{t('books.action')}</TableHead>
                                <TableHead>{t('books.subject')}</TableHead>
                                <TableHead>{t('books.changes')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {rows.data.map((r) => (
                                <TableRow key={r.id}>
                                    <TableCell className="whitespace-nowrap text-xs text-gray-500">{new Date(r.created_at).toLocaleString('mk-MK')}</TableCell>
                                    <TableCell className="text-sm">{r.actor ?? '—'}</TableCell>
                                    <TableCell className={cn('text-sm font-medium', TONE[r.action])}>{t(`books.action_${r.action}`)}</TableCell>
                                    <TableCell className="text-sm">{r.label ?? `${r.subject_type} #${r.subject_id}`}</TableCell>
                                    <TableCell className="max-w-lg text-xs text-gray-500">
                                        {r.action === 'updated' && r.changes
                                            ? Object.entries(r.changes).map(([k, v]) => (
                                                  <div key={k} className="truncate"><span className="font-mono">{k}</span>: {show((v as unknown[])[0])} → {show((v as unknown[])[1])}</div>
                                              ))
                                            : null}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
            <div className="mt-4"><Pagination links={rows.links} from={rows.from} to={rows.to} total={rows.total} /></div>
        </AppLayout>
    );
}

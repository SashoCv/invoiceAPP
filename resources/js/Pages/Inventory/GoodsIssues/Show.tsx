import { Head, Link } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import StatCard from '@/Components/StatCard';
import Panel from '@/Components/Dashboard/Panel';
import DocumentHeader, { DetailList } from '@/Components/Documents/DocumentHeader';
import { useTranslation } from '@/hooks/use-translation';
import { formatNumber, formatDate } from '@/lib/utils';
import { Download, Pencil, Printer } from 'lucide-react';

interface Movement {
    id: number;
    quantity: number;
    quantity_before: number;
    quantity_after: number;
    cost_price: number | null;
    tax_rate: number;
    article: { id: number; name: string; unit: string } | null;
}

interface GoodsIssue {
    id: number;
    issue_number: string;
    date: string;
    notes: string | null;
    client_id: number | null;
    client: { id: number; name: string; company: string | null } | null;
    created_at: string;
}

interface Props {
    issue: GoodsIssue;
    movements: Movement[];
}

export default function GoodsIssueShow({ issue, movements }: Props) {
    const { t } = useTranslation();
    const client = issue.client ? issue.client.company || issue.client.name : null;
    // Issues are stored with a positive quantity; value at the moving average cost (без ДДВ)
    const lines = movements.map((m) => {
        const qty = Math.abs(Number(m.quantity_after) - Number(m.quantity_before)) || Math.abs(Number(m.quantity));
        return { ...m, qty, value: m.cost_price ? qty * Number(m.cost_price) : 0 };
    });
    const totalValue = lines.reduce((s, l) => s + l.value, 0);

    return (
        <AppLayout>
            <Head title={`${t('inventory.goods_issue')} ${issue.issue_number}`} />

            <div className="space-y-6">
                <DocumentHeader
                    backHref="/goods-issues"
                    backLabel={t('inventory.back_to_issues')}
                    title={issue.issue_number}
                    subtitle={[formatDate(issue.date), client].filter(Boolean).join(' · ')}
                    actions={
                        <>
                            <Button variant="ghost" className="text-gray-600" asChild>
                                <a href={`/goods-issues/${issue.id}/pdf/preview`} target="_blank" rel="noopener noreferrer" className="flex items-center gap-1.5"><Printer className="h-4 w-4" />{t('invoices.print_pdf')}</a>
                            </Button>
                            <Button variant="outline" asChild>
                                <a href={`/goods-issues/${issue.id}/pdf`} className="flex items-center gap-1.5"><Download className="h-4 w-4" />{t('inventory.download_pdf')}</a>
                            </Button>
                            <Button asChild>
                                <Link href={`/goods-issues/${issue.id}/edit`} className="flex items-center gap-1.5"><Pencil className="h-4 w-4" />{t('inventory.edit_goods_issue')}</Link>
                            </Button>
                        </>
                    }
                />

                <div className="grid grid-cols-2 gap-4 xl:grid-cols-4">
                    <StatCard label={t('inventory.cost_value')} value={formatNumber(totalValue, 2)} unit="MKD" note={t('inventory.issue_cost_note')} />
                    <StatCard label={t('inventory.receipt_items')} value={String(movements.length)} />
                </div>

                <Panel title={t('inventory.doc_details')}>
                    <DetailList items={[
                        { label: t('inventory.receipt_date'), value: formatDate(issue.date) },
                        { label: t('inventory.issue_client'), value: issue.client ? <Link href={`/clients/${issue.client.id}`} className="text-blue-600 hover:text-blue-700">{client}</Link> : null },
                        { label: t('inventory.receipt_notes'), value: issue.notes, wide: true },
                    ]} />
                </Panel>

                <Panel title={t('inventory.receipt_items')}>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b border-gray-100 bg-gray-50/60 text-xs text-gray-500">
                                    <th className="px-5 py-2.5 text-left font-medium">{t('inventory.name')}</th>
                                    <th className="px-3 py-2.5 text-right font-medium">{t('inventory.quantity')}</th>
                                    <th className="px-3 py-2.5 text-right font-medium">{t('inventory.cost_price')}</th>
                                    <th className="px-3 py-2.5 text-right font-medium">{t('inventory.cost_value')}</th>
                                    <th className="hidden px-3 py-2.5 text-right font-medium md:table-cell">{t('inventory.movement_before')}</th>
                                    <th className="hidden px-5 py-2.5 text-right font-medium md:table-cell">{t('inventory.movement_after')}</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100">
                                {lines.map((m) => (
                                    <tr key={m.id} className="hover:bg-gray-50">
                                        <td className="px-5 py-2.5 font-medium text-gray-900">
                                            {m.article ? <Link href={`/inventory/${m.article.id}`} className="hover:text-blue-600">{m.article.name}</Link> : '-'}
                                        </td>
                                        <td className="whitespace-nowrap px-3 py-2.5 text-right tabular-nums text-gray-900">{formatNumber(m.qty, 2)} <span className="text-xs text-gray-400">{m.article?.unit}</span></td>
                                        <td className="whitespace-nowrap px-3 py-2.5 text-right tabular-nums text-gray-600">{m.cost_price ? formatNumber(Number(m.cost_price), 2) : '—'}</td>
                                        <td className="whitespace-nowrap px-3 py-2.5 text-right font-medium tabular-nums text-gray-900">{m.cost_price ? formatNumber(m.value, 2) : '—'}</td>
                                        <td className="hidden px-3 py-2.5 text-right tabular-nums text-gray-500 md:table-cell">{formatNumber(Number(m.quantity_before), 2)}</td>
                                        <td className="hidden px-5 py-2.5 text-right tabular-nums text-gray-500 md:table-cell">{formatNumber(Number(m.quantity_after), 2)}</td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot>
                                <tr className="border-t border-gray-200 bg-gray-50/60 font-semibold text-gray-900">
                                    <td className="px-5 py-2.5" colSpan={3}>{t('inventory.card_total')}</td>
                                    <td className="px-3 py-2.5 text-right tabular-nums">{formatNumber(totalValue, 2)}</td>
                                    <td className="hidden md:table-cell" colSpan={2} />
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </Panel>
            </div>
        </AppLayout>
    );
}

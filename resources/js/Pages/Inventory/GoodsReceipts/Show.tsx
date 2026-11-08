import { Head, Link } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import StatCard from '@/Components/StatCard';
import Panel from '@/Components/Dashboard/Panel';
import DocumentHeader, { DetailList } from '@/Components/Documents/DocumentHeader';
import { useTranslation } from '@/hooks/use-translation';
import { formatNumber, formatDate } from '@/lib/utils';
import { Download, FileText, Pencil } from 'lucide-react';

interface Movement {
    id: number;
    quantity: number;
    quantity_before: number;
    quantity_after: number;
    cost_price: number | null;
    tax_rate: number;
    article: { id: number; name: string; unit: string } | null;
}

interface GoodsReceipt {
    id: number;
    receipt_number: string;
    date: string;
    notes: string | null;
    total_cost: number;
    created_at: string;
    type?: 'purchase' | 'customer_return' | 'opening';
    dependent_costs?: number | string;
    invoice?: { id: number; invoice_number: string } | null;
    supplier?: { id: number; name: string; company: string | null } | null;
    incoming_invoice?: { id: number; invoice_number: string | null; date: string } | null;
}

interface Props {
    receipt: GoodsReceipt;
    movements: Movement[];
}

export default function GoodsReceiptShow({ receipt, movements }: Props) {
    const { t } = useTranslation();
    const type = receipt.type ?? 'purchase';
    const lines = movements.map((m) => {
        const net = m.cost_price ? Number(m.quantity) * Number(m.cost_price) : 0;
        return { ...m, net, vat: net * (Number(m.tax_rate) || 0) / 100 };
    });
    const totals = lines.reduce((s, l) => ({ net: s.net + l.net, vat: s.vat + l.vat }), { net: 0, vat: 0 });
    const supplier = receipt.supplier ? receipt.supplier.company || receipt.supplier.name : null;

    return (
        <AppLayout>
            <Head title={`${t('inventory.goods_receipt')} ${receipt.receipt_number}`} />

            <div className="space-y-6">
                <DocumentHeader
                    backHref="/goods-receipts"
                    backLabel={t('inventory.back_to_receipts')}
                    title={receipt.receipt_number}
                    chip={type !== 'purchase' ? t(`inventory.receipt_type_${type}`) : null}
                    subtitle={[formatDate(receipt.date), supplier].filter(Boolean).join(' · ')}
                    actions={
                        <>
                            <Button variant="ghost" className="text-gray-600" asChild>
                                <a href={`/goods-receipts/${receipt.id}/plt`} target="_blank" rel="noopener noreferrer" title={t('inventory.plt_hint')} className="flex items-center gap-1.5"><FileText className="h-4 w-4" />{t('inventory.plt')}</a>
                            </Button>
                            <Button variant="outline" asChild>
                                <a href={`/goods-receipts/${receipt.id}/pdf`} target="_blank" rel="noopener noreferrer" className="flex items-center gap-1.5"><Download className="h-4 w-4" />{t('inventory.download_pdf')}</a>
                            </Button>
                            <Button asChild>
                                <Link href={`/goods-receipts/${receipt.id}/edit`} className="flex items-center gap-1.5"><Pencil className="h-4 w-4" />{t('inventory.edit_goods_receipt')}</Link>
                            </Button>
                        </>
                    }
                />

                <div className="grid grid-cols-2 gap-4 xl:grid-cols-4">
                    <StatCard label={t('inventory.total_cost')} value={formatNumber(Number(receipt.total_cost), 2)} unit="MKD" note={t('inventory.receipt_items') + ': ' + movements.length} />
                    {Number(receipt.dependent_costs) > 0 && (
                        <StatCard label={t('inventory.dependent_costs')} value={formatNumber(Number(receipt.dependent_costs), 2)} unit="MKD" />
                    )}
                </div>

                <Panel title={t('inventory.doc_details')}>
                    <DetailList items={[
                        { label: t('inventory.receipt_date'), value: formatDate(receipt.date) },
                        { label: t('inventory.receipt_type'), value: t(`inventory.receipt_type_${type}`) },
                        { label: t('inventory.supplier'), value: receipt.supplier ? <Link href={`/clients/${receipt.supplier.id}?side=suppliers`} className="text-blue-600 hover:text-blue-700">{supplier}</Link> : null },
                        { label: t('inventory.supplier_document'), value: (receipt as { supplier_document?: string | null }).supplier_document ?? null },
                        { label: t('inventory.incoming_invoice'), value: receipt.incoming_invoice?.invoice_number ?? null },
                        { label: t('inventory.return_invoice'), value: receipt.invoice ? <Link href={`/invoices/${receipt.invoice.id}`} className="text-blue-600 hover:text-blue-700">{receipt.invoice.invoice_number}</Link> : null },
                        { label: t('inventory.receipt_notes'), value: receipt.notes, wide: true },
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
                                    <th className="hidden px-3 py-2.5 text-right font-medium sm:table-cell">{t('expenses.tax_rate')}</th>
                                    <th className="px-3 py-2.5 text-right font-medium">{t('inventory.net_value')}</th>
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
                                        <td className="whitespace-nowrap px-3 py-2.5 text-right tabular-nums text-gray-900">{formatNumber(Number(m.quantity), 2)} <span className="text-xs text-gray-400">{m.article?.unit}</span></td>
                                        <td className="whitespace-nowrap px-3 py-2.5 text-right tabular-nums text-gray-600">{m.cost_price ? formatNumber(Number(m.cost_price), 2) : '—'}</td>
                                        <td className="hidden px-3 py-2.5 text-right tabular-nums text-gray-500 sm:table-cell">{formatNumber(Number(m.tax_rate) || 0, 0)}%</td>
                                        <td className="whitespace-nowrap px-3 py-2.5 text-right font-medium tabular-nums text-gray-900">{m.cost_price ? formatNumber(m.net, 2) : '—'}</td>
                                        <td className="hidden px-3 py-2.5 text-right tabular-nums text-gray-500 md:table-cell">{formatNumber(Number(m.quantity_before), 2)}</td>
                                        <td className="hidden px-5 py-2.5 text-right tabular-nums text-gray-500 md:table-cell">{formatNumber(Number(m.quantity_after), 2)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <div className="flex justify-end border-t border-gray-100 px-5 py-4">
                        <dl className="w-full max-w-xs space-y-1.5 text-sm">
                            <div className="flex justify-between text-gray-600"><dt>{t('inventory.net_value')}</dt><dd className="tabular-nums">{formatNumber(totals.net, 2)}</dd></div>
                            <div className="flex justify-between text-gray-600"><dt>{t('inventory.vat_amount')}</dt><dd className="tabular-nums">{formatNumber(totals.vat, 2)}</dd></div>
                            <div className="flex justify-between border-t border-gray-200 pt-1.5 font-semibold text-gray-900"><dt>{t('inventory.gross_value')}</dt><dd className="tabular-nums">{formatNumber(totals.net + totals.vat, 2)} MKD</dd></div>
                        </dl>
                    </div>
                </Panel>
            </div>
        </AppLayout>
    );
}

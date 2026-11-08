import { Head } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import ReceiptForm, { type ArticleOption } from '@/Components/Inventory/ReceiptForm';
import type { ReceiptType, SupplierOption } from '@/Components/Inventory/ReceiptTypeFields';
import { useTranslation } from '@/hooks/use-translation';

interface Movement {
    id: number;
    quantity: number;
    cost_price: number | null;
    tax_rate?: number | null;
    article_id: number;
    article: { id: number; name: string; unit: string } | null;
}

interface GoodsReceipt {
    id: number;
    receipt_number: string;
    date: string;
    notes: string | null;
    total_cost: number;
    type: ReceiptType;
    invoice_id: number | null;
    dependent_costs: number | string;
    supplier_id?: number | null;
    supplier_document?: string | null;
    incoming_invoice_id?: number | null;
}

interface Props {
    receipt: GoodsReceipt;
    articles: ArticleOption[];
    movements: Movement[];
    invoices: { id: number; label: string }[];
    suppliers?: SupplierOption[];
}

export default function EditGoodsReceipt({ receipt, articles, movements, invoices, suppliers = [] }: Props) {
    const { t } = useTranslation();

    return (
        <AppLayout>
            <Head title={`${t('inventory.edit_goods_receipt')} ${receipt.receipt_number}`} />
            <ReceiptForm
                title={`${t('inventory.edit_goods_receipt')} ${receipt.receipt_number}`}
                subtitle={t('inventory.edit_goods_receipt_subtitle')}
                backHref={`/goods-receipts/${receipt.id}`}
                backLabel={t('inventory.back_to_receipt')}
                submitLabel={t('inventory.update_receipt')}
                action={`/goods-receipts/${receipt.id}`}
                method="put"
                initial={{
                    date: String(receipt.date).slice(0, 10),
                    notes: receipt.notes || '',
                    type: receipt.type || 'purchase',
                    invoice_id: receipt.invoice_id ? String(receipt.invoice_id) : '',
                    dependent_costs: Number(receipt.dependent_costs) > 0 ? String(receipt.dependent_costs) : '',
                    supplier_id: receipt.supplier_id ? String(receipt.supplier_id) : '',
                    supplier_document: receipt.supplier_document ?? '',
                    incoming_invoice_id: receipt.incoming_invoice_id ? String(receipt.incoming_invoice_id) : '',
                }}
                initialLines={movements.map((m) => ({
                    article_id: String(m.article_id),
                    quantity: String(Math.trunc(Number(m.quantity))),
                    cost_price: m.cost_price == null ? '' : String(Number(m.cost_price)),
                    tax_rate: String(m.tax_rate == null ? 18 : Number(m.tax_rate)),
                }))}
                articles={articles}
                invoices={invoices}
                suppliers={suppliers}
            />
        </AppLayout>
    );
}

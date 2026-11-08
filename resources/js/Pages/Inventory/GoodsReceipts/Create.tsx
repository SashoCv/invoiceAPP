import { Head } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import ReceiptForm, { type ArticleOption } from '@/Components/Inventory/ReceiptForm';
import type { SupplierOption } from '@/Components/Inventory/ReceiptTypeFields';
import { useTranslation } from '@/hooks/use-translation';

interface Props {
    articles: ArticleOption[];
    invoices: { id: number; label: string }[];
    suppliers?: SupplierOption[];
}

export default function CreateGoodsReceipt({ articles, invoices, suppliers = [] }: Props) {
    const { t } = useTranslation();

    return (
        <AppLayout>
            <Head title={t('inventory.create_goods_receipt')} />
            <ReceiptForm
                title={t('inventory.new_goods_receipt')}
                subtitle={t('inventory.create_goods_receipt_subtitle')}
                backHref="/goods-receipts"
                backLabel={t('inventory.back_to_receipts')}
                submitLabel={t('inventory.save_receipt')}
                action="/goods-receipts"
                method="post"
                initial={{
                    date: new Date().toISOString().split('T')[0],
                    notes: '',
                    type: 'purchase',
                    invoice_id: '',
                    dependent_costs: '',
                    supplier_id: '',
                    supplier_document: '',
                    incoming_invoice_id: '',
                }}
                articles={articles}
                invoices={invoices}
                suppliers={suppliers}
            />
        </AppLayout>
    );
}

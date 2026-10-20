import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { formatNumber } from '@/lib/utils';

export type ReceiptType = 'purchase' | 'customer_return' | 'opening';

export interface ReceiptTypeData {
    type: ReceiptType;
    invoice_id: string;
    dependent_costs: string;
    supplier_id?: string;
    incoming_invoice_id?: string;
}

export interface SupplierOption {
    id: number;
    name: string;
    invoices: { id: number; number: string; date: string | null; amount: number }[];
}

interface Props {
    data: ReceiptTypeData;
    setData: (field: keyof ReceiptTypeData, value: string) => void;
    invoices: { id: number; label: string }[];
    suppliers?: SupplierOption[];
    errors: Partial<Record<keyof ReceiptTypeData, string>>;
}

/**
 * Type of a goods receipt: набавка (with зависни трошоци), поврат од купувач (optionally
 * linked to the invoice, so the goods come back at the cost they left at) or почетна состојба.
 */
export default function ReceiptTypeFields({ data, setData, invoices, suppliers = [], errors }: Props) {
    const { t } = useTranslation();
    const supplier = suppliers.find((s) => String(s.id) === data.supplier_id);

    return (
        <>
            <div>
                <Label className="text-sm text-gray-700">{t('inventory.receipt_type')}</Label>
                <Select value={data.type} onValueChange={(v) => setData('type', v)}>
                    <SelectTrigger className="mt-1.5">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="purchase">{t('inventory.receipt_type_purchase')}</SelectItem>
                        <SelectItem value="customer_return">{t('inventory.receipt_type_customer_return')}</SelectItem>
                        <SelectItem value="opening">{t('inventory.receipt_type_opening')}</SelectItem>
                    </SelectContent>
                </Select>
            </div>


            {data.type === 'purchase' && suppliers.length > 0 && (
                <>
                    <div>
                        <Label className="text-sm text-gray-700">{t('partners.supplier')}</Label>
                        <Select
                            value={data.supplier_id || '__none__'}
                            onValueChange={(v) => {
                                setData('supplier_id', v === '__none__' ? '' : v);
                                setData('incoming_invoice_id', '');
                            }}
                        >
                            <SelectTrigger className="mt-1.5"><SelectValue /></SelectTrigger>
                            <SelectContent>
                                <SelectItem value="__none__">{t('partners.none')}</SelectItem>
                                {suppliers.map((s) => (
                                    <SelectItem key={s.id} value={String(s.id)}>{s.name}</SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div>
                        <Label className="text-sm text-gray-700">{t('partners.incoming_invoice')}</Label>
                        <Select
                            value={data.incoming_invoice_id || '__none__'}
                            onValueChange={(v) => setData('incoming_invoice_id', v === '__none__' ? '' : v)}
                            disabled={!supplier || supplier.invoices.length === 0}
                        >
                            <SelectTrigger className="mt-1.5"><SelectValue /></SelectTrigger>
                            <SelectContent>
                                <SelectItem value="__none__">{t('partners.none')}</SelectItem>
                                {supplier?.invoices.map((i) => (
                                    <SelectItem key={i.id} value={String(i.id)}>
                                        {i.number} · {i.date} · {formatNumber(i.amount, 2)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </>
            )}

            {data.type === 'purchase' && (
                <div>
                    <Label className="text-sm text-gray-700">{t('inventory.dependent_costs_label')}</Label>
                    <Input
                        type="number"
                        step="0.01"
                        min="0"
                        value={data.dependent_costs}
                        onChange={(e) => setData('dependent_costs', e.target.value)}
                        className="mt-1.5"
                        error={errors.dependent_costs}
                    />
                    <p className="mt-1 text-xs text-gray-500">{t('inventory.dependent_costs_hint')}</p>
                </div>
            )}

            {data.type === 'customer_return' && (
                <div>
                    <Label className="text-sm text-gray-700">{t('inventory.return_invoice')}</Label>
                    <Select value={data.invoice_id || '__none__'} onValueChange={(v) => setData('invoice_id', v === '__none__' ? '' : v)}>
                        <SelectTrigger className="mt-1.5">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="__none__">{t('inventory.return_invoice_none')}</SelectItem>
                            {invoices.map((i) => (
                                <SelectItem key={i.id} value={String(i.id)}>{i.label}</SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <p className="mt-1 text-xs text-gray-500">{t('inventory.return_invoice_hint')}</p>
                </div>
            )}

            {data.type === 'opening' && (
                <p className="self-end text-xs text-gray-500 sm:col-span-2">{t('inventory.receipt_type_opening_hint')}</p>
            )}
        </>
    );
}

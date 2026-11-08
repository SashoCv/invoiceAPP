import { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import StatCard from '@/Components/StatCard';
import Panel from '@/Components/Dashboard/Panel';
import DeleteConfirmDialog from '@/Components/DeleteConfirmDialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogFooter,
} from '@/Components/ui/dialog';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatNumber, formatDate } from '@/lib/utils';
import { ArrowLeft, FileText, PackagePlus, Pencil, Trash2 } from 'lucide-react';
import type { Article, StockMovement } from '@/types';
import { DateInput } from '@/Components/ui/date-input';

interface CardRow {
    key: string;
    date: string;
    type: string;
    label: string;
    number: string | null;
    partner: string | null;
    url: string | null;
    in: number;
    out: number;
    unit_cost: number | null;
    estimated: boolean;
    value_in: number;
    value_out: number;
    balance: number;
    balance_value: number;
}

interface ShowProps {
    item: Article;
    movements: StockMovement[];
    avgCost: number | null;
    card: CardRow[];
}

const REASONS_IN = ['opening', 'surplus', 'other'];
const REASONS_OUT = ['shortage', 'writeoff', 'other'];
const todayStr = () => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

const stockDot: Record<string, string> = { in_stock: 'bg-emerald-500', low_stock: 'bg-amber-400', out_of_stock: 'bg-red-500' };

/** Signed change from the before/after balances (some older issues were stored with a positive quantity) */
const delta = (m: { quantity: number; quantity_before: number; quantity_after: number }) => Number(m.quantity_after) - Number(m.quantity_before);

export default function ShowInventoryItem({ item, movements, avgCost, card }: ShowProps) {
    const { t } = useTranslation();
    const cardTotals = card.reduce(
        (sum, r) => ({ in: sum.in + r.in, out: sum.out + r.out, value_in: sum.value_in + r.value_in, value_out: sum.value_out + r.value_out }),
        { in: 0, out: 0, value_in: 0, value_out: 0 },
    );
    const cardEnd = card.length ? card[card.length - 1] : null;
    const metgUrl = card.length ? `/accounting-reports/metg/${item.id}?date_from=${card[0].date}&date_to=${todayStr()}` : null;
    const [adjustOpen, setAdjustOpen] = useState(false);
    const [deleting, setDeleting] = useState<StockMovement | null>(null);
    const hasDeletable = movements.some((m) => m.deletable);

    const adjustForm = useForm({
        type: 'receipt',
        quantity: 0,
        notes: '',
        reason: 'surplus',
        date: todayStr(),
        cost_price: avgCost !== null ? String(avgCost) : '',
    });

    // Direction of the change: Прием adds, Издавање removes, Корекција sets the quantity
    const change = adjustForm.data.type === 'receipt'
        ? adjustForm.data.quantity
        : adjustForm.data.type === 'issue'
            ? -adjustForm.data.quantity
            : adjustForm.data.quantity - Number(item.stock_quantity);
    // Прием is always an input and Издавање an output; Корекција depends on the new quantity
    const isInput = adjustForm.data.type === 'receipt' || (adjustForm.data.type === 'adjustment' && change > 0);
    const reasons = isInput ? REASONS_IN : REASONS_OUT;
    const reason = reasons.includes(adjustForm.data.reason) ? adjustForm.data.reason : reasons[isInput ? 1 : 0];
    const costRequired = isInput && avgCost === null;

    const reasonLabel = (r?: string | null) => (r ? t(`inventory.reason_${r}`) : '');

    const handleAdjust = (e: React.FormEvent) => {
        e.preventDefault();
        adjustForm.transform((data) => ({
            ...data,
            reason,
            cost_price: isInput && data.cost_price !== '' ? data.cost_price : null,
        }));
        adjustForm.post(`/inventory/${item.id}/adjust-stock`, {
            onSuccess: () => {
                setAdjustOpen(false);
                adjustForm.reset();
            },
        });
    };

    return (
        <AppLayout>
            <Head title={item.name} />

            <div className="space-y-6">
                <div>
                    <Link href="/inventory" className="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-800">
                        <ArrowLeft className="h-4 w-4" />{t('inventory.back_to_list')}
                    </Link>
                    <div className="mt-3 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                        <div className="min-w-0">
                            <h1 className="truncate text-2xl font-semibold tracking-tight text-gray-900">{item.name}</h1>
                            <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-gray-500">
                                {(item.code || item.sku) && <span className="tabular-nums">{item.code || item.sku}</span>}
                                <span>{item.unit}</span>
                                <span className="flex items-center gap-1.5"><span className={cn('h-1.5 w-1.5 rounded-full', stockDot[item.stock_status] || 'bg-gray-300')} />{t(`inventory.${item.stock_status}`)}</span>
                                {item.description && <span className="truncate">{item.description}</span>}
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            {metgUrl && (
                                <Button variant="ghost" className="text-gray-600" asChild>
                                    <a href={metgUrl} target="_blank" rel="noreferrer" className="flex items-center gap-1.5"><FileText className="h-4 w-4" />{t('inventory.metg_pdf')}</a>
                                </Button>
                            )}
                            <Button variant="outline" asChild><Link href={`/articles/${item.id}/edit`} className="flex items-center gap-1.5"><Pencil className="h-4 w-4" />{t('articles.edit')}</Link></Button>
                            <Button onClick={() => setAdjustOpen(true)} className="flex items-center gap-1.5"><PackagePlus className="h-4 w-4" />{t('inventory.adjust_stock')}</Button>
                        </div>
                    </div>
                </div>

                <div className="grid grid-cols-2 gap-4 xl:grid-cols-4">
                    <StatCard label={t('inventory.current_stock')} value={formatNumber(Number(item.stock_quantity), 2)} unit={item.unit}
                        tone={item.stock_status === 'out_of_stock' ? 'alert' : undefined}
                        note={`${t('inventory.low_stock_threshold')}: ${formatNumber(Number(item.low_stock_threshold), 0)} ${item.unit}`} />
                    <StatCard label={t('inventory.col_unit_cost')} value={avgCost !== null ? formatNumber(avgCost, 2) : '—'} unit={avgCost !== null ? 'MKD' : undefined} note={t('inventory.avg_cost_note')} />
                    <StatCard label={t('inventory.dashboard_stock_value')} value={formatNumber(cardEnd?.balance_value ?? 0, 2)} unit="MKD" note={t('inventory.card_balance_value')} />
                    <StatCard label={t('inventory.col_sale_price')} value={formatNumber(Number(item.price), 2)} unit="MKD"
                        note={`${t('inventory.tax_rate')} ${formatNumber(Number(item.tax_rate), 0)}% · ${t('articles.col_price_gross')} ${formatNumber(Number(item.price) * (1 + Number(item.tax_rate) / 100), 2)}`} />
                </div>

                <Panel title={t('inventory.analytical_card')} subtitle={t('inventory.analytical_card_hint')}>
                    {card.length === 0 ? (
                        <p className="px-5 py-12 text-center text-sm text-gray-500">{t('inventory.no_movements')}</p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b border-gray-100 bg-gray-50/60 text-xs text-gray-500">
                                        <th className="px-5 py-2.5 text-left font-medium">{t('inventory.movement_date')}</th>
                                        <th className="px-3 py-2.5 text-left font-medium">{t('inventory.card_document')}</th>
                                        <th className="hidden px-3 py-2.5 text-left font-medium md:table-cell">{t('inventory.card_partner')}</th>
                                        <th className="px-3 py-2.5 text-right font-medium">{t('inventory.card_in')}</th>
                                        <th className="px-3 py-2.5 text-right font-medium">{t('inventory.card_out')}</th>
                                        <th className="px-3 py-2.5 text-right font-medium">{t('inventory.card_balance')}</th>
                                        <th className="hidden px-3 py-2.5 text-right font-medium sm:table-cell">{t('inventory.card_unit_cost')}</th>
                                        <th className="hidden px-3 py-2.5 text-right font-medium lg:table-cell">{t('inventory.card_value')}</th>
                                        <th className="px-5 py-2.5 text-right font-medium">{t('inventory.card_balance_value')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-100">
                                    {card.map((r) => (
                                        <tr key={r.key} className="hover:bg-gray-50">
                                            <td className="whitespace-nowrap px-5 py-2.5 text-gray-600">{formatDate(r.date)}</td>
                                            <td className="whitespace-nowrap px-3 py-2.5">
                                                <span className="text-gray-500">{r.label}</span>
                                                {r.number && (r.url
                                                    ? <Link href={r.url} className="ml-1.5 font-medium text-blue-600 hover:text-blue-700">{r.number}</Link>
                                                    : <span className="ml-1.5 font-medium text-gray-900">{r.number}</span>)}
                                            </td>
                                            <td className="hidden max-w-[12rem] truncate px-3 py-2.5 text-gray-500 md:table-cell">{r.partner || ''}</td>
                                            <td className="px-3 py-2.5 text-right tabular-nums text-gray-900">{r.in ? formatNumber(r.in, 2) : ''}</td>
                                            <td className="px-3 py-2.5 text-right tabular-nums text-gray-900">{r.out ? formatNumber(r.out, 2) : ''}</td>
                                            <td className={cn('px-3 py-2.5 text-right font-medium tabular-nums', r.balance < 0 ? 'text-red-600' : 'text-gray-900')}>{formatNumber(r.balance, 2)}</td>
                                            <td className="hidden px-3 py-2.5 text-right tabular-nums text-gray-500 sm:table-cell" title={r.estimated ? t('inventory.card_estimated') : undefined}>
                                                {r.unit_cost !== null ? formatNumber(r.unit_cost, 2) : '—'}{r.estimated ? '*' : ''}
                                            </td>
                                            <td className="hidden px-3 py-2.5 text-right tabular-nums text-gray-600 lg:table-cell">{formatNumber(r.value_in - r.value_out, 2)}</td>
                                            <td className="px-5 py-2.5 text-right tabular-nums text-gray-900">{formatNumber(r.balance_value, 2)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                                <tfoot>
                                    <tr className="border-t border-gray-200 bg-gray-50/60 font-semibold text-gray-900">
                                        <td className="px-5 py-2.5" colSpan={2}>{t('inventory.card_total')}</td>
                                        <td className="hidden md:table-cell" />
                                        <td className="px-3 py-2.5 text-right tabular-nums">{formatNumber(cardTotals.in, 2)}</td>
                                        <td className="px-3 py-2.5 text-right tabular-nums">{formatNumber(cardTotals.out, 2)}</td>
                                        <td className="px-3 py-2.5 text-right tabular-nums">{formatNumber(cardEnd?.balance ?? 0, 2)}</td>
                                        <td className="hidden sm:table-cell" />
                                        <td className="hidden px-3 py-2.5 text-right tabular-nums lg:table-cell">{formatNumber(cardTotals.value_in - cardTotals.value_out, 2)}</td>
                                        <td className="px-5 py-2.5 text-right tabular-nums">{formatNumber(cardEnd?.balance_value ?? 0, 2)}</td>
                                    </tr>
                                </tfoot>
                            </table>
                            {cardEnd && Math.abs(cardEnd.balance - Number(item.stock_quantity)) > 0.001 && (
                                <div className="border-t border-amber-200 bg-amber-50 px-5 py-3 text-sm text-amber-800">
                                    {t('inventory.card_mismatch', { card: formatNumber(cardEnd.balance, 2), stock: formatNumber(Number(item.stock_quantity), 2) })}
                                </div>
                            )}
                        </div>
                    )}
                </Panel>

                <Panel title={t('inventory.stock_history')}>
                    {movements.length === 0 ? (
                        <p className="px-5 py-12 text-center text-sm text-gray-500">{t('inventory.no_movements')}</p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b border-gray-100 bg-gray-50/60 text-xs text-gray-500">
                                        <th className="px-5 py-2.5 text-left font-medium">{t('inventory.movement_date')}</th>
                                        <th className="px-3 py-2.5 text-left font-medium">{t('inventory.movement_type')}</th>
                                        <th className="px-3 py-2.5 text-right font-medium">{t('inventory.movement_quantity')}</th>
                                        <th className="hidden px-3 py-2.5 text-right font-medium sm:table-cell">{t('inventory.movement_before')}</th>
                                        <th className="hidden px-3 py-2.5 text-right font-medium sm:table-cell">{t('inventory.movement_after')}</th>
                                        <th className="hidden px-5 py-2.5 text-left font-medium md:table-cell">{t('inventory.movement_notes')}</th>
                                        {hasDeletable && <th className="w-12 pr-3"><span className="sr-only">{t('inventory.actions')}</span></th>}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-100">
                                    {movements.map((m) => (
                                        <tr key={m.id} className="hover:bg-gray-50">
                                            <td className="whitespace-nowrap px-5 py-2.5 text-gray-600">{formatDate(m.document_date || m.created_at)}</td>
                                            <td className="whitespace-nowrap px-3 py-2.5 text-gray-700">
                                                {t(`inventory.type_${m.type}`)}
                                                {m.reason && <span className="ml-1.5 text-xs text-gray-400">{reasonLabel(m.reason)}</span>}
                                            </td>
                                            <td className={cn('px-3 py-2.5 text-right font-medium tabular-nums', delta(m) < 0 ? 'text-red-600' : 'text-emerald-700')}>
                                                {delta(m) > 0 ? '+' : ''}{formatNumber(delta(m), 2)}
                                            </td>
                                            <td className="hidden px-3 py-2.5 text-right tabular-nums text-gray-500 sm:table-cell">{formatNumber(Number(m.quantity_before), 2)}</td>
                                            <td className="hidden px-3 py-2.5 text-right tabular-nums text-gray-500 sm:table-cell">{formatNumber(Number(m.quantity_after), 2)}</td>
                                            <td className="hidden max-w-xs truncate px-5 py-2.5 text-gray-500 md:table-cell">{m.notes || <span className="text-gray-300">—</span>}</td>
                                            {hasDeletable && (
                                                <td className="py-1.5 pr-3 text-right">
                                                    {m.deletable && (
                                                        <button type="button" onClick={() => setDeleting(m)} title={t('inventory.delete_movement')} aria-label={t('inventory.delete_movement')}
                                                            className="inline-flex h-8 w-8 items-center justify-center rounded-md text-gray-400 transition-colors hover:bg-red-50 hover:text-red-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500/40">
                                                            <Trash2 className="h-4 w-4" />
                                                        </button>
                                                    )}
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Panel>
            </div>

            {deleting && (
                <DeleteConfirmDialog
                    open={!!deleting}
                    onOpenChange={(open) => !open && setDeleting(null)}
                    title={t('inventory.delete_movement_title')}
                    description={t('inventory.delete_movement_desc', {
                        date: formatDate(deleting.document_date || deleting.created_at),
                        change: `${delta(deleting) > 0 ? '+' : ''}${formatNumber(delta(deleting), 2)}`,
                        stock: formatNumber(Number(item.stock_quantity) - delta(deleting), 2),
                        unit: item.unit,
                    })}
                    deleteUrl={`/inventory/${item.id}/movements/${deleting.id}`}
                />
            )}

            {/* Stock Adjustment Dialog */}
            <Dialog open={adjustOpen} onOpenChange={setAdjustOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('inventory.adjust_stock')}</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={handleAdjust} className="space-y-4">
                        <div>
                            <Label>{t('inventory.adjustment_type')}</Label>
                            <Select
                                value={adjustForm.data.type}
                                onValueChange={(val) => adjustForm.setData('type', val)}
                            >
                                <SelectTrigger className="mt-1">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="receipt">{t('inventory.receipt')}</SelectItem>
                                    <SelectItem value="issue">{t('inventory.issue')}</SelectItem>
                                    <SelectItem value="adjustment">{t('inventory.adjustment')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div>
                            <Label>{t('inventory.quantity')}</Label>
                            <Input
                                type="number"
                                step="1"
                                min="0"
                                value={adjustForm.data.quantity}
                                onChange={(e) => adjustForm.setData('quantity', parseFloat(e.target.value) || 0)}
                                className="mt-1"
                                error={adjustForm.errors.quantity}
                            />
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <Label>{t('inventory.reason')}</Label>
                                <Select value={reason} onValueChange={(val) => adjustForm.setData('reason', val)}>
                                    <SelectTrigger className="mt-1">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {reasons.map((r) => (
                                            <SelectItem key={r} value={r}>{reasonLabel(r)}</SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <Label>{t('inventory.document_date')}</Label>
                                <DateInput
                                    max={todayStr()}
                                    value={adjustForm.data.date}
                                    onChange={(e) => adjustForm.setData('date', e.target.value)}
                                    className="mt-1"
                                    error={adjustForm.errors.date}
                               />
                            </div>
                        </div>
                        {isInput && (
                            <div>
                                <Label>
                                    {t('inventory.purchase_price')}
                                    {costRequired && <span className="text-red-500"> *</span>}
                                </Label>
                                <Input
                                    type="number"
                                    step="0.0001"
                                    min="0"
                                    required={costRequired}
                                    value={adjustForm.data.cost_price}
                                    onChange={(e) => adjustForm.setData('cost_price', e.target.value)}
                                    className="mt-1"
                                    error={adjustForm.errors.cost_price}
                                />
                                <p className="mt-1 text-xs text-gray-500">
                                    {costRequired ? t('inventory.purchase_price_required') : t('inventory.purchase_price_hint')}
                                </p>
                            </div>
                        )}
                        <div>
                            <Label>{t('inventory.notes')}</Label>
                            <Textarea
                                value={adjustForm.data.notes}
                                onChange={(e) => adjustForm.setData('notes', e.target.value)}
                                className="mt-1"
                                rows={2}
                                placeholder={t('inventory.notes_placeholder')}
                            />
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setAdjustOpen(false)}>
                                {t('general.cancel')}
                            </Button>
                            <Button type="submit" disabled={adjustForm.processing} loading={adjustForm.processing}>
                                {t('general.confirm')}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

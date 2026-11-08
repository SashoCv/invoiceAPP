import { FormEventHandler, useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import Panel from '@/Components/Dashboard/Panel';
import DocumentHeader from '@/Components/Documents/DocumentHeader';
import ReceiptTypeFields, { type ReceiptType, type SupplierOption } from '@/Components/Inventory/ReceiptTypeFields';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatNumber, sanitizeDecimalInput } from '@/lib/utils';
import { Plus, Trash2 } from 'lucide-react';
import { DateInput } from '@/Components/ui/date-input';

export interface ArticleOption {
    id: number;
    name: string;
    unit: string;
    price: number;
    stock_quantity: number;
}

export interface ReceiptLine {
    article_id: string;
    quantity: string;
    cost_price: string;
    tax_rate: string;
}

export interface ReceiptValues {
    date: string;
    notes: string;
    type: ReceiptType;
    invoice_id: string;
    dependent_costs: string;
    supplier_id: string;
    supplier_document?: string;
    incoming_invoice_id: string;
}

const emptyLine = (): ReceiptLine => ({ article_id: '', quantity: '', cost_price: '', tax_rate: '18' });

/** Приемница — shared by create and edit */
export default function ReceiptForm({ title, subtitle, backHref, backLabel, submitLabel, action, method, initial, initialLines, articles, invoices, suppliers }: {
    title: string;
    subtitle: string;
    backHref: string;
    backLabel: string;
    submitLabel: string;
    action: string;
    method: 'post' | 'put';
    initial: ReceiptValues;
    initialLines?: ReceiptLine[];
    articles: ArticleOption[];
    invoices: { id: number; label: string }[];
    suppliers: SupplierOption[];
}) {
    const { t } = useTranslation();
    const [lines, setLines] = useState<ReceiptLine[]>(initialLines?.length ? initialLines : [emptyLine()]);
    const { data, setData, errors, setError } = useForm(initial);
    const [submitting, setSubmitting] = useState(false);
    const err = errors as Record<string, string | undefined>;

    const update = (index: number, field: keyof ReceiptLine, value: string) => {
        if (field === 'quantity') value = sanitizeDecimalInput(value);
        const next = [...lines];
        next[index] = { ...next[index], [field]: value };
        // Набавната цена ја внесува корисникот од фактурата на добавувачот —
        // порано се пополнуваше продажната цена, што лесно остануваше погрешно.
        setLines(next);
    };

    const article = (id: string) => articles.find((a) => a.id === Number(id));
    const net = (l: ReceiptLine) => (parseFloat(l.quantity) || 0) * (parseFloat(l.cost_price) || 0);
    const vat = (l: ReceiptLine) => net(l) * ((parseFloat(l.tax_rate) || 0) / 100);
    const totals = lines.reduce((s, l) => ({ net: s.net + net(l), vat: s.vat + vat(l) }), { net: 0, vat: 0 });
    const dependent = data.type === 'purchase' ? parseFloat(data.dependent_costs) || 0 : 0;
    const used = lines.map((l) => Number(l.article_id)).filter(Boolean);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        // Целосно празни редови (без артикл) се игнорираат; редот со артикл секогаш се праќа,
        // за серверот да каже што недостасува, а грешката да стои на вистинскиот ред.
        const sent = lines.map((l, i) => ({ l, i })).filter(({ l }) => l.article_id);
        if (sent.length === 0) {
            setError('items' as never, t('inventory.items_required'));
            return;
        }
        const items = sent.map(({ l }) => ({
            article_id: Number(l.article_id),
            quantity: l.quantity === '' ? null : parseFloat(l.quantity),
            cost_price: l.cost_price === '' ? null : parseFloat(l.cost_price),
            tax_rate: parseFloat(l.tax_rate) || 0,
        }));
        setSubmitting(true);
        router[method](action, {
            date: data.date,
            notes: data.notes,
            type: data.type,
            invoice_id: data.invoice_id || null,
            dependent_costs: data.dependent_costs || 0,
            supplier_id: data.supplier_id || null,
            supplier_document: data.supplier_document || null,
            incoming_invoice_id: data.incoming_invoice_id || null,
            items,
        }, {
            // items.{испратен индекс}.* → items.{ред на екранот}.*
            onError: (errs) => Object.entries(errs).forEach(([k, v]) => {
                const m = /^items\.(\d+)\.(.+)$/.exec(k);
                const key = m && sent[Number(m[1])] ? `items.${sent[Number(m[1])].i}.${m[2]}` : k;
                setError(key as never, v as string);
            }),
            onFinish: () => setSubmitting(false),
        });
    };

    const cell = 'px-2 py-2 align-top';

    return (
        <form onSubmit={submit} className="space-y-6 pb-20">
            <DocumentHeader backHref={backHref} backLabel={backLabel} title={title} subtitle={subtitle} />

            <Panel title={t('inventory.doc_details')}>
                <div className="grid grid-cols-1 gap-4 px-5 py-5 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <Label htmlFor="date" className="text-sm text-gray-700">{t('inventory.receipt_date')}<span className="ml-0.5 text-red-500">*</span></Label>
                        <DateInput id="date"  value={data.date} onChange={(e) => setData('date', e.target.value)} className="mt-1.5" error={err.date} />
                    </div>
                    <ReceiptTypeFields
                        data={{ type: data.type, invoice_id: data.invoice_id, dependent_costs: data.dependent_costs, supplier_id: data.supplier_id, supplier_document: data.supplier_document ?? '', incoming_invoice_id: data.incoming_invoice_id }}
                        setData={(field, value) => setData(field as keyof ReceiptValues, value as never)}
                        invoices={invoices}
                        suppliers={suppliers}
                        errors={err}
                    />
                    <div className="sm:col-span-2 lg:col-span-4">
                        <Label htmlFor="notes" className="text-sm text-gray-700">{t('inventory.receipt_notes')}</Label>
                        <Input id="notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} className="mt-1.5" placeholder={t('inventory.receipt_notes_placeholder')} />
                    </div>
                </div>
            </Panel>

            <Panel title={t('inventory.receipt_items')} subtitle={t('inventory.receipt_items_hint')}>
                {/* Desktop: table */}
                <div className="hidden overflow-x-auto md:block">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b border-gray-100 bg-gray-50/60 text-xs text-gray-500">
                                <th className="w-8 px-3 py-2.5 text-left font-medium">#</th>
                                <th className="px-2 py-2.5 text-left font-medium">{t('inventory.name')}</th>
                                <th className="w-24 px-2 py-2.5 text-right font-medium">{t('inventory.quantity')}</th>
                                <th className="w-32 px-2 py-2.5 text-right font-medium">{t('inventory.cost_price')}</th>
                                <th className="w-24 px-2 py-2.5 text-right font-medium">{t('expenses.tax_rate')}</th>
                                <th className="hidden w-28 px-2 py-2.5 text-right font-medium lg:table-cell">{t('inventory.selling_price')}</th>
                                <th className="w-32 px-2 py-2.5 text-right font-medium">{t('inventory.net_value')}</th>
                                <th className="w-10 px-2 py-2.5" />
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-100">
                            {lines.map((l, i) => {
                                const a = article(l.article_id);
                                return (
                                    <tr key={i}>
                                        <td className="px-3 py-4 align-top text-xs tabular-nums text-gray-400">{i + 1}</td>
                                        <td className={cell}>
                                            <ArticleSelect value={l.article_id} articles={articles} used={used} onChange={(v) => update(i, 'article_id', v)} error={err[`items.${i}.article_id`]} />
                                        </td>
                                        <td className={cell}>
                                            <Input type="text" inputMode="decimal" value={l.quantity} onChange={(e) => update(i, 'quantity', e.target.value)} placeholder="0" className="text-right tabular-nums" error={err[`items.${i}.quantity`]} />
                                        </td>
                                        <td className={cell}>
                                            <Input type="number" step="any" min="0" value={l.cost_price} onChange={(e) => update(i, 'cost_price', e.target.value)} placeholder="0,00" className="text-right tabular-nums" error={err[`items.${i}.cost_price`]} />
                                        </td>
                                        <td className={cell}>
                                            <Input type="number" step="1" min="0" max="100" value={l.tax_rate} onChange={(e) => update(i, 'tax_rate', e.target.value)} className="text-right tabular-nums" />
                                        </td>
                                        <td className="hidden px-2 py-4 text-right align-top tabular-nums text-gray-500 lg:table-cell">{a ? formatNumber(Number(a.price), 2) : '—'}</td>
                                        <td className="px-2 py-4 text-right align-top font-medium tabular-nums text-gray-900">{formatNumber(net(l), 2)}</td>
                                        <td className="px-2 py-2 align-top">
                                            <Button type="button" variant="ghost" size="icon" onClick={() => setLines(lines.filter((_, x) => x !== i))} disabled={lines.length === 1}
                                                className="text-gray-400 hover:bg-red-50 hover:text-red-600" title={t('inventory.delete')}>
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>

                {/* Mobile: one card per line */}
                <div className="divide-y divide-gray-100 md:hidden">
                    {lines.map((l, i) => (
                        <div key={i} className="space-y-3 px-4 py-4">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-medium text-gray-500">#{i + 1}</span>
                                <Button type="button" variant="ghost" size="sm" onClick={() => setLines(lines.filter((_, x) => x !== i))} disabled={lines.length === 1} className="h-7 text-gray-400 hover:text-red-600">
                                    <Trash2 className="h-4 w-4" />
                                </Button>
                            </div>
                            <ArticleSelect value={l.article_id} articles={articles} used={used} onChange={(v) => update(i, 'article_id', v)} error={err[`items.${i}.article_id`]} />
                            <div className="grid grid-cols-3 gap-2">
                                <MobileField label={t('inventory.quantity')}>
                                    <Input type="text" inputMode="decimal" value={l.quantity} onChange={(e) => update(i, 'quantity', e.target.value)} placeholder="0" error={err[`items.${i}.quantity`]} />
                                </MobileField>
                                <MobileField label={t('inventory.cost_price')}>
                                    <Input type="number" step="any" min="0" inputMode="decimal" value={l.cost_price} onChange={(e) => update(i, 'cost_price', e.target.value)} placeholder="0,00" error={err[`items.${i}.cost_price`]} />
                                </MobileField>
                                <MobileField label={t('expenses.tax_rate')}>
                                    <Input type="number" step="1" min="0" max="100" inputMode="numeric" value={l.tax_rate} onChange={(e) => update(i, 'tax_rate', e.target.value)} />
                                </MobileField>
                            </div>
                            <p className="flex justify-between text-sm"><span className="text-gray-500">{t('inventory.net_value')}</span><span className="font-medium tabular-nums">{formatNumber(net(l), 2)}</span></p>
                        </div>
                    ))}
                </div>

                <div className="flex flex-col gap-4 border-t border-gray-100 px-5 py-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <Button type="button" variant="outline" size="sm" onClick={() => setLines([...lines, emptyLine()])}>
                            <Plus className="mr-1 h-4 w-4" />{t('inventory.add_item')}
                        </Button>
                        {err.items && <p className="mt-2 text-sm text-red-600">{err.items}</p>}
                    </div>
                    <dl className="w-full space-y-1.5 text-sm sm:max-w-xs">
                        <div className="flex justify-between text-gray-600"><dt>{t('inventory.net_value')}</dt><dd className="tabular-nums">{formatNumber(totals.net, 2)}</dd></div>
                        <div className="flex justify-between text-gray-600"><dt>{t('inventory.vat_amount')}</dt><dd className="tabular-nums">{formatNumber(totals.vat, 2)}</dd></div>
                        <div className="flex justify-between border-t border-gray-200 pt-1.5 font-semibold text-gray-900"><dt>{t('inventory.gross_value')}</dt><dd className="tabular-nums">{formatNumber(totals.net + totals.vat, 2)} MKD</dd></div>
                        {dependent > 0 && (
                            <div className="flex justify-between text-xs text-gray-500"><dt>+ {t('inventory.dependent_costs_short')}</dt><dd className="tabular-nums">{formatNumber(dependent, 2)}</dd></div>
                        )}
                    </dl>
                </div>
            </Panel>

            {/* Always-visible save bar */}
            <div className="fixed inset-x-0 bottom-0 z-30 border-t border-gray-200 bg-white/95 backdrop-blur lg:left-[248px]">
                <div className="flex items-center justify-between gap-3 px-4 py-3 sm:px-6">
                    <div className="hidden text-sm sm:block">
                        <span className="text-gray-500">{t('inventory.gross_value')}: </span>
                        <span className="font-semibold tabular-nums text-gray-900">{formatNumber(totals.net + totals.vat, 2)} MKD</span>
                    </div>
                    <div className="flex w-full items-center gap-2 sm:w-auto">
                        <Button type="button" variant="ghost" className="hidden sm:inline-flex" asChild><Link href={backHref}>{t('general.cancel')}</Link></Button>
                        <Button type="submit" className="w-full sm:w-auto" disabled={submitting} loading={submitting}>{submitLabel}</Button>
                    </div>
                </div>
            </div>
        </form>
    );
}

function ArticleSelect({ value, articles, used, onChange, error }: { value: string; articles: ArticleOption[]; used: number[]; onChange: (v: string) => void; error?: string }) {
    const { t } = useTranslation();
    return (
        <Select value={value} onValueChange={onChange}>
            <SelectTrigger error={error} className={cn(!value && 'text-gray-500')}>
                <SelectValue placeholder={t('inventory.select_article_placeholder')} />
            </SelectTrigger>
            <SelectContent>
                {articles.map((a) => (
                    <SelectItem key={a.id} value={String(a.id)} disabled={used.includes(a.id) && Number(value) !== a.id}>
                        {a.name} <span className="text-gray-400">· {formatNumber(Number(a.stock_quantity), 2)} {a.unit}</span>
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

function MobileField({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <div>
            <Label className="mb-1 block text-xs text-gray-500">{label}</Label>
            {children}
        </div>
    );
}

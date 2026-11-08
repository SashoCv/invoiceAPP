import { FormEventHandler, useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import Panel from '@/Components/Dashboard/Panel';
import DocumentHeader from '@/Components/Documents/DocumentHeader';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatNumber, sanitizeDecimalInput } from '@/lib/utils';
import { Plus, Trash2 } from 'lucide-react';
import type { ArticleOption } from '@/Components/Inventory/ReceiptForm';
import { DateInput } from '@/Components/ui/date-input';

export interface IssueLine {
    article_id: string;
    quantity: string;
}

export interface ClientOption {
    id: number;
    name: string;
    company: string | null;
}

const emptyLine = (): IssueLine => ({ article_id: '', quantity: '' });

/** Испратница — shared by create and edit */
export default function IssueForm({ title, subtitle, backHref, backLabel, submitLabel, action, method, initial, initialLines, articles, clients, editing = false }: {
    title: string;
    subtitle: string;
    backHref: string;
    backLabel: string;
    submitLabel: string;
    action: string;
    method: 'post' | 'put';
    initial: { date: string; notes: string; client_id: string };
    initialLines?: IssueLine[];
    articles: ArticleOption[];
    clients: ClientOption[];
    /** On edit the article stock already includes this issue, so the original quantities are given back */
    editing?: boolean;
}) {
    const { t } = useTranslation();
    const [lines, setLines] = useState<IssueLine[]>(initialLines?.length ? initialLines : [emptyLine()]);
    const original = Object.fromEntries((initialLines ?? []).map((l) => [l.article_id, parseFloat(l.quantity) || 0]));
    const { data, setData, errors, setError } = useForm(initial);
    const [submitting, setSubmitting] = useState(false);
    const err = errors as Record<string, string | undefined>;

    const update = (index: number, field: keyof IssueLine, value: string) => {
        if (field === 'quantity') value = sanitizeDecimalInput(value);
        const next = [...lines];
        next[index] = { ...next[index], [field]: value };
        setLines(next);
    };

    const article = (id: string) => articles.find((a) => a.id === Number(id));
    const available = (l: IssueLine) => {
        const a = article(l.article_id);
        return a ? Number(a.stock_quantity) + (editing ? original[l.article_id] ?? 0 : 0) : 0;
    };
    const used = lines.map((l) => Number(l.article_id)).filter(Boolean);
    const totalQty = lines.reduce((s, l) => s + (parseFloat(l.quantity) || 0), 0);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const items = lines.filter((l) => l.article_id && l.quantity).map((l) => ({ article_id: Number(l.article_id), quantity: parseFloat(l.quantity) }));
        if (items.length === 0) {
            setError('items' as never, t('inventory.issue_items_required'));
            return;
        }
        setSubmitting(true);
        router[method](action, {
            date: data.date,
            notes: data.notes,
            client_id: data.client_id ? Number(data.client_id) : null,
            items,
        }, {
            onError: (errs) => Object.entries(errs).forEach(([k, v]) => setError(k as never, v as string)),
            onFinish: () => setSubmitting(false),
        });
    };

    return (
        <form onSubmit={submit} className="space-y-6 pb-20">
            <DocumentHeader backHref={backHref} backLabel={backLabel} title={title} subtitle={subtitle} />

            <Panel title={t('inventory.doc_details')}>
                <div className="grid grid-cols-1 gap-4 px-5 py-5 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <Label htmlFor="date" className="text-sm text-gray-700">{t('inventory.receipt_date')}<span className="ml-0.5 text-red-500">*</span></Label>
                        <DateInput id="date"  value={data.date} onChange={(e) => setData('date', e.target.value)} className="mt-1.5" error={err.date} />
                    </div>
                    <div className="lg:col-span-2">
                        <Label className="text-sm text-gray-700">{t('inventory.issue_client')}</Label>
                        <Select value={data.client_id || '__none__'} onValueChange={(v) => setData('client_id', v === '__none__' ? '' : v)}>
                            <SelectTrigger className="mt-1.5"><SelectValue placeholder={t('inventory.issue_client_placeholder')} /></SelectTrigger>
                            <SelectContent>
                                <SelectItem value="__none__">{t('inventory.no_client')}</SelectItem>
                                {clients.map((c) => <SelectItem key={c.id} value={String(c.id)}>{c.company || c.name}</SelectItem>)}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="sm:col-span-2 lg:col-span-4">
                        <Label htmlFor="notes" className="text-sm text-gray-700">{t('inventory.receipt_notes')}</Label>
                        <Input id="notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} className="mt-1.5" placeholder={t('inventory.issue_notes_placeholder')} />
                    </div>
                </div>
            </Panel>

            <Panel title={t('inventory.receipt_items')}>
                <div className="divide-y divide-gray-100">
                    <div className="hidden grid-cols-[2rem_1fr_7rem_8rem_8rem_2.5rem] gap-3 bg-gray-50/60 px-3 py-2.5 text-xs text-gray-500 md:grid">
                        <span>#</span><span>{t('inventory.name')}</span>
                        <span className="text-right">{t('inventory.current_stock')}</span>
                        <span className="text-right">{t('inventory.quantity')}</span>
                        <span className="text-right">{t('inventory.stock_after')}</span><span />
                    </div>
                    {lines.map((l, i) => {
                        const a = article(l.article_id);
                        const after = available(l) - (parseFloat(l.quantity) || 0);
                        return (
                            <div key={i} className="grid grid-cols-[1fr_auto] items-start gap-3 px-4 py-3 md:grid-cols-[2rem_1fr_7rem_8rem_8rem_2.5rem] md:px-3">
                                <span className="hidden pt-2.5 text-xs tabular-nums text-gray-400 md:block">{i + 1}</span>
                                <div className="min-w-0">
                                    <Select value={l.article_id} onValueChange={(v) => update(i, 'article_id', v)}>
                                        <SelectTrigger error={err[`items.${i}.article_id`]}><SelectValue placeholder={t('inventory.select_article_placeholder')} /></SelectTrigger>
                                        <SelectContent>
                                            {articles.map((o) => (
                                                <SelectItem key={o.id} value={String(o.id)} disabled={used.includes(o.id) && Number(l.article_id) !== o.id}>
                                                    {o.name} <span className="text-gray-400">· {formatNumber(Number(o.stock_quantity), 2)} {o.unit}</span>
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <Button type="button" variant="ghost" size="icon" onClick={() => setLines(lines.filter((_, x) => x !== i))} disabled={lines.length === 1}
                                    className="text-gray-400 hover:bg-red-50 hover:text-red-600 md:order-last" title={t('inventory.delete')}>
                                    <Trash2 className="h-4 w-4" />
                                </Button>
                                <div className="col-span-2 grid grid-cols-3 gap-2 md:contents">
                                    <div className="md:pt-2.5 md:text-right">
                                        <span className="block text-xs text-gray-500 md:hidden">{t('inventory.current_stock')}</span>
                                        <span className="text-sm tabular-nums text-gray-600">{a ? `${formatNumber(available(l), 2)} ${a.unit}` : '—'}</span>
                                    </div>
                                    <div>
                                        <span className="mb-1 block text-xs text-gray-500 md:hidden">{t('inventory.quantity')}</span>
                                        <Input type="text" inputMode="decimal" value={l.quantity} onChange={(e) => update(i, 'quantity', e.target.value)} placeholder="0" className="text-right tabular-nums" error={err[`items.${i}.quantity`]} />
                                    </div>
                                    <div className="md:pt-2.5 md:text-right">
                                        <span className="block text-xs text-gray-500 md:hidden">{t('inventory.stock_after')}</span>
                                        <span className={cn('text-sm font-medium tabular-nums', a && after < 0 ? 'text-red-600' : 'text-gray-900')}>{a ? formatNumber(after, 2) : '—'}</span>
                                    </div>
                                </div>
                            </div>
                        );
                    })}
                </div>
                <div className="flex flex-col gap-3 border-t border-gray-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <Button type="button" variant="outline" size="sm" onClick={() => setLines([...lines, emptyLine()])}>
                            <Plus className="mr-1 h-4 w-4" />{t('inventory.add_item')}
                        </Button>
                        {err.items && <p className="mt-2 text-sm text-red-600">{err.items}</p>}
                    </div>
                    {lines.some((l) => article(l.article_id) && available(l) - (parseFloat(l.quantity) || 0) < 0) && (
                        <p className="text-sm text-red-600">{t('inventory.issue_negative_warning')}</p>
                    )}
                </div>
            </Panel>

            <div className="fixed inset-x-0 bottom-0 z-30 border-t border-gray-200 bg-white/95 backdrop-blur lg:left-[248px]">
                <div className="flex items-center justify-between gap-3 px-4 py-3 sm:px-6">
                    <div className="hidden text-sm sm:block">
                        <span className="text-gray-500">{t('inventory.receipt_items')}: </span>
                        <span className="font-semibold tabular-nums text-gray-900">{lines.filter((l) => l.article_id).length}</span>
                        <span className="ml-3 text-gray-500">{t('inventory.quantity')}: </span>
                        <span className="font-semibold tabular-nums text-gray-900">{formatNumber(totalQty, 0)}</span>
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

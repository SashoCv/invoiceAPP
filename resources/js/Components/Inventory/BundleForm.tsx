import { FormEventHandler } from 'react';
import { useForm } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Link } from '@inertiajs/react';
import { Label } from '@/Components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import { formatNumber } from '@/lib/utils';
import { ArrowLeft, Plus, Trash2 } from 'lucide-react';
import type { Article } from '@/types';

export interface BundleValues {
    name: string;
    sku: string;
    code: string;
    description: string;
    price: number | string;
    tax_rate: number | string;
    is_active?: boolean;
    items: { article_id: string; quantity: number | string }[];
}

/** Пакет — shared by create and edit */
export default function BundleForm({ title, submitLabel, action, method, initial, articles }: {
    title: string;
    submitLabel: string;
    action: string;
    method: 'post' | 'put';
    initial: BundleValues;
    articles: Article[];
}) {
    const { t } = useTranslation();
    const form = useForm(initial);
    const { data, setData, processing, errors } = form;
    const err = errors as Record<string, string | undefined>;
    const editing = method === 'put';

    const setItem = (i: number, patch: Partial<BundleValues['items'][number]>) =>
        setData('items', data.items.map((it, x) => (x === i ? { ...it, ...patch } : it)));
    const article = (id: string) => articles.find((a) => a.id === Number(id));
    const used = data.items.map((i) => Number(i.article_id)).filter(Boolean);

    // What the components would cost one by one — shows the bundle's discount
    const separate = data.items.reduce((s, it) => s + (Number(article(it.article_id)?.price) || 0) * (parseFloat(String(it.quantity)) || 0), 0);
    const price = parseFloat(String(data.price)) || 0;
    const gross = price * (1 + (parseFloat(String(data.tax_rate)) || 0) / 100);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form[method](action);
    };

    return (
        <div className="mx-auto max-w-3xl">
            <Link href="/inventory?tab=bundles" className="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-800">
                <ArrowLeft className="h-4 w-4" />{t('inventory.back_to_list')}
            </Link>
            <h1 className="mt-3 text-2xl font-semibold tracking-tight text-gray-900">{title}</h1>

            <form onSubmit={submit} className="mt-6 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div className="grid grid-cols-1 gap-5 p-5 sm:grid-cols-6 sm:p-6">
                    <Field id="name" label={t('inventory.bundle_name')} required error={err.name} className="sm:col-span-6">
                        <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} autoFocus={!editing} />
                    </Field>
                    <Field id="code" label={t('inventory.code')} error={err.code} className="sm:col-span-3">
                        <Input id="code" value={data.code} onChange={(e) => setData('code', e.target.value)} />
                    </Field>
                    <Field id="sku" label={t('inventory.sku')} error={err.sku} className="sm:col-span-3">
                        <Input id="sku" value={data.sku} onChange={(e) => setData('sku', e.target.value)} />
                    </Field>
                    <Field id="price" label={t('articles.col_price_net')} required error={err.price} className="sm:col-span-2">
                        <Input id="price" type="number" step="0.0001" min="0" inputMode="decimal" value={data.price} onChange={(e) => setData('price', e.target.value)} className="text-right tabular-nums" />
                    </Field>
                    <Field label={t('inventory.tax_rate')} error={err.tax_rate} className="sm:col-span-2">
                        <Select value={String(Number(data.tax_rate))} onValueChange={(v) => setData('tax_rate', Number(v))}>
                            <SelectTrigger><SelectValue /></SelectTrigger>
                            <SelectContent>{[18, 10, 5, 0].map((r) => <SelectItem key={r} value={String(r)}>{r}%</SelectItem>)}</SelectContent>
                        </Select>
                    </Field>
                    <Field label={t('articles.col_price_gross')} className="sm:col-span-2">
                        <div className="flex h-10 items-center justify-end rounded-md bg-gray-50 px-3 text-sm font-medium tabular-nums text-gray-900">{formatNumber(gross, 2)}</div>
                    </Field>

                    <div className="sm:col-span-6">
                        <div className="flex items-baseline justify-between">
                            <Label className="text-sm text-gray-700">{t('inventory.components')}<span className="ml-0.5 text-red-500">*</span></Label>
                            <span className="text-xs text-gray-500">{t('inventory.components_separate')}: <span className="tabular-nums text-gray-700">{formatNumber(separate, 2)}</span></span>
                        </div>
                        <div className="mt-1.5 space-y-2">
                            {data.items.map((it, i) => (
                                <div key={i} className="flex items-start gap-2">
                                    <div className="min-w-0 flex-1">
                                        <Select value={it.article_id} onValueChange={(v) => setItem(i, { article_id: v })}>
                                            <SelectTrigger error={err[`items.${i}.article_id`]}><SelectValue placeholder={t('inventory.select_article')} /></SelectTrigger>
                                            <SelectContent>
                                                {articles.map((o) => (
                                                    <SelectItem key={o.id} value={String(o.id)} disabled={used.includes(o.id) && Number(it.article_id) !== o.id}>{o.name}</SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div className="w-24 shrink-0">
                                        <Input type="number" step="0.01" min="0.01" inputMode="decimal" value={it.quantity} onChange={(e) => setItem(i, { quantity: e.target.value })}
                                            className="text-right tabular-nums" aria-label={t('inventory.component_quantity')} error={err[`items.${i}.quantity`]} />
                                    </div>
                                    <Button type="button" variant="ghost" size="icon" onClick={() => setData('items', data.items.filter((_, x) => x !== i))} disabled={data.items.length <= 1}
                                        className="shrink-0 text-gray-400 hover:bg-red-50 hover:text-red-600" title={t('inventory.delete')}>
                                        <Trash2 className="h-4 w-4" />
                                    </Button>
                                </div>
                            ))}
                        </div>
                        <Button type="button" variant="ghost" size="sm" className="mt-2 text-blue-600 hover:text-blue-700" onClick={() => setData('items', [...data.items, { article_id: '', quantity: 1 }])}>
                            <Plus className="mr-1 h-4 w-4" />{t('inventory.add_component')}
                        </Button>
                        {err.items && <p className="mt-1 text-sm text-red-600">{err.items}</p>}
                    </div>

                    <Field id="description" label={t('inventory.description')} className="sm:col-span-6">
                        <Textarea id="description" value={data.description} onChange={(e) => setData('description', e.target.value)} rows={2} />
                    </Field>

                    {editing && (
                        <label className="flex cursor-pointer items-center gap-2 text-sm text-gray-700 sm:col-span-6">
                            <input type="checkbox" checked={!!data.is_active} onChange={(e) => setData('is_active', e.target.checked)} className="h-4 w-4 accent-blue-600" />
                            {t('inventory.active')}
                        </label>
                    )}
                </div>

                <div className="flex items-center justify-end gap-2 border-t border-gray-100 bg-gray-50/70 px-5 py-3 sm:px-6">
                    <Button type="button" variant="ghost" asChild><Link href="/inventory?tab=bundles">{t('general.cancel')}</Link></Button>
                    <Button type="submit" disabled={processing} loading={processing}>{submitLabel}</Button>
                </div>
            </form>
        </div>
    );
}

function Field({ id, label, required, error, className, children }: { id?: string; label: string; required?: boolean; error?: string; className?: string; children: React.ReactNode }) {
    return (
        <div className={className}>
            <Label htmlFor={id} className="text-sm text-gray-700">{label}{required && <span className="ml-0.5 text-red-500">*</span>}</Label>
            <div className="mt-1.5">{children}</div>
            {error && <p className="mt-1 text-sm text-destructive">{error}</p>}
        </div>
    );
}

import { FormEventHandler } from 'react';
import { Link, useForm } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { formatNumber } from '@/lib/utils';
import { ArrowLeft } from 'lucide-react';

export interface ArticleValues {
    name: string;
    type: 'product' | 'service';
    sku: string;
    code: string;
    description: string;
    unit: string;
    price: number | string;
    tax_rate: number | string;
    is_active?: boolean;
}

// Стандардни единици мерка; „kom“/„kg“ од постари записи остануваат избрани ако веќе се зачувани.
const UNITS = ['ком', 'кг', 'г', 'л', 'м', 'м²', 'м³', 'пак', 'час', 'ден', 'услуга'];
const OTHER_UNIT = '__other__';

function Field({ id, label, required, error, className, children }: { id?: string; label: string; required?: boolean; error?: string; className?: string; children: React.ReactNode }) {
    return (
        <div className={className}>
            <Label htmlFor={id} className="text-sm text-gray-700">{label}{required && <span className="ml-0.5 text-red-500">*</span>}</Label>
            <div className="mt-1.5">{children}</div>
            {error && <p className="mt-1 text-sm text-destructive">{error}</p>}
        </div>
    );
}

/** Артикл — shared by create and edit */
export default function ArticleForm({ title, submitLabel, action, method, initial }: {
    title: string;
    submitLabel: string;
    action: string;
    method: 'post' | 'put';
    initial: ArticleValues;
}) {
    const { t } = useTranslation();
    const form = useForm(initial);
    const { data, setData, processing, errors } = form;
    const editing = method === 'put';
    const gross = (parseFloat(String(data.price)) || 0) * (1 + (parseFloat(String(data.tax_rate)) || 0) / 100);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form[method](action);
    };

    return (
        <div className="mx-auto max-w-3xl">
            <Link href="/articles" className="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-800">
                <ArrowLeft className="h-4 w-4" />{t('articles.back_to_list')}
            </Link>
            <h1 className="mt-3 text-2xl font-semibold tracking-tight text-gray-900">{title}</h1>

            <form onSubmit={submit} className="mt-6 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div className="grid grid-cols-1 gap-5 p-5 sm:grid-cols-6 sm:p-6">
                    <Field id="name" label={t('articles.name')} required error={errors.name} className="sm:col-span-4">
                        <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} autoFocus={!editing} />
                    </Field>
                    <Field label={t('articles.type')} className="sm:col-span-2">
                        <Select value={data.type} onValueChange={(v) => setData('type', v as 'product' | 'service')}>
                            <SelectTrigger><SelectValue /></SelectTrigger>
                            <SelectContent>
                                <SelectItem value="product">{t('articles.type_product')}</SelectItem>
                                <SelectItem value="service">{t('articles.type_service')}</SelectItem>
                            </SelectContent>
                        </Select>
                    </Field>

                    <Field id="code" label={t('articles.code')} error={errors.code} className="sm:col-span-2">
                        <Input id="code" value={data.code} onChange={(e) => setData('code', e.target.value)} />
                    </Field>
                    <Field id="sku" label={t('articles.sku')} error={errors.sku} className="sm:col-span-2">
                        <Input id="sku" value={data.sku} onChange={(e) => setData('sku', e.target.value)} />
                    </Field>
                    <Field id="unit" label={t('articles.unit')} required error={errors.unit} className="sm:col-span-2">
                        <Select
                            value={UNITS.includes(data.unit) ? data.unit : data.unit === '' ? OTHER_UNIT : data.unit}
                            onValueChange={(v) => setData('unit', v === OTHER_UNIT ? '' : v)}
                        >
                            <SelectTrigger id="unit"><SelectValue /></SelectTrigger>
                            <SelectContent>
                                {UNITS.map((u) => <SelectItem key={u} value={u}>{u}</SelectItem>)}
                                {data.unit !== '' && !UNITS.includes(data.unit) && (
                                    <SelectItem value={data.unit}>{data.unit}</SelectItem>
                                )}
                                <SelectItem value={OTHER_UNIT}>{t('articles.unit_other')}</SelectItem>
                            </SelectContent>
                        </Select>
                        {data.unit === '' && (
                            <Input
                                className="mt-2"
                                placeholder={t('articles.unit_other_placeholder')}
                                onBlur={(e) => e.target.value.trim() && setData('unit', e.target.value.trim())}
                                autoFocus
                            />
                        )}
                    </Field>

                    <Field id="price" label={t('articles.col_price_net')} required error={errors.price} className="sm:col-span-2">
                        <Input id="price" type="number" step="0.0001" min="0" inputMode="decimal" value={data.price} onChange={(e) => setData('price', e.target.value)} className="text-right tabular-nums" />
                    </Field>
                    <Field label={t('articles.tax_rate')} required error={errors.tax_rate} className="sm:col-span-2">
                        <Select value={String(Number(data.tax_rate))} onValueChange={(v) => setData('tax_rate', Number(v))}>
                            <SelectTrigger><SelectValue /></SelectTrigger>
                            <SelectContent>
                                {[18, 10, 5, 0].map((r) => <SelectItem key={r} value={String(r)}>{r}%</SelectItem>)}
                            </SelectContent>
                        </Select>
                    </Field>
                    <Field label={t('articles.col_price_gross')} className="sm:col-span-2">
                        <div className="flex h-10 items-center justify-end rounded-md bg-gray-50 px-3 text-sm font-medium tabular-nums text-gray-900">{formatNumber(gross, 2)}</div>
                    </Field>

                    <Field id="description" label={t('articles.description')} className="sm:col-span-6">
                        <Textarea id="description" value={data.description} onChange={(e) => setData('description', e.target.value)} rows={2} />
                    </Field>

                    {editing && (
                        <label className="flex cursor-pointer items-center gap-2 text-sm text-gray-700 sm:col-span-6">
                            <input type="checkbox" checked={!!data.is_active} onChange={(e) => setData('is_active', e.target.checked)} className="h-4 w-4 accent-blue-600" />
                            {t('articles.is_active')}
                        </label>
                    )}
                </div>

                <div className="flex items-center justify-end gap-2 border-t border-gray-100 bg-gray-50/70 px-5 py-3 sm:px-6">
                    <Button type="button" variant="ghost" asChild><Link href="/articles">{t('general.cancel')}</Link></Button>
                    <Button type="submit" disabled={processing} loading={processing}>{submitLabel}</Button>
                </div>
            </form>
        </div>
    );
}

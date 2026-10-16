import { FormEventHandler } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { useIsVatPayer } from '@/hooks/use-vat';
import { formatNumber } from '@/lib/utils';
import { ArrowLeft, Plus, Trash2 } from 'lucide-react';
import InvoiceExtras, { type OpenAdvance } from '@/Components/InvoiceExtras';
import type { Client, Article, Invoice, Bundle } from '@/types';

type ItemSource = 'article' | 'bundle';

interface InvoiceItem {
    article_id: string;
    bundle_id: string;
    description: string;
    code: string;
    quantity: number;
    unit_price: number;
    tax_rate: number;
    discount: number;
    additional_discount: number;
    item_source: ItemSource;
}

interface CreateInvoiceProps {
    clients: Client[];
    articles: Article[];
    bundles?: Bundle[];
    currentYear: number;
    nextSequence: number;
    invoice?: Invoice;
    isDuplicate?: boolean;
    advances?: OpenAdvance[];
    costCenters?: { id: number; code: string; name: string }[];
}

export default function CreateInvoice({ clients, articles, bundles = [], currentYear, nextSequence, invoice, isDuplicate, advances = [], costCenters = [] }: CreateInvoiceProps) {
    const { t } = useTranslation();

    const defaultItem: InvoiceItem = { article_id: '', bundle_id: '', description: '', code: '', quantity: 1, unit_price: 0, tax_rate: 18, discount: 0, additional_discount: 0, item_source: 'article' };

    // Нова фактура од картицата на клиентот: /invoices/create?client_id=…
    const presetId = !invoice && typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('client_id') : null;
    const preset = presetId ? clients.find((c) => c.id.toString() === presetId) : undefined;
    const presetForeign = !!(preset as { is_foreign?: boolean } | undefined)?.is_foreign;

    const mapExistingItem = (item: any): InvoiceItem => {
        const source: ItemSource = item.bundle_id ? 'bundle' : 'article';
        return {
            article_id: item.article_id?.toString() || '',
            bundle_id: item.bundle_id?.toString() || '',
            description: item.description,
            code: item.code || '',
            quantity: item.quantity,
            unit_price: item.unit_price,
            tax_rate: item.tax_rate,
            discount: item.discount ?? 0,
            additional_discount: item.additional_discount ?? 0,
            item_source: source,
        };
    };

    const { data, setData, post, processing, errors, transform } = useForm<{
        client_id: string;
        branch_id: string;
        currency: string;
        issue_date: string;
        due_date: string;
        invoice_prefix: string;
        invoice_sequence: number;
        notes: string;
        items: InvoiceItem[];
        vat_regime: string;
        cost_center_id: string;
        advance_ids: number[];
        language: string;
        vat_exemption: string;
    }>({
        client_id: invoice?.client_id?.toString() || preset?.id.toString() || '',
        branch_id: (invoice as any)?.branch_id?.toString() || '',
        currency: invoice?.currency || (presetForeign ? 'EUR' : 'MKD'),
        issue_date: new Date().toISOString().split('T')[0],
        due_date: new Date(Date.now() + 15 * 24 * 60 * 60 * 1000).toISOString().split('T')[0],
        invoice_prefix: '',
        invoice_sequence: nextSequence,
        notes: invoice?.notes || '',
        items: invoice?.items?.map(mapExistingItem) || [{ ...defaultItem, discount: preset?.discount ?? 0, additional_discount: preset?.additional_discount ?? 0 }],
        vat_regime: (invoice as { vat_regime?: string } | undefined)?.vat_regime || 'standard',
        cost_center_id: (invoice as { cost_center_id?: number | null } | undefined)?.cost_center_id?.toString() || '',
        advance_ids: [],
        language: (invoice as { language?: string } | undefined)?.language || (presetForeign ? 'en' : 'mk'),
        vat_exemption: (invoice as { vat_exemption?: string | null } | undefined)?.vat_exemption || (presetForeign ? 'export_goods' : ''),
    });

    const selectClient = (v: string) => {
        const client = clients.find(c => c.id.toString() === v);
        const clientDiscount = client?.discount ?? 0;
        const clientAdditionalDiscount = client?.additional_discount ?? 0;
        setData(prev => ({
            ...prev,
            client_id: v,
            branch_id: '',
            items: prev.items.map(item => ({ ...item, discount: clientDiscount, additional_discount: clientAdditionalDiscount })),
            // Странски купувач: англиски документ, извоз, девизи
            ...((client as { is_foreign?: boolean } | undefined)?.is_foreign
                ? { language: prev.language === 'mk' ? 'en' : prev.language, vat_exemption: prev.vat_exemption || 'export_goods', vat_regime: 'standard', currency: prev.currency === 'MKD' ? 'EUR' : prev.currency }
                : { language: 'mk', vat_exemption: '' }),
        }));
    };

    const addItem = () => {
        const client = clients.find(c => c.id.toString() === data.client_id);
        setData('items', [...data.items, { ...defaultItem, discount: client?.discount ?? 0, additional_discount: client?.additional_discount ?? 0 }]);
    };

    const removeItem = (index: number) => {
        if (data.items.length > 1) {
            setData('items', data.items.filter((_, i) => i !== index));
        }
    };

    const updateItem = (index: number, field: keyof InvoiceItem, value: string | number) => {
        const items = [...data.items];
        items[index] = { ...items[index], [field]: value };
        setData('items', items);
    };

    const selectArticle = (index: number, articleId: string) => {
        const article = articles.find((a) => a.id.toString() === articleId);
        if (article) {
            const items = [...data.items];
            items[index] = {
                ...items[index],
                article_id: articleId,
                bundle_id: '',
                description: article.name,
                code: article.code || '',
                unit_price: article.price,
                tax_rate: article.tax_rate,
                item_source: 'article',
            };
            setData('items', items);
        }
    };

    const selectBundle = (index: number, bundleId: string) => {
        const bundle = bundles.find((b) => b.id.toString() === bundleId);
        if (bundle) {
            const items = [...data.items];
            items[index] = {
                ...items[index],
                article_id: '',
                bundle_id: bundleId,
                description: bundle.name,
                code: bundle.code || '',
                unit_price: bundle.price,
                tax_rate: bundle.tax_rate,
                item_source: 'bundle',
            };
            setData('items', items);
        }
    };

    const setItemSource = (index: number, source: ItemSource) => {
        const items = [...data.items];
        items[index] = {
            ...items[index],
            item_source: source,
            article_id: '',
            bundle_id: '',
            description: '',
            unit_price: 0,
            tax_rate: 18,
        };
        setData('items', items);
    };

    // Не-обврзник за ДДВ на датумот на фактурата: ставките се без ДДВ
    const isVatPayer = useIsVatPayer(data.issue_date);
    // Странски купувач: извоз / услуга со место на промет во странство — без ДДВ
    const isForeign = !!(clients.find((c) => c.id.toString() === data.client_id) as { is_foreign?: boolean } | undefined)?.is_foreign;
    const effectiveTax = (rate: number) => (isVatPayer && data.vat_regime === 'standard' && !isForeign ? rate : 0);

    const calculateItemTotal = (item: InvoiceItem) => {
        const base = item.quantity * item.unit_price;
        const discounted = base * (1 - (item.discount || 0) / 100) * (1 - (item.additional_discount || 0) / 100);
        const tax = discounted * (effectiveTax(item.tax_rate) / 100);
        return discounted + tax;
    };

    const subtotal = data.items.reduce((sum, item) => sum + item.quantity * item.unit_price, 0);
    const discountAmount = data.items.reduce((sum, item) => {
        const base = item.quantity * item.unit_price;
        const discounted = base * (1 - (item.discount || 0) / 100) * (1 - (item.additional_discount || 0) / 100);
        return sum + (base - discounted);
    }, 0);
    const taxAmount = data.items.reduce((sum, item) => {
        const base = item.quantity * item.unit_price;
        const discounted = base * (1 - (item.discount || 0) / 100) * (1 - (item.additional_discount || 0) / 100);
        return sum + discounted * (effectiveTax(item.tax_rate) / 100);
    }, 0);
    const total = subtotal - discountAmount + taxAmount;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        transform((d) => ({ ...d, items: d.items.map((i) => ({ ...i, tax_rate: effectiveTax(i.tax_rate) })) }));
        post('/invoices');
    };

    return (
        <AppLayout>
            <Head title={t('invoices.create_title')} />

            <div className="max-w-6xl mx-auto">
                {/* Header */}
                <div className="mb-6">
                    <Button variant="ghost" size="sm" asChild className="mb-4">
                        <Link href="/invoices" className="flex items-center gap-2">
                            <ArrowLeft className="w-4 h-4" />
                            {t('invoices.back_to_list')}
                        </Link>
                    </Button>
                    <h1 className="text-2xl font-bold text-gray-900">
                        {isDuplicate ? t('invoices.duplicate_title') : t('invoices.create_title')}
                    </h1>
                    <p className="mt-1 text-sm text-gray-500">{t('invoices.create_subtitle')}</p>
                </div>

                <form onSubmit={submit}>
                    {/* Basic Info */}
                    <Card className="mb-6">
                        <CardHeader>
                            <CardTitle>{t('invoices.basic_info')}</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <Label htmlFor="client_id">{t('invoices.client')} *</Label>
                                    <Select value={data.client_id} onValueChange={selectClient}>
                                        <SelectTrigger className="mt-1" error={errors.client_id}>
                                            <SelectValue placeholder={t('invoices.select_client')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {clients.map((c) => (
                                                <SelectItem key={c.id} value={c.id.toString()}>
                                                    {c.company || c.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div>
                                    <Label htmlFor="currency">{t('invoices.currency')} *</Label>
                                    <Select value={data.currency} onValueChange={(v) => setData('currency', v)}>
                                        <SelectTrigger className="mt-1">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="MKD">MKD - Денари</SelectItem>
                                            <SelectItem value="EUR">EUR - Евро</SelectItem>
                                            <SelectItem value="USD">USD - Долари</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                            </div>

                            {(() => {
                                const selectedClient = clients.find(c => c.id.toString() === data.client_id);
                                const branches = selectedClient?.branches ?? [];
                                if (branches.length === 0) return null;
                                return (
                                    <div>
                                        <Label>{t('invoices.branch')}</Label>
                                        <Select value={data.branch_id || '__none__'} onValueChange={(v) => setData('branch_id', v === '__none__' ? '' : v)}>
                                            <SelectTrigger className="mt-1">
                                                <SelectValue placeholder={t('invoices.select_branch')} />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="__none__">{t('invoices.no_branch')}</SelectItem>
                                                {branches.map((b) => (
                                                    <SelectItem key={b.id} value={b.id.toString()}>
                                                        {b.name}{b.city ? ` - ${b.city}` : ''}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                );
                            })()}

                            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <div>
                                    <Label htmlFor="invoice_prefix">{t('invoices.prefix')}</Label>
                                    <Input
                                        id="invoice_prefix"
                                        value={data.invoice_prefix}
                                        onChange={(e) => setData('invoice_prefix', e.target.value)}
                                        className="mt-1"
                                        placeholder="INV-"
                                        error={errors.invoice_prefix}
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="invoice_sequence">{t('invoices.number')} *</Label>
                                    <Input
                                        id="invoice_sequence"
                                        type="number"
                                        value={data.invoice_sequence}
                                        onChange={(e) => setData('invoice_sequence', parseInt(e.target.value))}
                                        className="mt-1"
                                        error={errors.invoice_sequence}
                                    />
                                </div>
                                <div>
                                    <Label>{t('invoices.year')}</Label>
                                    <Input value={currentYear} disabled className="mt-1" />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <Label htmlFor="issue_date">{t('invoices.issue_date')} *</Label>
                                    <Input
                                        id="issue_date"
                                        type="date"
                                        value={data.issue_date}
                                        onChange={(e) => setData('issue_date', e.target.value)}
                                        className="mt-1"
                                        error={errors.issue_date}
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="due_date">{t('invoices.due_date')} *</Label>
                                    <Input
                                        id="due_date"
                                        type="date"
                                        value={data.due_date}
                                        onChange={(e) => setData('due_date', e.target.value)}
                                        className="mt-1"
                                        error={errors.due_date}
                                    />
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Items */}
                    <Card className="mb-6">
                        <CardHeader className="flex flex-row items-center justify-between">
                            <CardTitle>{t('invoices.items')}</CardTitle>
                            <Button type="button" variant="outline" size="sm" onClick={addItem}>
                                <Plus className="w-4 h-4 mr-2" />
                                {t('invoices.add_item')}
                            </Button>
                        </CardHeader>
                        <CardContent>
                            <div className="space-y-4">
                                {data.items.map((item, index) => (
                                    <div key={index} className="p-4 border rounded-lg bg-gray-50">
                                        <div className="flex justify-between items-start mb-4">
                                            <span className="text-sm font-medium text-gray-500">#{index + 1}</span>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                onClick={() => removeItem(index)}
                                                disabled={data.items.length === 1}
                                            >
                                                <Trash2 className="w-4 h-4 text-destructive" />
                                            </Button>
                                        </div>

                                        {/* Mode selector - only show if bundles exist */}
                                        {bundles.length > 0 && (
                                            <div className="flex flex-wrap gap-2 mb-4">
                                                <Button
                                                    type="button"
                                                    variant={item.item_source === 'article' ? 'default' : 'outline'}
                                                    size="sm"
                                                    onClick={() => setItemSource(index, 'article')}
                                                >
                                                    {t('invoices.select_article')}
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant={item.item_source === 'bundle' ? 'default' : 'outline'}
                                                    size="sm"
                                                    onClick={() => setItemSource(index, 'bundle')}
                                                >
                                                    {t('invoices.select_bundle')}
                                                </Button>
                                            </div>
                                        )}

                                        {/* Article selector */}
                                        {item.item_source === 'article' && (
                                            <div className="mb-4">
                                                <Label>{t('invoices.article')} *</Label>
                                                <Select
                                                    value={item.article_id}
                                                    onValueChange={(v) => selectArticle(index, v)}
                                                >
                                                    <SelectTrigger className="mt-1">
                                                        <SelectValue placeholder={t('invoices.select_article')} />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        {articles.map((a) => (
                                                            <SelectItem key={a.id} value={a.id.toString()}>
                                                                {a.name} - {formatNumber(a.price, 4)} {data.currency}
                                                            </SelectItem>
                                                        ))}
                                                    </SelectContent>
                                                </Select>
                                            </div>
                                        )}

                                        {/* Bundle selector */}
                                        {item.item_source === 'bundle' && (
                                            <div className="mb-4">
                                                <Label>{t('invoices.select_bundle')} *</Label>
                                                <Select
                                                    value={item.bundle_id}
                                                    onValueChange={(v) => selectBundle(index, v)}
                                                >
                                                    <SelectTrigger className="mt-1">
                                                        <SelectValue placeholder={t('invoices.select_bundle')} />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        {bundles.map((b) => (
                                                            <SelectItem key={b.id} value={b.id.toString()}>
                                                                {b.name} - {formatNumber(b.price, 4)} {data.currency}
                                                            </SelectItem>
                                                        ))}
                                                    </SelectContent>
                                                </Select>
                                            </div>
                                        )}

                                        {/* Quantity, Price, Discount, Tax, Total */}
                                        <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3">
                                            <div>
                                                <Label>{t('invoices.quantity')}</Label>
                                                <Input
                                                    type="number"
                                                    step="1"
                                                    min="1"
                                                    inputMode="numeric"
                                                    value={item.quantity}
                                                    onChange={(e) => updateItem(index, 'quantity', Math.trunc(parseFloat(e.target.value)) || 0)}
                                                    className="mt-1 h-10 text-base"
                                                />
                                            </div>
                                            <div>
                                                <Label>{t('invoices.unit_price')}</Label>
                                                <Input
                                                    type="number"
                                                    step="0.01"
                                                    value={item.unit_price}
                                                    onChange={(e) => updateItem(index, 'unit_price', parseFloat(e.target.value) || 0)}
                                                    className="mt-1"
                                                />
                                            </div>
                                            <div>
                                                <Label>{t('invoices.discount')}</Label>
                                                <Input
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    max="100"
                                                    value={item.discount}
                                                    onChange={(e) => updateItem(index, 'discount', parseFloat(e.target.value) || 0)}
                                                    className="mt-1"
                                                />
                                            </div>
                                            <div>
                                                <Label>{t('invoices.additional_discount')}</Label>
                                                <Input
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    max="100"
                                                    value={item.additional_discount}
                                                    onChange={(e) => updateItem(index, 'additional_discount', parseFloat(e.target.value) || 0)}
                                                    className="mt-1"
                                                />
                                            </div>
                                            <div>
                                                <Label>{t('invoices.tax_rate')} %</Label>
                                                <Input
                                                    type="number"
                                                    step="0.01"
                                                    value={effectiveTax(item.tax_rate)}
                                                    disabled={!isVatPayer}
                                                    title={!isVatPayer ? t('vat.non_payer_form_hint') : undefined}
                                                    onChange={(e) => updateItem(index, 'tax_rate', parseFloat(e.target.value) || 0)}
                                                    className="mt-1"
                                                    error={(errors as Record<string, string>)[`items.${index}.tax_rate`]}
                                                />
                                            </div>
                                            <div>
                                                <Label>{t('invoices.item_total')}</Label>
                                                <div className="mt-1 h-10 px-3 flex items-center bg-gray-100 rounded-md font-medium text-sm">
                                                    {formatNumber(calculateItemTotal(item), 2)} {data.currency}
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                ))}
                            </div>

                            {/* Totals */}
                            <div className="mt-6 pt-6 border-t">
                                <div className="flex justify-end">
                                    <div className="w-64 space-y-2">
                                        <div className="flex justify-between text-sm">
                                            <span className="text-gray-600">{t('invoices.subtotal')}:</span>
                                            <span className="font-medium">{formatNumber(subtotal, 2)} {data.currency}</span>
                                        </div>
                                        {discountAmount > 0 && (
                                            <div className="flex justify-between text-sm">
                                                <span className="text-gray-600">{t('invoices.discount')}:</span>
                                                <span className="font-medium text-red-600">-{formatNumber(discountAmount, 2)} {data.currency}</span>
                                            </div>
                                        )}
                                        <div className="flex justify-between text-sm">
                                            <span className="text-gray-600">{t('invoices.tax')}:</span>
                                            <span className="font-medium">{formatNumber(taxAmount, 2)} {data.currency}</span>
                                        </div>
                                        <div className="flex justify-between text-lg font-bold pt-2 border-t">
                                            <span>{t('invoices.total')}:</span>
                                            <span>{formatNumber(total, 2)} {data.currency}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <InvoiceExtras
                        clientId={data.client_id}
                        currency={data.currency}
                        vatRegime={data.vat_regime}
                        costCenterId={data.cost_center_id}
                        advanceIds={data.advance_ids}
                        advances={advances}
                        costCenters={costCenters}
                        isVatPayer={isVatPayer}
                        isForeign={isForeign}
                        language={data.language}
                        vatExemption={data.vat_exemption}
                        total={total}
                        error={(errors as Record<string, string>).vat_regime}
                        onChange={(patch) => setData((prev) => ({ ...prev, ...patch }))}
                    />

                    {/* Notes */}
                    <Card className="mb-6">
                        <CardHeader>
                            <CardTitle>{t('invoices.notes')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Textarea
                                value={data.notes}
                                onChange={(e) => setData('notes', e.target.value)}
                                placeholder={t('invoices.notes_placeholder')}
                                rows={4}
                            />
                        </CardContent>
                    </Card>

                    {/* Actions */}
                    <div className="flex items-center justify-end gap-4">
                        <Button variant="outline" asChild>
                            <Link href="/invoices">{t('general.cancel')}</Link>
                        </Button>
                        <Button type="submit" disabled={processing} loading={processing}>
                            {t('invoices.save_invoice')}
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}

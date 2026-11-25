import { FormEventHandler, useEffect, useMemo, useRef, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { DateInput } from '@/Components/ui/date-input';
import { Combobox, type ComboboxOption } from '@/Components/ui/combobox';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import InvoiceExtras, { type OpenAdvance } from '@/Components/InvoiceExtras';
import QuickClientDialog from '@/Components/Clients/QuickClientDialog';
import { useTranslation } from '@/hooks/use-translation';
import { useIsVatPayer } from '@/hooks/use-vat';
import { cn, formatNumber } from '@/lib/utils';
import { AlertCircle, ArrowLeft, Plus, Trash2 } from 'lucide-react';
import type { Article, Bundle, Client, Invoice } from '@/types';

export type Rates = Partial<Record<'EUR' | 'USD', { rate: number; date: string }>>;

export interface InvoiceFormProps {
    mode: 'create' | 'edit' | 'duplicate';
    invoice?: Invoice;
    clients: Client[];
    articles: Article[];
    bundles?: Bundle[];
    nextSequence?: number;
    advances?: OpenAdvance[];
    costCenters?: { id: number; code: string; name: string }[];
    rates?: Rates;
}

interface Line {
    /** 'a:12' = артикл, 'b:3' = пакет, '' = не е избрано */
    ref: string;
    description: string;
    code: string;
    unit: string;
    quantity: string;
    unit_price: string;
    tax_rate: number;
    discount: string;
    additional_discount: string;
    /** Цената е од артиклот (во денари) и се претвора при промена на валута */
    base_price_mkd: number | null;
}

const VAT_RATES = [18, 10, 5, 0];
const today = () => {
    // Македонски датум (не UTC): по полноќ во 00–02 ч. UTC сè уште е вчера
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};
const addDays = (iso: string, days: number) => {
    const [y, m, d] = iso.split('-').map(Number);
    const dt = new Date(y, m - 1, d + days);
    return `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}-${String(dt.getDate()).padStart(2, '0')}`;
};
const daysBetween = (from: string, to: string) => {
    const [a, b] = [from, to].map((s) => {
        const [y, m, d] = s.split('-').map(Number);
        return Date.UTC(y, m - 1, d);
    });
    return Math.round((b - a) / 86400000);
};
const num = (v: string | number | null | undefined) => {
    if (typeof v === 'number') return v;
    const n = parseFloat(String(v ?? '').replace(',', '.'));
    return Number.isFinite(n) ? n : 0;
};
const iso = (v?: string | null) => (v ? String(v).slice(0, 10) : '');

export default function InvoiceForm({ mode, invoice, clients, articles, bundles = [], nextSequence = 1, advances = [], costCenters = [], rates = {} }: InvoiceFormProps) {
    const { t } = useTranslation();
    const editing = mode === 'edit';

    // Нова фактура од картицата на клиентот: /invoices/create?client_id=…
    const presetId = !invoice && typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('client_id') : null;
    const preset = presetId ? clients.find((c) => c.id.toString() === presetId) : undefined;
    const presetForeign = !!(preset as { is_foreign?: boolean } | undefined)?.is_foreign;

    const articleById = useMemo(() => new Map(articles.map((a) => [a.id, a])), [articles]);
    const bundleById = useMemo(() => new Map(bundles.map((b) => [b.id, b])), [bundles]);

    const emptyLine = (client?: Client): Line => ({
        ref: '', description: '', code: '', unit: '', quantity: '1', unit_price: '', tax_rate: 18,
        discount: String(Number(client?.discount ?? 0)), additional_discount: String(Number(client?.additional_discount ?? 0)), base_price_mkd: null,
    });

    const fromItem = (item: any): Line => {
        const article = item.article_id ? articleById.get(Number(item.article_id)) : undefined;
        return {
            ref: item.bundle_id ? `b:${item.bundle_id}` : item.article_id ? `a:${item.article_id}` : '',
            description: item.description ?? '',
            code: item.code ?? '',
            unit: article?.unit ?? '',
            quantity: String(Number(item.quantity)),
            unit_price: String(Number(item.unit_price)),
            tax_rate: Number(item.tax_rate),
            discount: String(Number(item.discount ?? 0)),
            additional_discount: String(Number(item.additional_discount ?? 0)),
            base_price_mkd: null,
        };
    };

    const issueDefault = editing ? iso(invoice?.issue_date) : today();
    const inv = invoice as (Invoice & Record<string, any>) | undefined;

    const form = useForm({
        client_id: inv?.client_id?.toString() || preset?.id.toString() || '',
        branch_id: inv?.branch_id?.toString() || '',
        currency: inv?.currency || (presetForeign ? 'EUR' : 'MKD'),
        issue_date: issueDefault,
        supply_date: editing ? iso(inv?.supply_date) || issueDefault : issueDefault,
        due_date: editing ? iso(inv?.due_date) : addDays(issueDefault, 15),
        // Копија го задржува префиксот (на пр. „Ф“); бројот е следниот слободен
        invoice_prefix: editing || mode === 'duplicate' ? inv?.invoice_prefix || '' : '',
        invoice_sequence: editing ? Number(inv?.invoice_sequence) : nextSequence,
        notes: inv?.notes || '',
        lines: (inv?.items?.length ? inv.items.map(fromItem) : [emptyLine(preset)]) as Line[],
        vat_regime: inv?.vat_regime || 'standard',
        cost_center_id: inv?.cost_center_id?.toString() || '',
        advance_ids: editing ? ((inv?.advances ?? []) as { advance_invoice_id: number }[]).map((a) => a.advance_invoice_id) : ([] as number[]),
        language: inv?.language || (presetForeign ? 'en' : 'mk'),
        vat_exemption: inv?.vat_exemption || (presetForeign ? 'export_goods' : ''),
    });
    const { data, setData, processing, errors, transform, isDirty } = form;
    const err = errors as Record<string, string>;

    // Различни датуми: ако корисникот не го менувал датумот на промет, го следи датумот на издавање
    const supplyFollowsIssue = useRef(data.supply_date === data.issue_date);
    // Рок за плаќање во денови од датумот на издавање (за брзите копчиња)
    const dueDays = data.issue_date && data.due_date ? daysBetween(data.issue_date, data.due_date) : null;

    const client = clients.find((c) => c.id.toString() === data.client_id);
    const isForeign = !!(client as { is_foreign?: boolean } | undefined)?.is_foreign;
    const isVatPayer = useIsVatPayer(data.issue_date);
    const effectiveTax = (rate: number) => (isVatPayer && data.vat_regime === 'standard' && !isForeign ? rate : 0);

    const rate = data.currency !== 'MKD' ? rates[data.currency as 'EUR' | 'USD'] : undefined;
    const toCurrency = (mkd: number) => (data.currency === 'MKD' ? mkd : rate ? Math.round((mkd / rate.rate) * 100) / 100 : mkd);

    // ---------------------------------------------------------------- лини

    const setLines = (lines: Line[]) => setData('lines', lines);
    const updateLine = (i: number, patch: Partial<Line>) => setLines(data.lines.map((l, k) => (k === i ? { ...l, ...patch } : l)));

    const chooseItem = (i: number, ref: string) => {
        const [kind, idStr] = ref.split(':');
        const id = Number(idStr);
        const src = kind === 'b' ? bundleById.get(id) : articleById.get(id);
        if (!src) return;
        const price = Number(src.price);
        updateLine(i, {
            ref,
            description: src.name,
            code: src.code || '',
            unit: kind === 'a' ? (src as Article).unit : t('invoices.unit_bundle'),
            unit_price: String(toCurrency(price)),
            tax_rate: Number(src.tax_rate),
            base_price_mkd: price,
        });
    };

    const changeCurrency = (currency: string) => {
        const r = currency !== 'MKD' ? rates[currency as 'EUR' | 'USD'] : undefined;
        setData((prev) => ({
            ...prev,
            currency,
            // Цените од артиклите (во денари) се претвораат по курсот на НБРМ
            lines: prev.lines.map((l) =>
                l.base_price_mkd === null ? l : { ...l, unit_price: String(currency === 'MKD' ? l.base_price_mkd : r ? Math.round((l.base_price_mkd / r.rate) * 100) / 100 : l.base_price_mkd) },
            ),
        }));
    };

    const selectClient = (v: string) => {
        const c = clients.find((x) => x.id.toString() === v);
        const foreign = !!(c as { is_foreign?: boolean } | undefined)?.is_foreign;
        setData((prev) => ({
            ...prev,
            client_id: v,
            branch_id: '',
            lines: prev.lines.map((l) => ({ ...l, discount: String(Number(c?.discount ?? 0)), additional_discount: String(Number(c?.additional_discount ?? 0)) })),
            // Странски купувач: англиски документ, извоз, девизи
            ...(foreign
                ? { language: prev.language === 'mk' ? 'en' : prev.language, vat_exemption: prev.vat_exemption || 'export_goods', vat_regime: 'standard' }
                : { language: 'mk', vat_exemption: '' }),
        }));
        if (foreign && data.currency === 'MKD') changeCurrency('EUR');
    };

    // ---------------------------------------------------------------- збирови

    const lineNet = (l: Line) => num(l.quantity) * num(l.unit_price) * (1 - num(l.discount) / 100) * (1 - num(l.additional_discount) / 100);
    const lineGross = num as unknown as never; // (не се користи; задржано за јасност на типовите)
    void lineGross;

    const totals = useMemo(() => {
        const round2 = (n: number) => Math.round((n + Number.EPSILON) * 100) / 100;
        const byRate = new Map<number, { base: number; vat: number }>();
        let gross = 0;
        let discount = 0;
        for (const l of data.lines) {
            const base = num(l.quantity) * num(l.unit_price);
            const net = lineNet(l);
            const r = effectiveTax(l.tax_rate);
            const row = byRate.get(r) ?? { base: 0, vat: 0 };
            row.base += net;
            row.vat += round2((net * r) / 100);
            byRate.set(r, row);
            gross += base;
            discount += base - net;
        }
        // Како на серверот и на PDF-от: ДДВ по ставка заокружен на 2 децимали, па збир
        const netRaw = [...byRate.values()].reduce((s, r) => s + r.base, 0);
        for (const row of byRate.values()) {
            row.base = round2(row.base);
            row.vat = round2(row.vat);
        }
        const net = round2(netRaw);
        const vat = round2([...byRate.values()].reduce((s, r) => s + r.vat, 0));
        const total = data.currency === 'MKD' ? Math.round(netRaw + vat) : round2(netRaw + vat);
        return { byRate: [...byRate.entries()].sort((a, b) => b[0] - a[0]), gross, discount, net, vat, total };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [data.lines, data.currency, data.vat_regime, isVatPayer, isForeign]);

    // ---------------------------------------------------------------- брз внес на клиент

    const [quickClient, setQuickClient] = useState<{ open: boolean; name: string }>({ open: false, name: '' });

    // ---------------------------------------------------------------- незачувани промени

    const submitting = useRef(false);
    useEffect(() => {
        const beforeUnload = (e: BeforeUnloadEvent) => {
            if (isDirty && !submitting.current) {
                e.preventDefault();
                e.returnValue = '';
            }
        };
        window.addEventListener('beforeunload', beforeUnload);
        const off = router.on('before', (event) => {
            const visit = event.detail.visit;
            if (!isDirty || submitting.current || visit.method !== 'get' || visit.preserveState) return;
            if (!window.confirm(t('general.unsaved_confirm'))) event.preventDefault();
        });
        return () => {
            window.removeEventListener('beforeunload', beforeUnload);
            off();
        };
    }, [isDirty, t]);

    // ---------------------------------------------------------------- зачувување

    const summaryRef = useRef<HTMLDivElement>(null);
    const save = (action: 'draft' | 'issue') => {
        transform((d) => ({
            client_id: d.client_id,
            branch_id: d.branch_id,
            currency: d.currency,
            issue_date: d.issue_date,
            supply_date: d.supply_date || d.issue_date,
            due_date: d.due_date,
            invoice_prefix: d.invoice_prefix,
            invoice_sequence: d.invoice_sequence,
            notes: d.notes,
            vat_regime: d.vat_regime,
            cost_center_id: d.cost_center_id,
            advance_ids: d.advance_ids,
            language: d.language,
            vat_exemption: d.vat_exemption,
            action,
            items: d.lines.map((l) => {
                const [kind, id] = l.ref.split(':');
                return {
                    article_id: kind === 'a' ? id : '',
                    bundle_id: kind === 'b' ? id : '',
                    description: l.description,
                    code: l.code,
                    quantity: num(l.quantity),
                    unit_price: num(l.unit_price),
                    tax_rate: effectiveTax(l.tax_rate),
                    discount: num(l.discount),
                    additional_discount: num(l.additional_discount),
                };
            }),
        }) as never);
        submitting.current = true;
        const options = {
            preserveScroll: true,
            onError: () => {
                submitting.current = false;
                requestAnimationFrame(() => summaryRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
            },
            onFinish: () => {
                submitting.current = false;
            },
        };
        if (editing && invoice) form.put(`/invoices/${invoice.id}`, options);
        else form.post('/invoices', options);
    };
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        save('issue');
    };

    // Грешките на ставките: „items.2.quantity“ → ставка 3
    const itemError = (i: number, field: string) => err[`items.${i}.${field}`];
    const lineHasError = (i: number) => Object.keys(err).some((k) => k.startsWith(`items.${i}.`));
    const errorList = Object.entries(err).map(([key, message]) => {
        const m = /^items\.(\d+)\./.exec(key);
        return m ? `${t('invoices.line')} ${Number(m[1]) + 1}: ${message}` : message;
    });

    // ---------------------------------------------------------------- опции

    const clientOptions: ComboboxOption[] = clients.map((c) => ({
        value: c.id.toString(),
        label: c.company || c.name,
        hint: c.tax_number || undefined,
        keywords: `${c.name} ${c.city ?? ''}`,
    }));
    const itemOptions: ComboboxOption[] = [
        ...articles.map((a) => ({
            value: `a:${a.id}`,
            label: a.name,
            hint: `${formatNumber(toCurrency(Number(a.price)), 2)} ${data.currency}${a.track_inventory ? ` · ${formatNumber(Number(a.stock_quantity), Number(a.stock_quantity) % 1 ? 2 : 0)} ${a.unit}` : ''}`,
            keywords: `${a.code ?? ''} ${a.sku ?? ''}`,
        })),
        ...bundles.map((b) => ({
            value: `b:${b.id}`,
            label: `${t('invoices.bundle_prefix')} ${b.name}`,
            hint: `${formatNumber(toCurrency(Number(b.price)), 2)} ${data.currency}`,
            keywords: `${b.code ?? ''} ${b.sku ?? ''}`,
        })),
    ];

    const branches = (client as { branches?: { id: number; name: string; city?: string }[] } | undefined)?.branches ?? [];
    const year = data.issue_date ? Number(data.issue_date.slice(0, 4)) : new Date().getFullYear();

    const title = editing ? t('invoices.edit_title') : mode === 'duplicate' ? t('invoices.duplicate_title') : t('invoices.create_title');
    const backHref = editing && invoice ? `/invoices/${invoice.id}` : '/invoices';

    return (
        <AppLayout>
            <Head title={editing && invoice ? `${t('invoices.edit_title')} - ${invoice.invoice_number}` : title} />

            <div className="mx-auto max-w-6xl pb-28">
                <div className="mb-6">
                    <Button variant="ghost" size="sm" asChild className="mb-4">
                        <Link href={backHref} className="flex items-center gap-2">
                            <ArrowLeft className="h-4 w-4" />
                            {editing ? t('invoices.back_to_invoice') : t('invoices.back_to_list')}
                        </Link>
                    </Button>
                    <h1 className="text-2xl font-bold text-gray-900">{title}</h1>
                    <p className="mt-1 text-sm text-gray-500">{editing && invoice ? `${invoice.invoice_number} · ${t('invoices.status_draft')}` : t('invoices.create_subtitle')}</p>
                </div>

                <div ref={summaryRef} className="scroll-mt-4">
                    {errorList.length > 0 && (
                        <div role="alert" className="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                            <p className="flex items-center gap-2 font-medium">
                                <AlertCircle className="h-4 w-4" />
                                {t('invoices.not_saved_errors', { count: errorList.length })}
                            </p>
                            <ul className="mt-2 list-disc space-y-0.5 pl-6">
                                {errorList.slice(0, 8).map((m, i) => <li key={i}>{m}</li>)}
                            </ul>
                        </div>
                    )}
                </div>

                <form onSubmit={submit} noValidate>
                    {/* Основни податоци */}
                    <Card className="mb-6">
                        <CardHeader>
                            <CardTitle>{t('invoices.basic_info')}</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                                <div className="md:col-span-2">
                                    <Label htmlFor="client_id">{t('invoices.client')} *</Label>
                                    <Combobox
                                        id="client_id"
                                        className="mt-1"
                                        value={data.client_id}
                                        onChange={selectClient}
                                        options={clientOptions}
                                        placeholder={t('invoices.select_client')}
                                        searchPlaceholder={t('invoices.search_client')}
                                        emptyText={t('invoices.no_results')}
                                        createLabel={t('clients.quick_new_customer')}
                                        onCreate={(q) => setQuickClient({ open: true, name: q })}
                                        error={err.client_id}
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="currency">{t('invoices.currency')} *</Label>
                                    <Select value={data.currency} onValueChange={changeCurrency}>
                                        <SelectTrigger id="currency" className="mt-1">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="MKD">MKD — {t('invoices.currency_mkd')}</SelectItem>
                                            <SelectItem value="EUR">EUR — {t('invoices.currency_eur')}</SelectItem>
                                            <SelectItem value="USD">USD — {t('invoices.currency_usd')}</SelectItem>
                                        </SelectContent>
                                    </Select>
                                    {rate && <p className="mt-1 text-xs text-gray-500">{t('invoices.rate_hint', { rate: formatNumber(rate.rate, 4), date: rate.date })}</p>}
                                    {data.currency !== 'MKD' && !rate && <p className="mt-1 text-xs text-amber-700">{t('invoices.rate_missing')}</p>}
                                </div>
                            </div>

                            {branches.length > 0 && (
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
                            )}

                            <div className="grid grid-cols-2 gap-4 md:grid-cols-6">
                                <div className="col-span-1 md:col-span-1">
                                    <Label htmlFor="invoice_prefix">{t('invoices.prefix')}</Label>
                                    <Input id="invoice_prefix" value={data.invoice_prefix} onChange={(e) => setData('invoice_prefix', e.target.value)} className="mt-1" placeholder="Ф" error={err.invoice_prefix} />
                                </div>
                                <div className="col-span-1 md:col-span-1">
                                    <Label htmlFor="invoice_sequence">{t('invoices.number')} *</Label>
                                    <Input id="invoice_sequence" type="number" min={1} value={data.invoice_sequence} onChange={(e) => setData('invoice_sequence', parseInt(e.target.value) || 0)} className="mt-1" error={err.invoice_sequence} />
                                </div>
                                <div className="col-span-2 md:col-span-4">
                                    <Label>{t('invoices.number_preview')}</Label>
                                    <div className="mt-1 flex h-10 items-center rounded-md bg-gray-50 px-3 text-sm tabular-nums text-gray-700">
                                        {data.invoice_prefix ? `${data.invoice_prefix} ` : ''}{data.invoice_sequence || '?'}-{year}
                                        <span className="ml-2 text-xs text-gray-400">{t('invoices.number_preview_hint')}</span>
                                    </div>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                                <div>
                                    <Label htmlFor="issue_date">{t('invoices.issue_date')} *</Label>
                                    <DateInput
                                        id="issue_date"
                                        className="mt-1"
                                        value={data.issue_date}
                                        onChange={(e) => {
                                            const v = e.target.value;
                                            const days = dueDays;
                                            setData((prev) => ({
                                                ...prev,
                                                issue_date: v,
                                                supply_date: supplyFollowsIssue.current ? v : prev.supply_date,
                                                due_date: days !== null && v ? addDays(v, days) : prev.due_date,
                                            }));
                                        }}
                                        error={err.issue_date}
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="supply_date">{t('invoices.supply_date')}</Label>
                                    <DateInput
                                        id="supply_date"
                                        className="mt-1"
                                        value={data.supply_date}
                                        onChange={(e) => {
                                            supplyFollowsIssue.current = e.target.value === data.issue_date;
                                            setData('supply_date', e.target.value);
                                        }}
                                        error={err.supply_date}
                                    />
                                    <p className="mt-1 text-xs text-gray-500">{t('invoices.supply_date_hint')}</p>
                                </div>
                                <div>
                                    <Label htmlFor="due_date">{t('invoices.due_date')} *</Label>
                                    <DateInput id="due_date" className="mt-1" value={data.due_date} onChange={(e) => setData('due_date', e.target.value)} error={err.due_date} />
                                    <div className="mt-1.5 flex flex-wrap gap-1.5">
                                        {[0, 15, 30, 60].map((d) => (
                                            <button
                                                key={d}
                                                type="button"
                                                onClick={() => setData('due_date', addDays(data.issue_date || today(), d))}
                                                className={cn(
                                                    'rounded-full border px-2 py-0.5 text-xs',
                                                    dueDays === d ? 'border-blue-300 bg-blue-50 text-blue-700' : 'border-gray-200 text-gray-600 hover:bg-gray-50',
                                                )}
                                            >
                                                {d === 0 ? t('invoices.due_today') : t('invoices.due_days', { days: d })}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Ставки */}
                    <Card className="mb-6">
                        <CardHeader className="flex flex-row items-center justify-between space-y-0">
                            <CardTitle>{t('invoices.items')}</CardTitle>
                            {!isVatPayer && <span className="text-xs text-gray-500">{t('vat.non_payer_form_hint')}</span>}
                        </CardHeader>
                        <CardContent className="px-0 sm:px-6">
                            {/* Наслови на колони (десктоп) */}
                            <div className="hidden grid-cols-[2rem_minmax(0,1fr)_6rem_7rem_4.5rem_4.5rem_5.5rem_7rem_2.5rem] gap-2 border-b border-gray-200 px-1 pb-2 text-xs font-medium uppercase tracking-wide text-gray-500 lg:grid">
                                <span>#</span>
                                <span>{t('invoices.article')}</span>
                                <span className="text-right">{t('invoices.quantity')}</span>
                                <span className="text-right">{t('invoices.unit_price')}</span>
                                <span className="text-right">{t('invoices.discount_short')}</span>
                                <span className="text-right">{t('invoices.additional_discount_short')}</span>
                                <span className="text-right">{t('invoices.tax_rate')}</span>
                                <span className="text-right">{t('invoices.item_total')}</span>
                                <span />
                            </div>

                            <div className="divide-y divide-gray-100">
                                {data.lines.map((l, i) => {
                                    const net = lineNet(l);
                                    const total = net * (1 + effectiveTax(l.tax_rate) / 100);
                                    return (
                                        <div
                                            key={i}
                                            className={cn(
                                                'grid grid-cols-2 items-start gap-2 px-4 py-3 sm:px-1 lg:grid-cols-[2rem_minmax(0,1fr)_6rem_7rem_4.5rem_4.5rem_5.5rem_7rem_2.5rem]',
                                                lineHasError(i) && 'bg-red-50/60',
                                            )}
                                        >
                                            <span className="col-span-2 pt-2.5 text-sm text-gray-400 lg:col-span-1">{i + 1}</span>
                                            <div className="col-span-2 lg:col-span-1">
                                                <Label className="lg:sr-only">{t('invoices.article')} *</Label>
                                                <Combobox
                                                    className="mt-1 lg:mt-0"
                                                    aria-label={`${t('invoices.article')} ${i + 1}`}
                                                    value={l.ref}
                                                    onChange={(v) => chooseItem(i, v)}
                                                    options={itemOptions}
                                                    placeholder={t('invoices.select_article')}
                                                    searchPlaceholder={t('invoices.search_article')}
                                                    emptyText={t('invoices.no_results')}
                                                    error={itemError(i, 'article_id') || itemError(i, 'bundle_id') || itemError(i, 'description')}
                                                />
                                            </div>
                                            <div>
                                                <Label className="lg:sr-only">{t('invoices.quantity')}</Label>
                                                <div className="relative mt-1 lg:mt-0">
                                                    <Input
                                                        type="text"
                                                        inputMode="decimal"
                                                        aria-label={`${t('invoices.quantity')} ${i + 1}`}
                                                        value={l.quantity}
                                                        onChange={(e) => updateLine(i, { quantity: e.target.value.replace(/[^0-9.,]/g, '') })}
                                                        className={cn('text-right tabular-nums', l.unit && 'pr-9')}
                                                        error={itemError(i, 'quantity')}
                                                    />
                                                    {l.unit && <span className="pointer-events-none absolute right-2 top-2.5 text-xs text-gray-400">{l.unit}</span>}
                                                </div>
                                            </div>
                                            <div>
                                                <Label className="lg:sr-only">{t('invoices.unit_price')}</Label>
                                                <Input
                                                    type="text"
                                                    inputMode="decimal"
                                                    aria-label={`${t('invoices.unit_price')} ${i + 1}`}
                                                    value={l.unit_price}
                                                    onChange={(e) => updateLine(i, { unit_price: e.target.value.replace(/[^0-9.,]/g, ''), base_price_mkd: null })}
                                                    className="mt-1 text-right tabular-nums lg:mt-0"
                                                    placeholder="0,00"
                                                    error={itemError(i, 'unit_price')}
                                                />
                                            </div>
                                            <div>
                                                <Label className="lg:sr-only">{t('invoices.discount')}</Label>
                                                <Input type="text" inputMode="decimal" aria-label={`${t('invoices.discount')} ${i + 1}`} value={l.discount} onChange={(e) => updateLine(i, { discount: e.target.value.replace(/[^0-9.,]/g, '') })} className="mt-1 text-right tabular-nums lg:mt-0" error={itemError(i, 'discount')} />
                                            </div>
                                            <div>
                                                <Label className="lg:sr-only">{t('invoices.additional_discount')}</Label>
                                                <Input type="text" inputMode="decimal" aria-label={`${t('invoices.additional_discount')} ${i + 1}`} value={l.additional_discount} onChange={(e) => updateLine(i, { additional_discount: e.target.value.replace(/[^0-9.,]/g, '') })} className="mt-1 text-right tabular-nums lg:mt-0" error={itemError(i, 'additional_discount')} />
                                            </div>
                                            <div>
                                                <Label className="lg:sr-only">{t('invoices.tax_rate')}</Label>
                                                <Select value={String(effectiveTax(l.tax_rate))} onValueChange={(v) => updateLine(i, { tax_rate: Number(v) })} disabled={!isVatPayer || isForeign || data.vat_regime !== 'standard'}>
                                                    <SelectTrigger className="mt-1 lg:mt-0" aria-label={`${t('invoices.tax_rate')} ${i + 1}`} error={itemError(i, 'tax_rate')}>
                                                        <SelectValue />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        {VAT_RATES.map((r) => <SelectItem key={r} value={String(r)}>{r}%</SelectItem>)}
                                                    </SelectContent>
                                                </Select>
                                            </div>
                                            <div className="text-right">
                                                <Label className="lg:sr-only">{t('invoices.item_total')}</Label>
                                                <div className="mt-1 flex h-10 items-center justify-end text-sm font-medium tabular-nums text-gray-900 lg:mt-0">
                                                    {formatNumber(total, 2)}
                                                </div>
                                            </div>
                                            <div className="flex justify-end lg:pt-0">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={t('invoices.remove_item', { n: i + 1 })}
                                                    title={t('invoices.remove_item', { n: i + 1 })}
                                                    onClick={() => data.lines.length > 1 && setLines(data.lines.filter((_, k) => k !== i))}
                                                    disabled={data.lines.length === 1}
                                                >
                                                    <Trash2 className="h-4 w-4 text-gray-400 hover:text-red-600" />
                                                </Button>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>

                            <div className="px-4 pt-3 sm:px-1">
                                <Button type="button" variant="outline" size="sm" onClick={() => setLines([...data.lines, emptyLine(client)])}>
                                    <Plus className="mr-2 h-4 w-4" />
                                    {t('invoices.add_item')}
                                </Button>
                            </div>

                            {/* Рекапитулација по стапка */}
                            <div className="mt-6 flex justify-end border-t px-4 pt-4 sm:px-1">
                                <dl className="w-full max-w-sm space-y-1.5 text-sm">
                                    {totals.discount > 0.004 && (
                                        <div className="flex justify-between text-gray-600">
                                            <dt>{t('invoices.discount')}</dt>
                                            <dd className="tabular-nums">−{formatNumber(totals.discount, 2)}</dd>
                                        </div>
                                    )}
                                    {totals.byRate.map(([r, row]) => (
                                        <div key={r} className="flex justify-between text-gray-600">
                                            <dt>{r > 0 ? t('invoices.base_and_vat_at', { rate: r }) : t('invoices.base_no_vat')}</dt>
                                            <dd className="tabular-nums">
                                                {formatNumber(row.base, 2)}
                                                {r > 0 && <span className="text-gray-400"> + {formatNumber(row.vat, 2)}</span>}
                                            </dd>
                                        </div>
                                    ))}
                                    <div className="flex justify-between text-gray-600">
                                        <dt>{t('invoices.subtotal')}</dt>
                                        <dd className="tabular-nums">{formatNumber(totals.net, 2)} {data.currency}</dd>
                                    </div>
                                    <div className="flex justify-between text-gray-600">
                                        <dt>{t('invoices.tax')}</dt>
                                        <dd className="tabular-nums">{formatNumber(totals.vat, 2)} {data.currency}</dd>
                                    </div>
                                    <div className="flex justify-between border-t pt-2 text-base font-semibold text-gray-900">
                                        <dt>{t('invoices.total')}</dt>
                                        <dd className="tabular-nums">{formatNumber(totals.total, 2)} {data.currency}</dd>
                                    </div>
                                    {rate && (
                                        <div className="flex justify-between text-xs text-gray-500">
                                            <dt>{t('invoices.mkd_counter_value')}</dt>
                                            <dd className="tabular-nums">{formatNumber(totals.total * rate.rate, 2)} MKD</dd>
                                        </div>
                                    )}
                                </dl>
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
                        total={totals.total}
                        error={err.vat_regime}
                        onChange={(patch) => setData((prev) => ({ ...prev, ...patch }))}
                    />

                    <Card className="mb-6">
                        <CardHeader>
                            <CardTitle>{t('invoices.notes')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Textarea value={data.notes} onChange={(e) => setData('notes', e.target.value)} placeholder={t('invoices.notes_placeholder')} rows={3} />
                        </CardContent>
                    </Card>

                    {/* Лента со збир и копчиња, секогаш видлива долу */}
                    <div className="fixed inset-x-0 bottom-0 z-30 border-t border-gray-200 bg-white/95 backdrop-blur lg:left-[248px]">
                        <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
                            <div className="text-sm text-gray-600">
                                {t('invoices.total')}: <span className="text-lg font-semibold tabular-nums text-gray-900">{formatNumber(totals.total, 2)} {data.currency}</span>
                            </div>
                            <div className="flex items-center gap-2">
                                <Button variant="ghost" asChild>
                                    <Link href={backHref}>{t('general.cancel')}</Link>
                                </Button>
                                <Button type="button" variant="outline" disabled={processing} onClick={() => save('draft')}>
                                    {t('invoices.save_draft')}
                                </Button>
                                <Button type="submit" disabled={processing} loading={processing}>
                                    {t('invoices.issue_invoice')}
                                </Button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <QuickClientDialog
                open={quickClient.open}
                initialName={quickClient.name}
                onOpenChange={(open) => setQuickClient((q) => ({ ...q, open }))}
                onCreated={(id) => selectClient(String(id))}
            />
        </AppLayout>
    );
}

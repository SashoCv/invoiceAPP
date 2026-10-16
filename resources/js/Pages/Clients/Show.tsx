import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import {
    AlertCircle, ArrowLeft, Banknote, Building2, CheckCircle2, Clock, FileDown, FileText, Hash, Mail, MapPin,
    Package, Pencil, Phone, Plus, Scale, Wallet,
} from 'lucide-react';
import type { Client } from '@/types';

interface ArticleBreakdown { name: string; total_quantity: number; total_amount: number }

interface Stats {
    total_invoiced: number; total_paid: number; total_unpaid: number; total_overdue: number;
    invoice_count: number; currency: string;
    other_currencies: { currency: string; invoiced: number; paid: number; unpaid: number; overdue: number }[];
}

interface CardRow {
    date: string; kind: 'document' | 'payment'; type: string; number: string; url: string; description: string;
    due_date: string | null; currency: string; charge: number; payment: number; balance: number;
}
interface CardCurrency { currency: string; opening: number; charge: number; payment: number; closing: number; rows: CardRow[] }
interface OpenItem {
    id: number; number: string; date: string; due_date: string | null; total: number; paid: number; open: number;
    currency: string; days_overdue: number; url: string; label: string | null;
}
interface Card { side: 'customers' | 'suppliers'; from: string; to: string; as_of: string; currencies: CardCurrency[]; open: OpenItem[]; overdue: number }
type Filters = { from: string; to: string; side: 'customers' | 'suppliers' };

interface ShowClientProps {
    client: Client;
    stats: Stats;
    articleBreakdown: ArticleBreakdown[];
    card: Card;
    sides: { customers: boolean; suppliers: boolean };
    filters: Filters;
}

const money = (n: number) => formatNumber(n, 2);
const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

function StatCard({ icon, tone, label, value, currency, children }: { icon: React.ReactNode; tone: string; label: string; value: number; currency: string; children?: React.ReactNode }) {
    return (
        <div className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <div className="flex items-center gap-2 text-xs font-medium text-gray-500">
                <span className={cn('flex h-7 w-7 items-center justify-center rounded-lg', tone)}>{icon}</span>
                {label}
            </div>
            <p className="mt-2 text-xl font-semibold tabular-nums text-gray-900">
                {money(value)} <span className="text-sm font-normal text-gray-400">{currency}</span>
            </p>
            {children}
        </div>
    );
}

export default function ShowClient({ client, stats, articleBreakdown, card, sides, filters }: ShowClientProps) {
    const { t } = useTranslation();
    const [tab, setTab] = useState<'card' | 'open' | 'articles' | 'info'>('card');
    const [range, setRange] = useState({ from: filters.from, to: filters.to });
    const customers = card.side === 'customers';
    const name = client.company || client.name;
    const paidPct = stats.total_invoiced > 0 ? Math.min(100, Math.round((stats.total_paid / stats.total_invoiced) * 100)) : 0;

    const load = (next: Partial<Filters>) => {
        const f = { ...filters, ...range, ...next };
        setRange({ from: f.from, to: f.to });
        router.get(`/clients/${client.id}`, f, { preserveState: true, preserveScroll: true, replace: true, only: ['card', 'filters'] });
    };

    const now = new Date();
    const presets = [
        { label: t('clients.card_this_month'), from: iso(new Date(now.getFullYear(), now.getMonth(), 1)), to: iso(now) },
        { label: t('clients.card_this_year'), from: `${now.getFullYear()}-01-01`, to: iso(now) },
        { label: t('clients.card_last_year'), from: `${now.getFullYear() - 1}-01-01`, to: `${now.getFullYear() - 1}-12-31` },
        { label: t('clients.card_all'), from: '2000-01-01', to: iso(now) },
    ];

    const pdfUrl = `/clients/${client.id}/card.pdf?${new URLSearchParams({ from: filters.from, to: filters.to, side: filters.side })}`;
    // Купувач: Должи = фактура, Побарува = уплата. Добавувач: обратно.
    const debit = (r: { charge: number; payment: number }) => (customers ? r.charge : r.payment);
    const credit = (r: { charge: number; payment: number }) => (customers ? r.payment : r.charge);

    const tabs = [
        { key: 'card' as const, label: t('clients.card_title'), icon: Scale },
        { key: 'open' as const, label: t('clients.card_open'), icon: Clock, count: card.open.length },
        { key: 'articles' as const, label: t('clients.article_breakdown'), icon: Package },
        { key: 'info' as const, label: t('clients.contact_info'), icon: Building2 },
    ];

    const contact = [
        client.tax_number && { icon: Hash, text: `${t('clients.tax_number')}: ${client.tax_number}` },
        client.email && { icon: Mail, text: client.email, href: `mailto:${client.email}` },
        client.phone && { icon: Phone, text: client.phone, href: `tel:${client.phone}` },
        (client.city || client.address) && { icon: MapPin, text: [client.address, client.city].filter(Boolean).join(', ') },
    ].filter(Boolean) as { icon: typeof Hash; text: string; href?: string }[];

    return (
        <AppLayout>
            <Head title={name} />

            <div className="mx-auto max-w-6xl space-y-6">
                {/* Заглавие */}
                <div>
                    <Link href="/clients" className="mb-3 inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-900">
                        <ArrowLeft className="h-4 w-4" />{t('clients.back_to_list')}
                    </Link>
                    <div className="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
                        <div className="flex min-w-0 items-start gap-4">
                            <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-blue-600 text-lg font-semibold text-white">
                                {name.split(' ').map((p) => p.charAt(0)).join('').slice(0, 2).toUpperCase()}
                            </div>
                            <div className="min-w-0">
                                <h1 className="truncate text-2xl font-bold text-gray-900">{name}</h1>
                                {client.company && client.name && <p className="text-sm text-gray-500">{client.name}</p>}
                                {contact.length > 0 && (
                                    <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm text-gray-500">
                                        {contact.map((c, i) => (
                                            <span key={i} className="inline-flex items-center gap-1.5">
                                                <c.icon className="h-3.5 w-3.5 text-gray-400" />
                                                {c.href ? <a href={c.href} className="hover:text-blue-600">{c.text}</a> : c.text}
                                            </span>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" size="sm" asChild>
                                <a href={pdfUrl} target="_blank" rel="noreferrer"><FileDown className="mr-1.5 h-4 w-4" />{t('clients.card_pdf')}</a>
                            </Button>
                            <Button variant="outline" size="sm" asChild>
                                <a href={`/payments/ios/${client.id}`} target="_blank" rel="noreferrer"><Scale className="mr-1.5 h-4 w-4" />{t('clients.card_ios')}</a>
                            </Button>
                            <Button variant="outline" size="sm" asChild>
                                <Link href={`/clients/${client.id}/edit`}><Pencil className="mr-1.5 h-4 w-4" />{t('clients.edit')}</Link>
                            </Button>
                            <Button size="sm" asChild>
                                <Link href={`/invoices/create?client_id=${client.id}`}><Plus className="mr-1.5 h-4 w-4" />{t('clients.new_invoice')}</Link>
                            </Button>
                        </div>
                    </div>
                </div>

                {/* Збир */}
                <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    <StatCard icon={<FileText className="h-4 w-4" />} tone="bg-blue-50 text-blue-600" label={t('clients.total_invoiced')} value={stats.total_invoiced} currency={stats.currency}>
                        <p className="mt-1 text-xs text-gray-500">{stats.invoice_count} {t('clients.card_documents')}</p>
                    </StatCard>
                    <StatCard icon={<CheckCircle2 className="h-4 w-4" />} tone="bg-green-50 text-green-600" label={t('clients.total_paid')} value={stats.total_paid} currency={stats.currency}>
                        <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-gray-100"><div className="h-full rounded-full bg-green-500" style={{ width: `${paidPct}%` }} /></div>
                        <p className="mt-1 text-xs text-gray-500">{paidPct}% {t('clients.card_collected')}</p>
                    </StatCard>
                    <StatCard icon={<Wallet className="h-4 w-4" />} tone="bg-amber-50 text-amber-600" label={t('clients.card_owes')} value={stats.total_unpaid} currency={stats.currency}>
                        <p className="mt-1 text-xs text-gray-500">{card.side === 'customers' ? card.open.length : '—'} {t('clients.card_open_docs')}</p>
                    </StatCard>
                    <StatCard icon={<AlertCircle className="h-4 w-4" />} tone={stats.total_overdue > 0 ? 'bg-red-50 text-red-600' : 'bg-gray-50 text-gray-400'} label={t('clients.card_overdue')} value={stats.total_overdue} currency={stats.currency}>
                        <p className={cn('mt-1 text-xs', stats.total_overdue > 0 ? 'text-red-600' : 'text-gray-500')}>{stats.total_overdue > 0 ? t('clients.card_overdue_hint') : t('clients.card_no_overdue')}</p>
                    </StatCard>
                </div>
                {stats.other_currencies.length > 0 && (
                    <p className="-mt-3 text-xs text-gray-500">
                        {t('clients.card_also')}: {stats.other_currencies.map((c) => `${money(c.invoiced)} ${c.currency} (${t('clients.card_owes').toLowerCase()} ${money(c.unpaid)})`).join(' · ')}
                    </p>
                )}

                {/* Табови */}
                <div className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div className="flex gap-1 overflow-x-auto border-b border-gray-200 px-2">
                        {tabs.map((tb) => (
                            <button
                                key={tb.key}
                                type="button"
                                onClick={() => setTab(tb.key)}
                                className={cn('-mb-px flex shrink-0 items-center gap-2 border-b-2 px-3 py-3 text-sm font-medium transition-colors',
                                    tab === tb.key ? 'border-blue-600 text-blue-700' : 'border-transparent text-gray-500 hover:text-gray-800')}
                            >
                                <tb.icon className="h-4 w-4" />{tb.label}
                                {!!tb.count && <span className="rounded-full bg-amber-100 px-1.5 text-xs text-amber-800">{tb.count}</span>}
                            </button>
                        ))}
                    </div>

                    {(tab === 'card' || tab === 'open') && (
                        <div className="flex flex-col gap-3 border-b border-gray-100 bg-gray-50/60 px-4 py-3 lg:flex-row lg:items-center lg:justify-between">
                            <div className="flex flex-wrap items-center gap-2">
                                {sides.customers && sides.suppliers && (
                                    <div className="inline-flex rounded-lg border border-gray-200 bg-white p-0.5">
                                        {(['customers', 'suppliers'] as const).map((s) => (
                                            <button key={s} type="button" onClick={() => load({ side: s })}
                                                className={cn('rounded-md px-3 py-1 text-sm', filters.side === s ? 'bg-blue-600 text-white' : 'text-gray-600 hover:text-gray-900')}>
                                                {t(`clients.card_side_${s}`)}
                                            </button>
                                        ))}
                                    </div>
                                )}
                                {presets.map((p) => (
                                    <button key={p.label} type="button" onClick={() => load({ from: p.from, to: p.to })}
                                        className={cn('rounded-full border px-3 py-1 text-xs font-medium',
                                            filters.from === p.from && filters.to === p.to ? 'border-blue-600 bg-blue-50 text-blue-700' : 'border-gray-200 bg-white text-gray-600 hover:border-gray-300')}>
                                        {p.label}
                                    </button>
                                ))}
                            </div>
                            <div className="flex items-center gap-2">
                                <Input type="date" className="h-9 w-[9.5rem]" value={range.from} onChange={(e) => setRange((r) => ({ ...r, from: e.target.value }))} />
                                <span className="text-gray-400">—</span>
                                <Input type="date" className="h-9 w-[9.5rem]" value={range.to} onChange={(e) => setRange((r) => ({ ...r, to: e.target.value }))} />
                                <Button size="sm" variant="outline" onClick={() => load({})} disabled={range.from === filters.from && range.to === filters.to}>{t('clients.card_apply')}</Button>
                            </div>
                        </div>
                    )}

                    {/* Аналитичка картица */}
                    {tab === 'card' && (
                        card.currencies.length === 0 ? (
                            <div className="px-6 py-14 text-center text-sm text-gray-500">{t('clients.card_empty')}</div>
                        ) : card.currencies.map((c) => (
                            <div key={c.currency}>
                                <div className="grid grid-cols-2 gap-px border-b border-gray-100 bg-gray-100 sm:grid-cols-4">
                                    {[
                                        { label: t('clients.card_opening'), value: c.opening },
                                        { label: customers ? t('clients.card_invoiced') : t('clients.card_received'), value: c.charge },
                                        { label: customers ? t('clients.card_collected_amt') : t('clients.card_paid_out'), value: c.payment },
                                        { label: customers ? t('clients.card_owes') : t('clients.card_we_owe'), value: c.closing, strong: true },
                                    ].map((s) => (
                                        <div key={s.label} className="bg-white px-4 py-3">
                                            <p className="text-xs text-gray-500">{s.label}{card.currencies.length > 1 ? ` · ${c.currency}` : ''}</p>
                                            <p className={cn('mt-0.5 tabular-nums', s.strong ? 'text-lg font-semibold' : 'font-medium', s.strong && c.closing > 0.01 && 'text-amber-700')}>
                                                {money(s.value)} <span className="text-xs font-normal text-gray-400">{c.currency}</span>
                                            </p>
                                        </div>
                                    ))}
                                </div>
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[760px] text-sm">
                                        <thead>
                                            <tr className="border-b border-gray-200 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
                                                <th className="px-4 py-2.5">{t('clients.card_date')}</th>
                                                <th className="px-4 py-2.5">{t('clients.card_document')}</th>
                                                <th className="px-4 py-2.5">{t('clients.card_description')}</th>
                                                <th className="px-4 py-2.5">{t('clients.card_due')}</th>
                                                <th className="px-4 py-2.5 text-right">{t('clients.card_debit')}</th>
                                                <th className="px-4 py-2.5 text-right">{t('clients.card_credit')}</th>
                                                <th className="px-4 py-2.5 text-right">{t('clients.card_balance')}</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-gray-100">
                                            <tr className="bg-gray-50/70 text-gray-500">
                                                <td className="px-4 py-2 tabular-nums">{formatDate(card.from)}</td>
                                                <td className="px-4 py-2 italic" colSpan={5}>{t('clients.card_opening')}</td>
                                                <td className="px-4 py-2 text-right font-medium tabular-nums">{money(c.opening)}</td>
                                            </tr>
                                            {c.rows.map((r, i) => (
                                                <tr key={i} className="hover:bg-gray-50">
                                                    <td className="whitespace-nowrap px-4 py-2 tabular-nums text-gray-600">{formatDate(r.date)}</td>
                                                    <td className="whitespace-nowrap px-4 py-2">
                                                        {r.url.startsWith('/invoices/')
                                                            ? <Link href={r.url} className="font-medium text-blue-600 hover:text-blue-800">{r.number}</Link>
                                                            : <span className="font-medium">{r.number}</span>}
                                                    </td>
                                                    <td className="px-4 py-2">
                                                        <span className="inline-flex items-center gap-1.5 text-gray-700">
                                                            {r.kind === 'payment'
                                                                ? <Banknote className="h-3.5 w-3.5 shrink-0 text-green-600" />
                                                                : <FileText className={cn('h-3.5 w-3.5 shrink-0', r.type === 'invoice' ? 'text-gray-400' : 'text-purple-500')} />}
                                                            {r.description}
                                                        </span>
                                                    </td>
                                                    <td className="whitespace-nowrap px-4 py-2 tabular-nums text-gray-500">{r.due_date ? formatDate(r.due_date) : ''}</td>
                                                    <td className={cn('whitespace-nowrap px-4 py-2 text-right tabular-nums', !customers && 'text-green-700')}>{debit(r) ? money(debit(r)) : ''}</td>
                                                    <td className={cn('whitespace-nowrap px-4 py-2 text-right tabular-nums', customers && 'text-green-700')}>{credit(r) ? money(credit(r)) : ''}</td>
                                                    <td className="whitespace-nowrap px-4 py-2 text-right font-medium tabular-nums">{money(r.balance)}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                        <tfoot>
                                            <tr className="border-t-2 border-gray-200 bg-gray-50 font-semibold">
                                                <td className="px-4 py-2.5 text-right" colSpan={4}>{t('clients.card_turnover')}</td>
                                                <td className="px-4 py-2.5 text-right tabular-nums">{money(customers ? c.charge : c.payment)}</td>
                                                <td className="px-4 py-2.5 text-right tabular-nums">{money(customers ? c.payment : c.charge)}</td>
                                                <td className="px-4 py-2.5 text-right tabular-nums">{money(c.closing)} <span className="text-xs font-normal text-gray-400">{c.currency}</span></td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>
                        ))
                    )}

                    {/* Отворени документи */}
                    {tab === 'open' && (
                        card.open.length === 0 ? (
                            <div className="flex flex-col items-center px-6 py-14 text-center">
                                <CheckCircle2 className="h-10 w-10 text-green-500" />
                                <p className="mt-3 text-sm font-medium text-gray-800">{t('clients.card_all_paid')}</p>
                                <p className="mt-1 text-xs text-gray-500">{t('clients.card_as_of')} {formatDate(card.as_of)}</p>
                            </div>
                        ) : (
                            <ul className="divide-y divide-gray-100">
                                {card.open.map((o) => {
                                    const pct = o.total ? Math.max(0, Math.min(100, Math.round((o.paid / o.total) * 100))) : 0;
                                    return (
                                        <li key={o.id} className="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center sm:gap-4">
                                            <div className="min-w-0 sm:w-56">
                                                {o.url.startsWith('/invoices/')
                                                    ? <Link href={o.url} className="font-medium text-blue-600 hover:text-blue-800">{o.number}</Link>
                                                    : <span className="font-medium">{o.number}</span>}
                                                <p className="text-xs text-gray-500">{o.label ? `${o.label} · ` : ''}{formatDate(o.date)}</p>
                                            </div>
                                            <div className="flex-1">
                                                <div className="h-1.5 overflow-hidden rounded-full bg-gray-100"><div className="h-full rounded-full bg-green-500" style={{ width: `${pct}%` }} /></div>
                                                <p className="mt-1 text-xs text-gray-500">{t('clients.total_paid')} {money(o.paid)} / {money(o.total)} {o.currency}</p>
                                            </div>
                                            <div className="sm:w-36">
                                                {o.days_overdue > 0 ? (
                                                    <span className="inline-flex items-center gap-1 rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700">
                                                        <AlertCircle className="h-3 w-3" />{t('clients.card_days_late', { days: String(o.days_overdue) })}
                                                    </span>
                                                ) : (
                                                    <span className="text-xs text-gray-500">{o.due_date ? `${t('clients.card_due')} ${formatDate(o.due_date)}` : ''}</span>
                                                )}
                                            </div>
                                            <p className="text-right text-base font-semibold tabular-nums sm:w-40">{money(o.open)} <span className="text-xs font-normal text-gray-400">{o.currency}</span></p>
                                        </li>
                                    );
                                })}
                            </ul>
                        )
                    )}

                    {/* Артикли */}
                    {tab === 'articles' && (
                        articleBreakdown.length === 0 ? (
                            <p className="px-6 py-14 text-center text-sm text-gray-500">{t('clients.no_articles')}</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b border-gray-200 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
                                            <th className="px-4 py-2.5">{t('clients.article_name')}</th>
                                            <th className="px-4 py-2.5 text-right">{t('clients.total_quantity')}</th>
                                            <th className="px-4 py-2.5 text-right">{t('clients.total_amount')}</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100">
                                        {articleBreakdown.map((item, index) => (
                                            <tr key={index} className="hover:bg-gray-50">
                                                <td className="px-4 py-2 font-medium text-gray-800">{item.name}</td>
                                                <td className="px-4 py-2 text-right tabular-nums">{formatNumber(Number(item.total_quantity), 2)}</td>
                                                <td className="px-4 py-2 text-right tabular-nums">{money(Number(item.total_amount))} {stats.currency}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )
                    )}

                    {/* Податоци */}
                    {tab === 'info' && (
                        <dl className="grid gap-x-8 gap-y-4 p-5 text-sm sm:grid-cols-2">
                            {[
                                [t('clients.email'), client.email],
                                [t('clients.phone'), client.phone],
                                [t('clients.tax_number'), client.tax_number],
                                [t('clients.registration_number'), client.registration_number],
                                [t('clients.address'), client.address],
                                [t('clients.city'), client.city],
                                [t('clients.postal_code'), client.postal_code || client.zip_code],
                                [t('clients.country'), client.country],
                            ].filter(([, v]) => v).map(([label, value]) => (
                                <div key={label as string} className="border-b border-gray-100 pb-2">
                                    <dt className="text-xs text-gray-500">{label}</dt>
                                    <dd className="mt-0.5 font-medium text-gray-900">{value}</dd>
                                </div>
                            ))}
                        </dl>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}

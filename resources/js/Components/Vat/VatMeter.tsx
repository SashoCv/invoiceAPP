import { Link } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2 } from 'lucide-react';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import { useTranslation } from '@/hooks/use-translation';
import type { VatThreshold } from '@/types';

/** Мерач на прагот за ДДВ регистрација (2.000.000 ден.) — for companies that are not VAT payers */
export default function VatMeter({ threshold, compact = false }: { threshold: VatThreshold; compact?: boolean }) {
    const { t } = useTranslation();
    const pct = Math.min(threshold.percent, 100);
    const bar = {
        ok: 'bg-green-500',
        warning: 'bg-amber-500',
        danger: 'bg-orange-600',
        crossed: 'bg-red-600',
    }[threshold.level];
    const c = threshold.crossed;

    return (
        <div className="space-y-3">
            <div>
                <div className="flex items-baseline justify-between gap-2">
                    <span className="text-sm text-gray-500">{t('vat.meter_turnover', { year: String(threshold.year) })}</span>
                    <span className="text-sm text-gray-500">{t('vat.meter_of', { amount: formatNumber(threshold.threshold, 0) })}</span>
                </div>
                <div className="mt-1 flex items-baseline gap-2">
                    <span className="text-2xl font-bold text-gray-900">{formatNumber(threshold.turnover, 0)}</span>
                    <span className={cn('text-sm font-semibold', threshold.level === 'ok' ? 'text-green-600' : 'text-red-600')}>
                        {formatNumber(threshold.percent, 1)}%
                    </span>
                </div>
                <div className="mt-2 h-2.5 w-full overflow-hidden rounded-full bg-gray-100">
                    <div className={cn('h-full rounded-full transition-all', bar)} style={{ width: `${pct}%` }} />
                </div>
                {!compact && <p className="mt-2 text-xs text-gray-500">{t('vat.meter_hint')}</p>}
                {!compact && threshold.previous_turnover > 0 && (
                    <p className="mt-1 text-xs text-gray-500">
                        {t('vat.meter_previous', { year: String(threshold.previous_year), amount: formatNumber(threshold.previous_turnover, 0) })}
                    </p>
                )}
            </div>

            {!compact && threshold.unbilled && threshold.unbilled.amount > 0 && (
                <Link href="/bank-statements" className="flex gap-2 rounded-md bg-amber-50 p-3 text-sm text-amber-800 hover:bg-amber-100">
                    <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                    <span>
                        {t('vat.meter_unbilled', { amount: formatNumber(threshold.unbilled.amount, 0), count: String(threshold.unbilled.count), total: formatNumber(threshold.turnover + threshold.unbilled.amount, 0) })}
                    </span>
                </Link>
            )}

            {(threshold.level === 'warning' || threshold.level === 'danger') && (
                <div className="flex gap-2 rounded-md bg-amber-50 p-3 text-sm text-amber-800">
                    <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                    {t('vat.meter_warning')}
                </div>
            )}

            {c && (
                <div className="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                    <div className="flex gap-2 font-semibold">
                        <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                        {c.basis === 'previous_year'
                            ? t('vat.crossed_previous_title', { year: String(threshold.previous_year) })
                            : t('vat.crossed_title', { date: formatDate(c.date) })}
                    </div>
                    <ul className="mt-2 ml-6 list-disc space-y-0.5">
                        {c.basis === 'during_year' && (
                            <li>
                                {c.url ? (
                                    <Link href={c.url} className="underline">
                                        {t('vat.crossed_document', { document: c.document, amount: formatNumber(c.cumulative, 0) })}
                                    </Link>
                                ) : t('vat.crossed_document', { document: c.document, amount: formatNumber(c.cumulative, 0) })}
                            </li>
                        )}
                        <li>{t('vat.liable_from', { date: formatDate(c.liable_from) })}</li>
                        <li>
                            <strong>{t('vat.deadline', { date: formatDate(c.deadline) })}</strong>{' '}
                            ({c.days_left >= 0 ? t('vat.days_left', { days: String(c.days_left) }) : t('vat.days_late', { days: String(-c.days_left) })})
                        </li>
                        <li>{t('vat.invoices_from', { date: formatDate(c.liable_from) })}</li>
                    </ul>
                </div>
            )}

            {threshold.level === 'ok' && !compact && (
                <div className="flex items-center gap-2 text-sm text-green-700">
                    <CheckCircle2 className="h-4 w-4" />
                    {formatNumber(threshold.threshold - threshold.turnover, 0)} ден.
                </div>
            )}
        </div>
    );
}

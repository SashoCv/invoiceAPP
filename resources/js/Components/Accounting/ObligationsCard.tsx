import { Link } from '@inertiajs/react';
import { AlertTriangle, CalendarClock, ChevronRight, Info } from 'lucide-react';
import { cn, formatDate } from '@/lib/utils';
import { useTranslation } from '@/hooks/use-translation';
import VatMeter from '@/Components/Vat/VatMeter';
import type { VatThreshold } from '@/types';

export interface Obligation {
    key: string;
    title: string;
    detail: string | null;
    due: string | null;
    days_left: number | null;
    url: string;
    level: 'info' | 'warning' | 'danger';
}

/** Обврски овој месец — each item links straight to the page where it is done */
export default function ObligationsCard({ obligations, vatThreshold }: { obligations: Obligation[]; vatThreshold?: VatThreshold | null }) {
    const { t } = useTranslation();
    if (obligations.length === 0 && !vatThreshold) {
        return null;
    }

    const tone = {
        info: 'border-gray-200 bg-white text-gray-700',
        warning: 'border-amber-200 bg-amber-50 text-amber-900',
        danger: 'border-red-200 bg-red-50 text-red-900',
    };

    return (
        <div className="grid gap-6 lg:grid-cols-3">
            <div className={cn('min-w-0 rounded-xl border border-gray-200 bg-white p-5', vatThreshold ? 'lg:col-span-2' : 'lg:col-span-3')}>
                <div className="mb-3 flex items-center gap-2">
                    <CalendarClock className="h-5 w-5 text-blue-600" />
                    <h2 className="font-semibold text-gray-900">{t('books.obligations_title')}</h2>
                </div>
                {obligations.length === 0 ? (
                    <p className="text-sm text-gray-500">{t('books.obligations_none')}</p>
                ) : (
                    <div className="space-y-2">
                        {obligations.map((o) => (
                            <Link key={o.key} href={o.url} className={cn('flex items-center gap-3 rounded-lg border px-3 py-2.5 transition hover:shadow-sm', tone[o.level])}>
                                {o.level === 'info' ? <Info className="h-4 w-4 shrink-0 text-blue-500" /> : <AlertTriangle className="h-4 w-4 shrink-0" />}
                                <div className="min-w-0 flex-1">
                                    <div className="text-sm font-medium">{o.title}</div>
                                    {o.detail && <div className="truncate text-xs opacity-75">{o.detail}</div>}
                                </div>
                                {o.due && (
                                    <div className="text-right text-xs whitespace-nowrap">
                                        <div className="font-semibold">{formatDate(o.due)}</div>
                                        {o.days_left !== null && (
                                            <div className="opacity-75">
                                                {o.days_left >= 0
                                                    ? t('vat.days_left', { days: String(o.days_left) })
                                                    : t('vat.days_late', { days: String(-o.days_left) })}
                                            </div>
                                        )}
                                    </div>
                                )}
                                <ChevronRight className="h-4 w-4 shrink-0 opacity-50" />
                            </Link>
                        ))}
                    </div>
                )}
            </div>
            {vatThreshold && (
                <div className="min-w-0 rounded-xl border border-gray-200 bg-white p-5">
                    <h2 className="mb-3 font-semibold text-gray-900">{t('vat.meter_title')}</h2>
                    <VatMeter threshold={vatThreshold} compact />
                    <Link href="/settings/tax" className="mt-3 inline-block text-sm text-blue-600 hover:underline">{t('vat.title')} →</Link>
                </div>
            )}
        </div>
    );
}

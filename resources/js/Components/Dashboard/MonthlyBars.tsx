import { cn, formatNumber } from '@/lib/utils';

export interface BarSeries {
    label: string;
    /** Tailwind background class of the bars and the legend swatch */
    color: string;
}

/** Round the chart's top up to 1 / 2 / 2.5 / 5 × 10ⁿ so the gridlines get readable values */
function niceMax(value: number): number {
    if (value <= 0) return 1;
    const pow = Math.pow(10, Math.floor(Math.log10(value)));
    const step = [1, 2, 2.5, 5, 10].find((s) => s * pow >= value) ?? 10;
    return step * pow;
}

export function BarLegend({ series }: { series: BarSeries[] }) {
    return (
        <div className="flex shrink-0 items-center gap-4 text-xs text-gray-600">
            {series.map((s) => (
                <span key={s.label} className="flex items-center gap-1.5"><span className={cn('h-2.5 w-2.5 rounded-sm', s.color)} />{s.label}</span>
            ))}
        </div>
    );
}

/** Grouped column chart by month with a value axis; scrolls sideways when there are many months */
export default function MonthlyBars({ rows, series, unit, emptyText }: {
    rows: { label: string; values: number[] }[];
    series: BarSeries[];
    unit?: string;
    /** Shown instead of an empty chart when every value is zero */
    emptyText: string;
}) {
    const top = Math.max(0, ...rows.flatMap((r) => r.values));
    if (top <= 0) {
        return <p className="px-5 py-16 text-center text-sm text-gray-400">{emptyText}</p>;
    }
    const max = niceMax(top);
    const decimals = max < 5 ? 1 : 0;
    return (
        <div className="px-5 pb-4 pt-5">
            <div className="flex">
                <div className="flex h-52 w-12 shrink-0 flex-col justify-between pr-2 text-right text-[11px] tabular-nums text-gray-400">
                    {[1, 0.75, 0.5, 0.25, 0].map((f) => <span key={f} className="-translate-y-1.5 leading-none">{formatNumber(max * f, decimals)}</span>)}
                </div>
                <div className="min-w-0 flex-1 overflow-x-auto">
                    <div className="relative" style={{ minWidth: `${rows.length * 44}px` }}>
                        <div className="pointer-events-none absolute inset-x-0 top-0 flex h-52 flex-col justify-between">
                            {[0, 1, 2, 3, 4].map((i) => <div key={i} className={cn('border-t', i === 4 ? 'border-gray-300' : 'border-dashed border-gray-100')} />)}
                        </div>
                        <div className="relative flex h-52 items-end">
                            {rows.map((r) => (
                                <div key={r.label} className="group flex h-full flex-1 items-end justify-center gap-1 px-1"
                                    title={[r.label, ...series.map((s, i) => `${s.label}: ${formatNumber(r.values[i] ?? 0, 0)}${unit ? ` ${unit}` : ''}`)].join('\n')}>
                                    {series.map((s, i) => (
                                        <div key={s.label} className={cn('w-full max-w-[14px] rounded-t-sm transition-opacity group-hover:opacity-80', s.color)}
                                            style={{ height: `${((r.values[i] ?? 0) / max) * 100}%` }} />
                                    ))}
                                </div>
                            ))}
                        </div>
                        <div className="mt-2 flex">
                            {rows.map((r) => (
                                <span key={r.label} className="flex-1 truncate px-0.5 text-center text-[11px] text-gray-500">{r.label.split(' ')[0]}</span>
                            ))}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}

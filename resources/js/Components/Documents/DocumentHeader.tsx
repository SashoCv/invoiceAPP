import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';

/** Back link, document number with an optional type chip, a subtitle line and the actions */
export default function DocumentHeader({ backHref, backLabel, title, chip, subtitle, actions }: {
    backHref: string;
    backLabel: string;
    title: string;
    chip?: string | null;
    subtitle?: ReactNode;
    actions?: ReactNode;
}) {
    return (
        <div>
            <Link href={backHref} className="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-800">
                <ArrowLeft className="h-4 w-4" />{backLabel}
            </Link>
            <div className="mt-3 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div className="min-w-0">
                    <h1 className="flex flex-wrap items-center gap-2 text-2xl font-semibold tracking-tight text-gray-900">
                        {title}
                        {chip && <span className="rounded border border-gray-200 px-1.5 py-0.5 text-xs font-medium text-gray-600">{chip}</span>}
                    </h1>
                    {subtitle && <p className="mt-1 text-sm text-gray-500">{subtitle}</p>}
                </div>
                {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
            </div>
        </div>
    );
}

/** Label / value pairs of a document, laid out in columns */
export function DetailList({ items }: { items: { label: string; value: ReactNode; wide?: boolean }[] }) {
    const shown = items.filter((i) => i.value !== null && i.value !== undefined && i.value !== '');
    return (
        <dl className="grid grid-cols-1 gap-x-8 gap-y-4 px-5 py-4 sm:grid-cols-2 lg:grid-cols-4">
            {shown.map((i) => (
                <div key={i.label} className={i.wide ? 'sm:col-span-2 lg:col-span-4' : undefined}>
                    <dt className="text-xs text-gray-500">{i.label}</dt>
                    <dd className="mt-0.5 text-sm text-gray-900">{i.value}</dd>
                </div>
            ))}
        </dl>
    );
}

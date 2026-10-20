import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

interface StatCardProps {
    label: string;
    /** Already formatted value */
    value: string;
    unit?: string;
    note?: string;
    /** 'alert' for amounts that need action (overdue) — red only when there is something */
    tone?: 'alert';
    onClick?: () => void;
    children?: ReactNode;
}

/** White summary card used above lists (invoices, partners …) */
export default function StatCard({ label, value, unit, note, tone, onClick, children }: StatCardProps) {
    const Tag = onClick ? 'button' : 'div';
    return (
        <Tag
            type={onClick ? 'button' : undefined}
            onClick={onClick}
            className={cn(
                'flex flex-col rounded-xl border bg-white p-4 text-left shadow-sm transition-colors sm:p-5',
                tone === 'alert' ? 'border-red-200' : 'border-gray-200',
                onClick && 'hover:border-gray-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500',
            )}
        >
            <span className={cn('text-sm', tone === 'alert' ? 'text-red-700' : 'text-gray-600')}>{label}</span>
            <span className={cn('mt-2 text-xl font-semibold tabular-nums tracking-tight sm:text-2xl', tone === 'alert' ? 'text-red-600' : 'text-gray-900')}>
                {value}
                {unit && <span className="ml-1 text-sm font-normal text-gray-400">{unit}</span>}
            </span>
            {note && <span className="mt-0.5 text-xs text-gray-500">{note}</span>}
            {children}
        </Tag>
    );
}

import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** White section with a small header (title, optional subtitle and action on the right) */
export default function Panel({ title, subtitle, action, children, className }: {
    title: string;
    subtitle?: string;
    action?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section className={cn('min-w-0 rounded-xl border border-gray-200 bg-white shadow-sm', className)}>
            <header className="flex items-start justify-between gap-3 border-b border-gray-100 px-5 py-4">
                <div className="min-w-0">
                    <h2 className="text-sm font-semibold text-gray-900">{title}</h2>
                    {subtitle && <p className="mt-0.5 text-xs text-gray-500">{subtitle}</p>}
                </div>
                {action}
            </header>
            {children}
        </section>
    );
}

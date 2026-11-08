import { useEffect, useState } from 'react';
import { CalendarDays, Search, X } from 'lucide-react';
import { Input } from '@/Components/ui/input';
import { Button } from '@/Components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { DateInput } from '@/Components/ui/date-input';

/** Grey strip under the tabs holding the search and filters */
export function ListToolbar({ children }: { children: React.ReactNode }) {
    return <div className="flex flex-wrap items-center gap-2 border-b border-gray-100 bg-gray-50/60 px-4 py-3">{children}</div>;
}

/** Search box that applies after a short pause while typing */
export function SearchBox({ value, onSearch, placeholder, className = 'sm:w-72' }: { value?: string; onSearch: (v: string) => void; placeholder: string; className?: string }) {
    const [text, setText] = useState(value || '');
    useEffect(() => {
        if (text === (value || '')) return;
        const id = setTimeout(() => onSearch(text), 400);
        return () => clearTimeout(id);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [text]);
    return (
        <div className={`relative w-full sm:shrink-0 ${className}`}>
            <Search className="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-gray-400" />
            <Input value={text} onChange={(e) => setText(e.target.value)} placeholder={placeholder} className="h-9 bg-white pl-9" />
        </div>
    );
}

const dateInput = 'h-[34px] min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-gray-700 focus:outline-none focus:ring-0 sm:w-[128px] sm:flex-none';

/** From – to date pair in one field (Y-m-d) */
export function DateRange({ from, to, onChange }: { from?: string; to?: string; onChange: (from: string | undefined, to: string | undefined) => void }) {
    const { t } = useTranslation();
    return (
        <div className="flex w-full items-center gap-1.5 rounded-md border border-input bg-white px-2 sm:w-auto sm:shrink-0">
            <CalendarDays className="h-4 w-4 shrink-0 text-gray-400" />
            <DateInput wrapperClassName="w-40"  value={from || ''} max={to || undefined} onChange={(e) => onChange(e.target.value || undefined, to)} aria-label={t('general.date_from')} className={dateInput} />
            <span className="text-gray-300">–</span>
            <DateInput wrapperClassName="w-40"  value={to || ''} min={from || undefined} onChange={(e) => onChange(from, e.target.value || undefined)} aria-label={t('general.date_to')} className={dateInput} />
        </div>
    );
}

export function ClearFilters({ onClear }: { onClear: () => void }) {
    const { t } = useTranslation();
    return (
        <Button type="button" variant="ghost" size="sm" className="h-9 text-gray-500" onClick={onClear}>
            <X className="mr-1 h-4 w-4" />{t('general.clear_filters')}
        </Button>
    );
}

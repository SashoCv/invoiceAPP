import * as React from 'react';
import { createPortal } from 'react-dom';
import { Check, ChevronDown, Plus, Search } from 'lucide-react';
import { cn } from '@/lib/utils';

export interface ComboboxOption {
    value: string;
    label: string;
    /** Сив текст десно (цена, ЕДБ, залиха…) */
    hint?: string;
    /** Дополнителни зборови по кои се пребарува (шифра, ЕДБ, SKU) */
    keywords?: string;
}

interface ComboboxProps {
    value: string;
    onChange: (value: string) => void;
    options: ComboboxOption[];
    placeholder?: string;
    searchPlaceholder?: string;
    emptyText?: string;
    /** Акција на дното на листата, на пр. „+ Нов клиент“ */
    createLabel?: string;
    onCreate?: (query: string) => void;
    error?: string;
    disabled?: boolean;
    id?: string;
    className?: string;
    'aria-label'?: string;
}

const normalize = (s: string) =>
    s
        .toLocaleLowerCase('mk')
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '');

/**
 * Паѓачко мени со пребарување (по име, шифра, ЕДБ). Тастатура: ↑ ↓ Enter Esc.
 * Листата се прикажува во portal, за да не се сече во картички со overflow.
 */
export function Combobox({
    value,
    onChange,
    options,
    placeholder = 'Изберете…',
    searchPlaceholder = 'Пребарај…',
    emptyText = 'Нема резултати',
    createLabel,
    onCreate,
    error,
    disabled,
    id,
    className,
    ...aria
}: ComboboxProps) {
    const [open, setOpen] = React.useState(false);
    const [query, setQuery] = React.useState('');
    const [active, setActive] = React.useState(0);
    const [rect, setRect] = React.useState<DOMRect | null>(null);
    const triggerRef = React.useRef<HTMLButtonElement>(null);
    const panelRef = React.useRef<HTMLDivElement>(null);
    const inputRef = React.useRef<HTMLInputElement>(null);
    const listId = React.useId();

    const selected = options.find((o) => o.value === value);

    const filtered = React.useMemo(() => {
        const q = normalize(query.trim());
        if (!q) return options.slice(0, 200);
        const words = q.split(/\s+/);
        return options
            .filter((o) => {
                const hay = normalize(`${o.label} ${o.keywords ?? ''} ${o.hint ?? ''}`);
                return words.every((w) => hay.includes(w));
            })
            .slice(0, 200);
    }, [options, query]);

    const place = React.useCallback(() => {
        if (triggerRef.current) setRect(triggerRef.current.getBoundingClientRect());
    }, []);

    const openPanel = () => {
        if (disabled) return;
        place();
        setQuery('');
        setActive(Math.max(0, options.findIndex((o) => o.value === value)));
        setOpen(true);
    };

    const close = (focusTrigger = true) => {
        setOpen(false);
        if (focusTrigger) triggerRef.current?.focus();
    };

    const choose = (v: string) => {
        onChange(v);
        close();
    };

    React.useEffect(() => {
        if (!open) return;
        inputRef.current?.focus();
        const onDoc = (e: MouseEvent) => {
            const t = e.target as Node;
            if (!panelRef.current?.contains(t) && !triggerRef.current?.contains(t)) close(false);
        };
        const onScroll = () => place();
        document.addEventListener('mousedown', onDoc);
        window.addEventListener('resize', onScroll);
        window.addEventListener('scroll', onScroll, true);
        return () => {
            document.removeEventListener('mousedown', onDoc);
            window.removeEventListener('resize', onScroll);
            window.removeEventListener('scroll', onScroll, true);
        };
    }, [open, place]);

    React.useEffect(() => setActive(0), [query]);

    const onKeyDown = (e: React.KeyboardEvent) => {
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setActive((a) => Math.min(a + 1, filtered.length - 1));
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            setActive((a) => Math.max(a - 1, 0));
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (filtered[active]) choose(filtered[active].value);
            else if (onCreate) {
                onCreate(query);
                close(false);
            }
        } else if (e.key === 'Escape') {
            e.preventDefault();
            close();
        } else if (e.key === 'Tab') {
            close(false);
        }
    };

    // Панелот оди над полето ако нема место долу
    const below = rect ? window.innerHeight - rect.bottom > 320 || rect.top < 320 : true;

    return (
        <div className={cn('w-full', className)}>
            <button
                ref={triggerRef}
                id={id}
                type="button"
                role="combobox"
                aria-expanded={open}
                aria-controls={listId}
                aria-invalid={error ? true : undefined}
                aria-label={aria['aria-label']}
                disabled={disabled}
                onClick={() => (open ? close(false) : openPanel())}
                onKeyDown={(e) => {
                    if (!open && (e.key === 'ArrowDown' || e.key === 'Enter' || e.key === ' ')) {
                        e.preventDefault();
                        openPanel();
                    }
                }}
                className={cn(
                    'flex h-10 w-full items-center justify-between gap-2 rounded-md border border-input bg-background px-3 py-2 text-left text-sm ring-offset-background focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50',
                    error && 'border-destructive focus:ring-destructive',
                )}
            >
                <span className={cn('min-w-0 flex-1 truncate', !selected && 'text-muted-foreground')}>
                    {selected ? selected.label : placeholder}
                </span>
                {selected?.hint && <span className="shrink-0 text-xs tabular-nums text-gray-400">{selected.hint}</span>}
                <ChevronDown className="h-4 w-4 shrink-0 opacity-50" />
            </button>
            {error && <p className="mt-1 text-sm text-destructive">{error}</p>}

            {open && rect &&
                createPortal(
                    <div
                        ref={panelRef}
                        className="fixed z-[60] overflow-hidden rounded-md border border-gray-200 bg-white shadow-lg"
                        style={{
                            left: rect.left,
                            width: Math.max(rect.width, 280),
                            ...(below ? { top: rect.bottom + 4 } : { bottom: window.innerHeight - rect.top + 4 }),
                        }}
                        onKeyDown={onKeyDown}
                    >
                        <div className="flex items-center gap-2 border-b border-gray-100 px-3">
                            <Search className="h-4 w-4 text-gray-400" />
                            <input
                                ref={inputRef}
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                placeholder={searchPlaceholder}
                                className="h-10 w-full bg-transparent text-sm outline-none placeholder:text-gray-400"
                                aria-controls={listId}
                                aria-activedescendant={filtered[active] ? `${listId}-${active}` : undefined}
                            />
                        </div>
                        <ul id={listId} role="listbox" className="max-h-64 overflow-y-auto py-1">
                            {filtered.length === 0 && <li className="px-3 py-2 text-sm text-gray-500">{emptyText}</li>}
                            {filtered.map((o, i) => (
                                <li
                                    key={o.value}
                                    id={`${listId}-${i}`}
                                    role="option"
                                    aria-selected={o.value === value}
                                    onMouseEnter={() => setActive(i)}
                                    onMouseDown={(e) => {
                                        e.preventDefault();
                                        choose(o.value);
                                    }}
                                    className={cn(
                                        'flex cursor-pointer items-center gap-2 px-3 py-2 text-sm',
                                        i === active ? 'bg-blue-50 text-blue-900' : 'text-gray-800',
                                    )}
                                >
                                    <Check className={cn('h-4 w-4 shrink-0', o.value === value ? 'opacity-100' : 'opacity-0')} />
                                    <span className="min-w-0 flex-1 truncate">{o.label}</span>
                                    {o.hint && <span className="shrink-0 text-xs tabular-nums text-gray-400">{o.hint}</span>}
                                </li>
                            ))}
                        </ul>
                        {onCreate && createLabel && (
                            <button
                                type="button"
                                onMouseDown={(e) => {
                                    e.preventDefault();
                                    onCreate(query);
                                    close(false);
                                }}
                                className="flex w-full items-center gap-2 border-t border-gray-100 px-3 py-2.5 text-left text-sm font-medium text-blue-600 hover:bg-blue-50"
                            >
                                <Plus className="h-4 w-4" />
                                {createLabel}
                            </button>
                        )}
                    </div>,
                    document.body,
                )}
        </div>
    );
}

import * as React from 'react';
import { CalendarDays } from 'lucide-react';
import { cn } from '@/lib/utils';

/**
 * Поле за датум во македонски формат дд.мм.гггг, независно од јазикот на прелистувачот.
 *
 * Вредноста кон формата останува ISO (гггг-мм-дд), исто како кај <input type="date">,
 * па DateInput е директна замена: value / onChange(e) со e.target.value во ISO.
 * Календарот се отвора со иконата (природниот избирач на прелистувачот).
 */
export interface DateInputProps extends Omit<React.InputHTMLAttributes<HTMLInputElement>, 'type' | 'value' | 'onChange'> {
    value?: string | null;
    onChange?: (e: { target: { value: string; name?: string } }) => void;
    error?: string;
    /** Класи за обвивката (стандардно цела ширина) — на пр. w-40 во филтри. */
    wrapperClassName?: string;
}

const isoToDisplay = (iso?: string | null): string => {
    if (!iso) return '';
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso);
    return m ? `${m[3]}.${m[2]}.${m[1]}` : '';
};

/** „8.11.2026“, „08.11.26“, „08112026“ → ISO; null ако не е валиден датум */
export const parseDisplayDate = (text: string): string | null => {
    const t = text.trim();
    if (!t) return '';
    let d: number, m: number, y: number;
    const parts = t.split(/[.\-/\s]+/).filter(Boolean);
    if (parts.length === 3) {
        [d, m, y] = parts.map((p) => parseInt(p, 10));
    } else if (/^\d{8}$/.test(t)) {
        d = +t.slice(0, 2); m = +t.slice(2, 4); y = +t.slice(4);
    } else if (/^\d{6}$/.test(t)) {
        d = +t.slice(0, 2); m = +t.slice(2, 4); y = +t.slice(4);
    } else {
        return null;
    }
    if (y < 100) y += 2000;
    const date = new Date(Date.UTC(y, m - 1, d));
    if (date.getUTCFullYear() !== y || date.getUTCMonth() !== m - 1 || date.getUTCDate() !== d) return null;
    return `${y}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
};

const DateInput = React.forwardRef<HTMLInputElement, DateInputProps>(
    ({ className, wrapperClassName, value, onChange, error, id, name, disabled, min, max, placeholder, ...props }, ref) => {
        const [text, setText] = React.useState(isoToDisplay(value));
        const [invalid, setInvalid] = React.useState(false);
        const pickerRef = React.useRef<HTMLInputElement>(null);
        const autoId = React.useId();
        const errorId = `${id ?? autoId}-error`;

        // Надворешна промена на вредноста (на пр. reset) → освежи го текстот
        React.useEffect(() => {
            setText(isoToDisplay(value));
            setInvalid(false);
        }, [value]);

        const emit = (iso: string) => onChange?.({ target: { value: iso, name } });

        const commit = (raw: string) => {
            const iso = parseDisplayDate(raw);
            if (iso === null) {
                setInvalid(true);
                return;
            }
            setInvalid(false);
            setText(isoToDisplay(iso));
            if (iso !== (value ?? '')) emit(iso);
        };

        const openPicker = () => {
            const el = pickerRef.current;
            if (!el || disabled) return;
            try {
                el.showPicker();
            } catch {
                el.focus();
            }
        };

        const message = error ?? (invalid ? 'Внесете датум како дд.мм.гггг' : undefined);

        return (
            <div className={cn('w-full', wrapperClassName)}>
                <div className="relative">
                    <input
                        ref={ref}
                        id={id}
                        name={name}
                        type="text"
                        inputMode="numeric"
                        autoComplete="off"
                        placeholder={placeholder ?? 'дд.мм.гггг'}
                        disabled={disabled}
                        value={text}
                        onChange={(e) => setText(e.target.value)}
                        onBlur={(e) => commit(e.target.value)}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                commit((e.target as HTMLInputElement).value);
                            }
                        }}
                        aria-invalid={message ? true : undefined}
                        aria-describedby={message ? errorId : undefined}
                        className={cn(
                            'flex h-10 w-full rounded-md border border-input bg-background py-2 pl-3 pr-10 text-sm tabular-nums ring-offset-background placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50',
                            message && 'border-destructive focus-visible:ring-destructive',
                            className,
                            'pr-9', // место за иконата на календарот, и кога className менува padding
                        )}
                        {...props}
                    />
                    <button
                        type="button"
                        tabIndex={-1}
                        onClick={openPicker}
                        disabled={disabled}
                        aria-label="Отвори календар"
                        className="absolute inset-y-0 right-0 flex w-10 items-center justify-center text-gray-400 hover:text-gray-600 disabled:opacity-50"
                    >
                        <CalendarDays className="h-4 w-4" />
                    </button>
                    {/* Скриен природен избирач — само за календарот */}
                    <input
                        ref={pickerRef}
                        type="date"
                        tabIndex={-1}
                        aria-hidden="true"
                        className="pointer-events-none absolute bottom-0 right-0 h-0 w-0 opacity-0"
                        value={value ?? ''}
                        min={min as string | undefined}
                        max={max as string | undefined}
                        onChange={(e) => emit(e.target.value)}
                    />
                </div>
                {message && (
                    <p id={errorId} className="mt-1 text-sm text-destructive">
                        {message}
                    </p>
                )}
            </div>
        );
    },
);
DateInput.displayName = 'DateInput';

export { DateInput };

import { cn } from '@/lib/utils';

export interface ListTab {
    value: string;
    label: string;
    count?: number;
    /** Count shown in red when above zero (overdue …) */
    alert?: boolean;
}

/** Underlined tabs with counts at the top of a list card */
export default function ListTabs({ tabs, active, onChange, end }: { tabs: ListTab[]; active: string; onChange: (value: string) => void; end?: React.ReactNode }) {
    return (
        <div className="flex items-center gap-1 overflow-x-auto border-b border-gray-100 px-3 pt-2">
            {tabs.map((tab) => {
                const isActive = active === tab.value;
                return (
                    <button key={tab.value || 'all'} type="button" onClick={() => onChange(tab.value)}
                        className={cn('-mb-px flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-2.5 text-sm transition-colors',
                            isActive ? 'border-blue-600 font-medium text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-800')}>
                        {tab.label}
                        {tab.count !== undefined && (
                            <span className={cn('rounded-full px-1.5 text-xs tabular-nums',
                                tab.alert && tab.count > 0 ? 'bg-red-50 text-red-700' : isActive ? 'bg-gray-900 text-white' : 'bg-gray-100 text-gray-600')}>{tab.count}</span>
                        )}
                    </button>
                );
            })}
            {end && <div className="ml-auto flex shrink-0 items-center">{end}</div>}
        </div>
    );
}

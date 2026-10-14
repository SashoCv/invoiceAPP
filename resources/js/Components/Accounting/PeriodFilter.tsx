import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { useTranslation } from '@/hooks/use-translation';

/** Од–до филтер за деловните книги; extra params are kept */
export default function PeriodFilter({ url, from, to, extra = {} }: { url: string; from: string; to: string; extra?: Record<string, string | number | null | undefined> }) {
    const { t } = useTranslation();
    const [f, setF] = useState(from);
    const [tt, setT] = useState(to);
    const year = new Date().getFullYear();
    const apply = (a: string, b: string) =>
        router.get(url, Object.fromEntries(Object.entries({ ...extra, from: a, to: b }).filter(([, v]) => v !== null && v !== undefined && v !== '')), { preserveState: true });

    return (
        <div className="flex flex-wrap items-end gap-2">
            <div>
                <Label className="text-xs">{t('books.from')}</Label>
                <Input type="date" className="h-8 w-40" value={f} onChange={(e) => setF(e.target.value)} />
            </div>
            <div>
                <Label className="text-xs">{t('books.to')}</Label>
                <Input type="date" className="h-8 w-40" value={tt} onChange={(e) => setT(e.target.value)} />
            </div>
            <Button size="sm" onClick={() => apply(f, tt)}>{t('books.show')}</Button>
            <Button size="sm" variant="ghost" onClick={() => apply(`${year}-01-01`, `${year}-12-31`)}>{year}</Button>
            <Button size="sm" variant="ghost" onClick={() => apply(`${year - 1}-01-01`, `${year - 1}-12-31`)}>{year - 1}</Button>
        </div>
    );
}

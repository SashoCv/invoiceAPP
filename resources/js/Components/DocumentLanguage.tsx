import { useEffect, useRef } from 'react';
import { Card, CardContent } from '@/Components/ui/card';
import { Label } from '@/Components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import { Globe } from 'lucide-react';

interface Props {
    clients: { id: number; is_foreign?: boolean }[];
    clientId: string;
    value: string;
    onChange: (language: string) => void;
}

/** Јазик на профактура / понуда кон странски купувач (англиски или двојазично МК / EN) */
export default function DocumentLanguage({ clients, clientId, value, onChange }: Props) {
    const { t } = useTranslation();
    const foreign = !!clients.find((c) => String(c.id) === clientId)?.is_foreign;
    // При избор на друг (странски) купувач: англиски документ; домашен — македонски
    const previous = useRef(clientId);
    useEffect(() => {
        if (previous.current === clientId) return;
        previous.current = clientId;
        onChange(foreign ? (value === 'mk' ? 'en' : value) : 'mk');
    }, [clientId]);
    if (!foreign) {
        return null;
    }

    return (
        <Card className="mb-6 border-indigo-200 bg-indigo-50/40">
            <CardContent className="flex flex-wrap items-end gap-4 pt-6">
                <div className="flex items-center gap-2 text-sm font-medium text-indigo-900"><Globe className="h-4 w-4" />{t('documents.foreign_buyer')}</div>
                <div>
                    <Label className="text-xs">{t('documents.language')}</Label>
                    <select className="mt-1 h-9 rounded-md border border-gray-200 bg-white px-2 text-sm" value={value} onChange={(e) => onChange(e.target.value)}>
                        <option value="en">{t('documents.language_en')}</option>
                        <option value="mk_en">{t('documents.language_mk_en')}</option>
                        <option value="mk">{t('documents.language_mk')}</option>
                    </select>
                </div>
            </CardContent>
        </Card>
    );
}

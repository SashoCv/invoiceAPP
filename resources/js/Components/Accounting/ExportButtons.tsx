import { FileDown, FileSpreadsheet } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { useTranslation } from '@/hooks/use-translation';

/** Извоз на деловна книга (дневник, картица, бруто-биланс) во Excel и PDF за истиот период и филтер */
export default function ExportButtons({ report, params }: { report: 'journal' | 'ledger' | 'trial-balance'; params: Record<string, string | number | null | undefined> }) {
    const { t } = useTranslation();
    const qs = (format: string) =>
        new URLSearchParams(
            Object.entries({ ...params, format }).filter(([, v]) => v !== null && v !== undefined && v !== '').map(([k, v]) => [k, String(v)]),
        ).toString();

    return (
        <div className="flex gap-1.5">
            <Button variant="outline" size="sm" asChild>
                <a href={`/accounting/books-export/${report}?${qs('xlsx')}`}><FileSpreadsheet className="mr-1.5 h-4 w-4" />{t('books.export_excel')}</a>
            </Button>
            <Button variant="outline" size="sm" asChild>
                <a href={`/accounting/books-export/${report}?${qs('pdf')}`}><FileDown className="mr-1.5 h-4 w-4" />{t('books.export_pdf')}</a>
            </Button>
        </div>
    );
}

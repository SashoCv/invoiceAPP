import { Head } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Card, CardContent } from '@/Components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { Hammer } from 'lucide-react';

export default function Soon({ section }: { section: string }) {
    const { t } = useTranslation();
    const title = t(`books.nav_${section.replace(/-/g, '_')}`);

    return (
        <AppLayout>
            <Head title={title} />
            <h1 className="mb-6 text-2xl font-bold text-gray-900">{title}</h1>
            <Card>
                <CardContent className="flex flex-col items-center gap-3 py-16 text-center">
                    <Hammer className="h-10 w-10 text-gray-300" />
                    <div className="font-semibold text-gray-900">{t('books.soon_title')}</div>
                    <p className="max-w-md text-sm text-gray-500">{t('books.soon_text')}</p>
                </CardContent>
            </Card>
        </AppLayout>
    );
}

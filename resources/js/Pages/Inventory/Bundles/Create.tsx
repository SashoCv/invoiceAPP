import { Head } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import BundleForm from '@/Components/Inventory/BundleForm';
import { useTranslation } from '@/hooks/use-translation';
import type { Article } from '@/types';

export default function CreateBundle({ articles }: { articles: Article[] }) {
    const { t } = useTranslation();

    return (
        <AppLayout>
            <Head title={t('inventory.create_bundle')} />
                <BundleForm
                    title={t('inventory.create_bundle')}
                    submitLabel={t('inventory.save_bundle')}
                    action="/bundles"
                    method="post"
                    initial={{ name: '', sku: '', code: '', description: '', price: '', tax_rate: 18, items: [{ article_id: '', quantity: 1 }] }}
                    articles={articles}
                />
        </AppLayout>
    );
}

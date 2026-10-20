import { Head } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import BundleForm from '@/Components/Inventory/BundleForm';
import { useTranslation } from '@/hooks/use-translation';
import type { Article, Bundle } from '@/types';

export default function EditBundle({ bundle, articles }: { bundle: Bundle; articles: Article[] }) {
    const { t } = useTranslation();
    const items = (bundle.bundle_items || []).map((bi) => ({ article_id: String(bi.article_id), quantity: Number(bi.quantity) }));

    return (
        <AppLayout>
            <Head title={t('inventory.edit_bundle')} />
                <BundleForm
                    title={`${t('inventory.edit_bundle')}: ${bundle.name}`}
                    submitLabel={t('inventory.update_bundle')}
                    action={`/bundles/${bundle.id}`}
                    method="put"
                    initial={{
                        name: bundle.name,
                        sku: bundle.sku || '',
                        code: bundle.code || '',
                        description: bundle.description || '',
                        price: Number(bundle.price),
                        tax_rate: Number(bundle.tax_rate),
                        is_active: bundle.is_active,
                        items: items.length ? items : [{ article_id: '', quantity: 1 }],
                    }}
                    articles={articles}
                />
        </AppLayout>
    );
}

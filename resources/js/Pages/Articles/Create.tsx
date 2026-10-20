import { Head } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import ArticleForm from '@/Components/Inventory/ArticleForm';
import { useTranslation } from '@/hooks/use-translation';

export default function CreateArticle() {
    const { t } = useTranslation();

    return (
        <AppLayout>
            <Head title={t('articles.create_title')} />
                <ArticleForm
                    title={t('articles.create_title')}
                    submitLabel={t('articles.save')}
                    action="/articles"
                    method="post"
                    initial={{ name: '', type: 'product', sku: '', code: '', description: '', unit: 'kom', price: '', tax_rate: 18 }}
                />
        </AppLayout>
    );
}

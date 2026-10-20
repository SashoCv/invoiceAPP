import { Head } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import ArticleForm from '@/Components/Inventory/ArticleForm';
import { useTranslation } from '@/hooks/use-translation';
import type { Article } from '@/types';

export default function EditArticle({ article }: { article: Article }) {
    const { t } = useTranslation();

    return (
        <AppLayout>
            <Head title={`${t('articles.edit_title')} - ${article.name}`} />
                <ArticleForm
                    title={`${t('articles.edit_title')}: ${article.name}`}
                    submitLabel={t('articles.update_article')}
                    action={`/articles/${article.id}`}
                    method="put"
                    initial={{
                        name: article.name,
                        type: article.type || 'product',
                        sku: article.sku || '',
                        code: article.code || '',
                        description: article.description || '',
                        unit: article.unit,
                        price: Number(article.price),
                        tax_rate: Number(article.tax_rate),
                        is_active: article.is_active,
                    }}
                />
        </AppLayout>
    );
}

import { Head } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import IssueForm, { type ClientOption } from '@/Components/Inventory/IssueForm';
import type { ArticleOption } from '@/Components/Inventory/ReceiptForm';
import { useTranslation } from '@/hooks/use-translation';

interface Props {
    articles: ArticleOption[];
    clients: ClientOption[];
}

export default function CreateGoodsIssue({ articles, clients }: Props) {
    const { t } = useTranslation();

    return (
        <AppLayout>
            <Head title={t('inventory.create_goods_issue')} />
            <IssueForm
                title={t('inventory.new_goods_issue')}
                subtitle={t('inventory.create_goods_issue_subtitle')}
                backHref="/goods-issues"
                backLabel={t('inventory.back_to_issues')}
                submitLabel={t('inventory.save_issue')}
                action="/goods-issues"
                method="post"
                initial={{ date: new Date().toISOString().split('T')[0], notes: '', client_id: '' }}
                articles={articles}
                clients={clients}
            />
        </AppLayout>
    );
}

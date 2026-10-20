import { Head } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import IssueForm, { type ClientOption } from '@/Components/Inventory/IssueForm';
import type { ArticleOption } from '@/Components/Inventory/ReceiptForm';
import { useTranslation } from '@/hooks/use-translation';

interface Movement {
    id: number;
    quantity: number;
    quantity_before: number;
    quantity_after: number;
    article_id: number;
    article: { id: number; name: string; unit: string } | null;
}

interface GoodsIssue {
    id: number;
    issue_number: string;
    date: string;
    notes: string | null;
    client_id: number | null;
}

interface Props {
    issue: GoodsIssue;
    articles: ArticleOption[];
    clients: ClientOption[];
    movements: Movement[];
}

export default function EditGoodsIssue({ issue, articles, clients, movements }: Props) {
    const { t } = useTranslation();

    return (
        <AppLayout>
            <Head title={`${t('inventory.edit_goods_issue')} ${issue.issue_number}`} />
            <IssueForm
                title={`${t('inventory.edit_goods_issue')} ${issue.issue_number}`}
                subtitle={t('inventory.create_goods_issue_subtitle')}
                backHref={`/goods-issues/${issue.id}`}
                backLabel={t('inventory.back_to_issue')}
                submitLabel={t('inventory.update_issue')}
                action={`/goods-issues/${issue.id}`}
                method="put"
                editing
                initial={{ date: String(issue.date).slice(0, 10), notes: issue.notes || '', client_id: issue.client_id ? String(issue.client_id) : '' }}
                initialLines={movements.map((m) => ({ article_id: String(m.article_id), quantity: String(Math.trunc(Math.abs(Number(m.quantity)))) }))}
                articles={articles}
                clients={clients}
            />
        </AppLayout>
    );
}

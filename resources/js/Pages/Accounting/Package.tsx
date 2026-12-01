import { Head } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Card, CardContent } from '@/Components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { BookOpen, Boxes, CheckCircle2, Lock } from 'lucide-react';

/** Опис на пакет „Бизнис“ или „Сметководство“ — тука води заклучената ставка во менито */
export default function Package({ pkg = 'accounting', features, active }: { pkg?: 'business' | 'accounting'; features: string[]; active: boolean }) {
    const { t } = useTranslation();
    const k = pkg === 'business' ? 'books.business_package' : 'books.package';
    const Icon = pkg === 'business' ? Boxes : BookOpen;

    return (
        <AppLayout>
            <Head title={t(`${k}_title`)} />
            <div className="mx-auto max-w-3xl">
                <div className="mb-6 flex items-center gap-3">
                    <div className="rounded-xl bg-blue-50 p-3 text-blue-600"><Icon className="h-6 w-6" /></div>
                    <div>
                        <h1 className="text-2xl font-bold text-gray-900">{t(`${k}_title`)}</h1>
                        <p className="text-sm text-gray-500">{t(`${k}_subtitle`)}</p>
                    </div>
                </div>
                <Card>
                    <CardContent className="space-y-3 pt-6">
                        {features.map((f) => (
                            <div key={f} className="flex gap-2 text-sm text-gray-700">
                                <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-green-600" />
                                {f}
                            </div>
                        ))}
                        <div className="mt-4 flex items-center gap-2 rounded-lg bg-gray-50 p-3 text-sm font-medium text-gray-700">
                            {active ? <CheckCircle2 className="h-4 w-4 text-green-600" /> : <Lock className="h-4 w-4" />}
                            {active ? t(`${k}_active`) : t(`${k}_cta`)}
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

import { Link } from '@inertiajs/react';
import { CheckCircle2, Circle, ArrowRight } from 'lucide-react';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';

export interface OnboardingStep {
    key: 'company' | 'bank' | 'client' | 'article' | 'invoice';
    done: boolean;
    href: string;
}

/**
 * „Прв чекор“ на контролната табла за нов корисник: што треба да се внесе пред првата фактура.
 * Се крие сама кога сите чекори се завршени.
 */
export default function OnboardingCard({ steps }: { steps: OnboardingStep[] }) {
    const { t } = useTranslation();
    const done = steps.filter((s) => s.done).length;
    const next = steps.find((s) => !s.done);

    return (
        <section className="rounded-xl border border-blue-100 bg-white p-5 shadow-sm">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="text-base font-semibold text-gray-900">{t('dashboard.onboarding_title')}</h2>
                    <p className="mt-0.5 text-sm text-gray-500">{t('dashboard.onboarding_subtitle', { done, total: steps.length })}</p>
                </div>
                {next && (
                    <Link href={next.href} className="inline-flex items-center gap-1.5 rounded-md bg-blue-600 px-3 py-2 text-sm font-medium text-white hover:bg-blue-700">
                        {t(`dashboard.onboarding_${next.key}_cta`)}
                        <ArrowRight className="h-4 w-4" />
                    </Link>
                )}
            </div>
            <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-gray-100" aria-hidden>
                <div className="h-full rounded-full bg-blue-600 transition-all" style={{ width: `${(done / steps.length) * 100}%` }} />
            </div>
            <ol className="mt-4 grid gap-2 sm:grid-cols-5">
                {steps.map((s, i) => (
                    <li key={s.key}>
                        <Link
                            href={s.href}
                            className={cn(
                                'flex h-full items-start gap-2 rounded-lg border px-3 py-2.5 text-sm transition-colors',
                                s.done ? 'border-gray-100 bg-gray-50 text-gray-500' : 'border-gray-200 text-gray-800 hover:border-blue-200 hover:bg-blue-50/50',
                            )}
                        >
                            {s.done ? <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" /> : <Circle className="mt-0.5 h-4 w-4 shrink-0 text-gray-300" />}
                            <span>
                                <span className="mr-1 text-gray-400">{i + 1}.</span>
                                {t(`dashboard.onboarding_${s.key}`)}
                            </span>
                        </Link>
                    </li>
                ))}
            </ol>
        </section>
    );
}

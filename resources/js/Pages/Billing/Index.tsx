import { useState } from 'react';
import { Head } from '@inertiajs/react';
import SettingsLayout from '@/Components/SettingsLayout';
import { useTranslation } from '@/hooks/use-translation';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Badge } from '@/Components/ui/badge';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import { CreditCard, Calendar, Clock, Mail, Check } from 'lucide-react';

type PlanKey = 'invoicing' | 'basic' | 'accounting';

interface Plan {
    key: PlanKey;
    monthly: number;
    yearly: number;
    features: string[];
}

interface Props {
    subscriptionStatus: 'admin' | 'active' | 'trial' | 'expired';
    isActive: boolean;
    expiresAt: string | null;
    trialEndsAt: string | null;
    daysRemaining: number | null;
    currentPlan: PlanKey;
    plans: Plan[];
}

const statusVariant = (status: string) => {
    switch (status) {
        case 'active': return 'success';
        case 'trial': return 'info';
        case 'expired': return 'destructive';
        case 'admin': return 'secondary';
        default: return 'gray';
    }
};

export default function BillingIndex({ subscriptionStatus, expiresAt, trialEndsAt, daysRemaining, currentPlan, plans }: Props) {
    const { t } = useTranslation();
    const [period, setPeriod] = useState<'monthly' | 'yearly'>('monthly');

    return (
        <SettingsLayout>
            <Head title={t('navigation.billing')} />
            <div className="max-w-5xl mx-auto">

                {/* Current status card */}
                <Card className="mb-8">
                    <CardHeader>
                        <div className="flex items-center justify-between">
                            <CardTitle className="text-lg flex items-center gap-2">
                                <CreditCard className="w-5 h-5" />
                                {t('subscription.subscription_status')}
                            </CardTitle>
                            <Badge variant={statusVariant(subscriptionStatus) as 'success' | 'info' | 'destructive' | 'secondary' | 'gray'}>
                                {t(`subscription.status_${subscriptionStatus}`)}
                            </Badge>
                        </div>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {subscriptionStatus === 'active' && expiresAt && (
                            <div className="flex items-center gap-3 text-sm">
                                <Calendar className="w-4 h-4 text-gray-400" />
                                <span className="text-gray-600">
                                    {t('subscription.active_until', { date: formatDate(expiresAt) })}
                                </span>
                            </div>
                        )}

                        {subscriptionStatus === 'trial' && trialEndsAt && (
                            <div className="flex items-center gap-3 text-sm">
                                <Calendar className="w-4 h-4 text-gray-400" />
                                <span className="text-gray-600">
                                    {t('subscription.trial_until', { date: formatDate(trialEndsAt) })}
                                </span>
                            </div>
                        )}

                        {daysRemaining !== null && daysRemaining > 0 && (
                            <div className="flex items-center gap-3 text-sm">
                                <Clock className="w-4 h-4 text-gray-400" />
                                <span className="text-gray-600">
                                    {t('subscription.days_remaining')}: <span className="font-medium">{daysRemaining}</span>
                                </span>
                            </div>
                        )}

                        {subscriptionStatus === 'expired' && (
                            <div className="p-4 bg-red-50 rounded-lg border border-red-200">
                                <p className="text-sm text-red-800">
                                    {t('subscription.expired_description')}
                                </p>
                            </div>
                        )}

                        {subscriptionStatus === 'admin' && (
                            <p className="text-sm text-gray-500">
                                {t('subscription.status_admin')}
                            </p>
                        )}
                    </CardContent>
                </Card>

                {/* Пакети: Фактурирање / Бизнис / Сметководство */}
                {subscriptionStatus !== 'admin' && (
                    <>
                        <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                            <div>
                                <h2 className="text-xl font-semibold text-gray-900">{t('subscription.plans_title')}</h2>
                                <p className="mt-1 text-sm text-gray-500">{t('subscription.plans_description')}</p>
                            </div>
                            <div className="inline-flex shrink-0 rounded-lg border border-gray-200 bg-gray-50 p-0.5 text-sm">
                                {(['monthly', 'yearly'] as const).map((p) => (
                                    <button
                                        key={p}
                                        type="button"
                                        onClick={() => setPeriod(p)}
                                        className={cn(
                                            'flex items-center gap-1.5 rounded-md px-3 py-1.5 font-medium transition-colors',
                                            period === p ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-700',
                                        )}
                                    >
                                        {t(`subscription.billing_${p}`)}
                                        {p === 'yearly' && <span className="text-xs font-normal text-blue-600">{t('subscription.two_months_free')}</span>}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div className="mb-8 grid grid-cols-1 gap-4 md:grid-cols-3">
                            {plans.map((plan, i) => {
                                const current = plan.key === currentPlan;
                                const previous = i > 0 ? plans[i - 1].key : null;
                                return (
                                    <Card key={plan.key} className={cn('relative flex flex-col', current && 'border-blue-600 ring-1 ring-blue-600')}>
                                        {current && (
                                            <span className="absolute -top-2.5 left-5 rounded-full bg-blue-600 px-2 py-0.5 text-xs font-medium text-white">
                                                {t('subscription.current_plan')}
                                            </span>
                                        )}
                                        <CardHeader className="pb-4">
                                            <CardTitle className="text-base font-semibold">{t(`books.plan_${plan.key}`)}</CardTitle>
                                            <p className="min-h-[2.5rem] text-sm text-gray-500">{t(`subscription.plan_${plan.key}_tagline`)}</p>
                                            <div className="mt-3 flex items-baseline gap-1">
                                                <span className="text-3xl font-semibold tabular-nums tracking-tight text-gray-900">
                                                    {period === 'monthly' ? plan.monthly : plan.yearly}€
                                                </span>
                                                <span className="text-sm text-gray-500">{t(period === 'monthly' ? 'subscription.per_month' : 'subscription.per_year')}</span>
                                            </div>
                                            <p className="text-xs text-gray-400">
                                                {period === 'monthly'
                                                    ? t('subscription.monthly_yearly_hint', { price: plan.yearly })
                                                    : t('subscription.yearly_equals', { price: formatNumber(plan.yearly / 12, 2) })}
                                            </p>
                                        </CardHeader>
                                        <CardContent className="flex-1 border-t border-gray-100 pt-4">
                                            {previous && (
                                                <p className="mb-3 text-sm font-medium text-gray-700">
                                                    {t('subscription.plan_includes_previous', { plan: t(`books.plan_${previous}`) })}
                                                </p>
                                            )}
                                            <ul className="space-y-2.5">
                                                {plan.features.map((feature) => (
                                                    <li key={feature} className="flex items-start gap-2 text-sm text-gray-600">
                                                        <Check className="mt-0.5 h-4 w-4 shrink-0 text-blue-600" />
                                                        {feature}
                                                    </li>
                                                ))}
                                            </ul>
                                        </CardContent>
                                    </Card>
                                );
                            })}
                        </div>

                        {/* Contact info */}
                        <Card>
                            <CardContent className="p-6">
                                <div className="text-center">
                                    <p className="text-sm text-gray-600 mb-3">
                                        {t('subscription.contact_to_subscribe')}
                                    </p>
                                    <div className="flex items-center justify-center gap-6 text-sm">
                                        <span className="flex items-center gap-2 text-gray-700">
                                            <Mail className="w-4 h-4 text-gray-400" />
                                            {t('subscription.email_contact')}
                                        </span>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>
                    </>
                )}
            </div>
        </SettingsLayout>
    );
}

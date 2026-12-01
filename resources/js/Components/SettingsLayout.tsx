import { PropsWithChildren } from 'react';
import { Link, usePage } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { cn } from '@/lib/utils';
import { useTranslation } from '@/hooks/use-translation';
import { useSubscription } from '@/hooks/use-subscription';
import { User, Building2, CreditCard, FileCode, Wallet, ShoppingBag, Percent, UserCheck, FileCode2, LucideIcon } from 'lucide-react';

interface Tab { name: string; href: string; icon: LucideIcon }

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { t } = useTranslation();
    const currentPath = usePage().url;
    const { hasBusiness } = useSubscription();

    const groups: { label: string; tabs: Tab[] }[] = [
        {
            label: t('settings.group_account'),
            tabs: [
                { name: t('navigation.profile'), href: '/settings/profile', icon: User },
                { name: t('navigation.billing'), href: '/billing', icon: Wallet },
            ],
        },
        {
            label: t('settings.group_company'),
            tabs: [
                { name: t('navigation.agency'), href: '/settings/agency', icon: Building2 },
                { name: t('vat.title'), href: '/settings/tax', icon: Percent },
                { name: t('navigation.bank_accounts'), href: '/settings/bank-accounts', icon: CreditCard },
                { name: t('navigation.templates'), href: '/settings/templates', icon: FileCode },
            ],
        },
        {
            label: t('settings.group_integrations'),
            tabs: [
                { name: t('efaktura.nav_settings'), href: '/settings/efaktura', icon: FileCode2 },
                // Shopify е во пакетот „Бизнис“
                ...(hasBusiness ? [{ name: 'Shopify', href: '/settings/shopify', icon: ShoppingBag }] : []),
                { name: t('access.title'), href: '/settings/access', icon: UserCheck },
            ],
        },
    ];

    const isActive = (href: string) => (href === '/billing' ? currentPath === '/billing' : currentPath.startsWith(href));

    return (
        <AppLayout>
            <div>
                <div className="mb-6">
                    <h1 className="text-2xl font-bold text-gray-900">{t('navigation.section_settings')}</h1>
                    <p className="mt-1 text-sm text-gray-500">{t('settings.settings_desc')}</p>
                </div>

                <div className="flex flex-col gap-6 lg:flex-row lg:gap-8">
                    {/* Мобилно: хоризонтална лента; десктоп: вертикално мени по групи */}
                    <nav className="-mx-4 flex gap-1.5 overflow-x-auto px-4 pb-1 lg:hidden">
                        {groups.flatMap((g) => g.tabs).map((tab) => (
                            <Link
                                key={tab.href}
                                href={tab.href}
                                className={cn(
                                    'flex shrink-0 items-center gap-1.5 rounded-full border px-3 py-1.5 text-sm font-medium transition-colors',
                                    isActive(tab.href)
                                        ? 'border-blue-600 bg-blue-600 text-white'
                                        : 'border-gray-200 bg-white text-gray-600 hover:border-gray-300 hover:text-gray-900',
                                )}
                            >
                                <tab.icon className="h-4 w-4" />
                                {tab.name}
                            </Link>
                        ))}
                    </nav>

                    <aside className="hidden w-60 shrink-0 lg:block">
                        <nav className="sticky top-6 space-y-6">
                            {groups.map((group) => (
                                <div key={group.label}>
                                    <p className="mb-1.5 px-3 text-[11px] font-semibold uppercase tracking-wider text-gray-400">{group.label}</p>
                                    <div className="space-y-0.5">
                                        {group.tabs.map((tab) => {
                                            const active = isActive(tab.href);
                                            return (
                                                <Link
                                                    key={tab.href}
                                                    href={tab.href}
                                                    className={cn(
                                                        'group flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium transition-colors',
                                                        active ? 'bg-blue-50 text-blue-700' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900',
                                                    )}
                                                >
                                                    <tab.icon className={cn('h-4 w-4', active ? 'text-blue-600' : 'text-gray-400 group-hover:text-gray-600')} />
                                                    {tab.name}
                                                </Link>
                                            );
                                        })}
                                    </div>
                                </div>
                            ))}
                        </nav>
                    </aside>

                    <div className="min-w-0 flex-1">{children}</div>
                </div>
            </div>
        </AppLayout>
    );
}

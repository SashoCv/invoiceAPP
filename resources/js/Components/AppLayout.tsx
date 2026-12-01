import { useState, useEffect, useRef, PropsWithChildren } from 'react';
import { Link, usePage, router } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import { useTranslation } from '@/hooks/use-translation';
import { useToast } from '@/hooks/use-toast';
import { Toaster } from '@/Components/ui/toaster';
import { Avatar, AvatarFallback } from '@/Components/ui/avatar';
import CurrencyCalculator from '@/Components/CurrencyCalculator';
import FynvoLogo from '@/Components/FynvoLogo';
import WhatsNew from '@/Components/WhatsNew';
import {
    LayoutDashboard,
    FileText,
    FileCheck,
    ClipboardList,
    Users,
    Package,
    Receipt,
    Landmark,
    Warehouse,
    ClipboardCheck,
    PackageMinus,
    TrendingUp,
    ShoppingBag,
    Settings,
    LogOut,
    Menu,
    X,
    Calculator,
    Shield,
    AlertTriangle,
    Clock,
    DollarSign,
    BookText,
    Scale,
    ShieldCheck,
    Wallet,
    Banknote,
    Percent,
    UserRound,
    Building,
    BookOpen,
    Library,
    Columns3,
    CalendarCheck,
    FileBarChart,
    ListTree,
    Lock,
    FileCode2,
    Plane,
    CreditCard,
    Target,
    Search,
    ChevronRight,
    BarChart3,
    CalendarDays,
    FileInput,
} from 'lucide-react';
import { formatDate } from '@/lib/utils';
import type { PageProps } from '@/types';

interface NavItem {
    name: string;
    href: string;
    icon: React.ElementType;
    active: boolean;
    /** Ознака „Ново“ (до NEW_UNTIL) */
    isNew?: boolean;
    /** Заклучено — само со пакетот „Сметководство“ */
    locked?: boolean;
    /** Подгрупа во секцијата (на пр. „Книги“) — се прикажува како мал наслов пред ставката */
    group?: string;
}

/** New menu items carry the „Ново“ badge until this date */
const NEW_UNTIL = '2027-01-31';

interface NavSection {
    key: string;
    label?: string;
    icon?: React.ElementType;
    items: NavItem[];
}

const OPEN_KEY = 'fynvo-nav-open';

export default function AppLayout({ children }: PropsWithChildren) {
    const { t, locale } = useTranslation();
    const { auth, flash, impersonating, companies } = usePage<PageProps>().props;
    const [sidebarOpen, setSidebarOpen] = useState(false);
    const [calcOpen, setCalcOpen] = useState(false);
    const { toast } = useToast();
    const currentPath = usePage().url;

    const shownFlashRef = useRef<string | null>(null);

    useEffect(() => {
        const flashMsg = flash?.success || flash?.error || null;
        if (!flashMsg) {
            shownFlashRef.current = null;
            return;
        }
        if (flashMsg === shownFlashRef.current) return;
        shownFlashRef.current = flashMsg;

        if (flash?.success) {
            toast({
                title: t('toast.success'),
                description: flash.success,
                variant: 'success',
            });
        }
        if (flash?.error) {
            toast({
                title: t('toast.error'),
                description: flash.error,
                variant: 'destructive',
            });
        }
    }, [flash]);

    const hasAccounting = auth.subscription?.hasAccounting ?? false;
    // Пакет „Фактурирање“ нема магацин, Shopify, банка и извештаи — тие се во „Бизнис“
    const hasBusiness = auth.subscription?.hasBusiness ?? true;
    const showNew = new Date().toISOString().slice(0, 10) <= NEW_UNTIL;

    const is = (prefix: string) => currentPath === prefix || currentPath.startsWith(prefix + '/') || currentPath.startsWith(prefix + '?');
    const isIncomingTab = /[?&]tab=incoming\b/.test(currentPath);
    const navSections: NavSection[] = [
        {
            key: 'home',
            items: [
                { name: t('navigation.dashboard'), href: '/dashboard', icon: LayoutDashboard, active: currentPath === '/dashboard' },
            ],
        },
        {
            key: 'sales',
            label: t('navigation.section_sales'),
            icon: FileText,
            items: [
                { name: t('navigation.invoices'), href: '/invoices', icon: FileText, active: is('/invoices') || is('/invoice-notes') || is('/advance-invoices') },
                { name: t('navigation.proforma_invoices'), href: '/proforma-invoices', icon: FileCheck, active: is('/proforma-invoices') },
                { name: t('navigation.offers'), href: '/offers', icon: ClipboardList, active: is('/offers') },
                { name: t('efaktura.nav'), href: '/e-invoices', icon: FileCode2, active: is('/e-invoices'), isNew: true },
                { name: t('books.nav_payments'), href: '/payments', icon: Wallet, active: is('/payments'), isNew: true },
                { name: t('navigation.clients'), href: '/clients', icon: Users, active: is('/clients') },
                // Без магацин артиклите се само листа за ставките на фактурата
                ...(hasBusiness ? [] : [{ name: t('navigation.articles'), href: '/articles', icon: Package, active: is('/articles') }]),
            ],
        },
        ...(hasBusiness ? [{
            key: 'warehouse',
            label: t('navigation.section_warehouse'),
            icon: Warehouse,
            items: [
                { name: t('navigation.warehouse_dashboard'), href: '/warehouse', icon: LayoutDashboard, active: currentPath === '/warehouse' },
                { name: t('navigation.articles'), href: '/articles', icon: Package, active: is('/articles') },
                { name: t('navigation.inventory'), href: '/inventory', icon: Warehouse, active: is('/inventory') || is('/bundles') },
                { name: t('navigation.goods_receipts'), href: '/goods-receipts', icon: ClipboardCheck, active: is('/goods-receipts') },
                { name: t('navigation.goods_issues'), href: '/goods-issues', icon: PackageMinus, active: is('/goods-issues') },
            ],
        },
        {
            key: 'shop',
            label: t('navigation.section_ecommerce'),
            icon: ShoppingBag,
            items: [
                { name: t('navigation.shopify_sales'), href: '/shopify/profitability', icon: TrendingUp, active: currentPath.startsWith('/shopify/profitability') },
                { name: t('navigation.shopify_orders'), href: '/shopify/orders', icon: ShoppingBag, active: currentPath === '/shopify/orders' || (currentPath.startsWith('/shopify/orders/') && !currentPath.startsWith('/shopify/orders/pending')) },
                { name: t('navigation.shopify_pending'), href: '/shopify/orders/pending', icon: Clock, active: currentPath.startsWith('/shopify/orders/pending') },
                { name: t('navigation.shopify_payment_check'), href: '/shopify/payment-check', icon: ShieldCheck, active: is('/shopify/payment-check') },
            ],
        }] : []),
        {
            key: 'money',
            label: t('navigation.section_money'),
            icon: Landmark,
            items: [
                { name: t('navigation.expenses'), href: '/expenses', icon: Receipt, active: is('/expenses') && !isIncomingTab },
                // Влезните фактури (основа за КУФ) се посебна ставка, не само јазиче во „Трошоци“
                { name: t('navigation.incoming_invoices'), href: '/expenses?tab=incoming', icon: FileInput, active: is('/expenses') && isIncomingTab },
                ...(hasBusiness ? [{ name: t('navigation.bank_transactions'), href: '/bank-transactions', icon: Landmark, active: is('/bank-transactions') || is('/bank-statements') }] : []),
                ...(hasAccounting ? [{ name: t('books.nav_cash'), href: '/cash', icon: Banknote, active: is('/cash'), isNew: true }] : []),
            ],
        },
        ...(hasBusiness ? [{
            key: 'reports',
            label: t('navigation.section_reports'),
            icon: BarChart3,
            items: [
                { name: t('navigation.profitability'), href: '/profitability', icon: TrendingUp, active: is('/profitability') },
                { name: t('navigation.purchase_prices'), href: '/purchase-prices', icon: DollarSign, active: is('/purchase-prices') },
                { name: t('navigation.trade_ledger'), href: '/trade-ledger', icon: BookText, active: is('/trade-ledger') },
                { name: t('navigation.daily_financial_report'), href: '/daily-financial-report', icon: CalendarDays, active: is('/daily-financial-report') },
                { name: t('navigation.accounting_reports'), href: '/accounting-reports', icon: Scale, active: is('/accounting-reports') },
            ],
        }] : [{
            // Пакет „Фактурирање“: една заклучена ставка до описот на пакетот „Бизнис“
            key: 'business',
            label: t('books.plan_basic'),
            icon: Warehouse,
            items: [{ name: t('books.business_locked'), href: '/package/business', icon: Lock, active: is('/package/business'), locked: true }],
        }]),
        // Пакет „Сметководство“ — the whole bookkeeping lives in this one section
        {
            key: 'books',
            label: t('books.section'),
            icon: BookOpen,
            items: hasAccounting
                ? [
                      { name: t('books.nav_vat'), href: '/accounting/vat', icon: Percent, group: t('books.group_obligations') },
                      { name: t('books.nav_payroll'), href: '/accounting/payroll', icon: UserRound, group: t('books.group_obligations') },
                      { name: t('books.nav_travel'), href: '/accounting/travel', icon: Plane, group: t('books.group_obligations') },
                      { name: t('books.nav_assets'), href: '/accounting/assets', icon: Building, group: t('books.group_records') },
                      { name: t('books.nav_cards'), href: '/accounting/cards', icon: CreditCard, group: t('books.group_records') },
                      { name: t('books.nav_cost_centers'), href: '/accounting/cost-centers', icon: Target, group: t('books.group_records') },
                      { name: t('books.nav_journal'), href: '/accounting/journal', icon: BookOpen, group: t('books.group_books') },
                      { name: t('books.nav_ledger'), href: '/accounting/ledger', icon: Library, group: t('books.group_books') },
                      { name: t('books.nav_trial_balance'), href: '/accounting/trial-balance', icon: Columns3, group: t('books.group_books') },
                      { name: t('books.nav_chart'), href: '/accounting/chart', icon: ListTree, group: t('books.group_books') },
                      { name: t('books.nav_year_end'), href: '/accounting/year-end', icon: CalendarCheck, group: t('books.group_year') },
                      { name: t('books.nav_annual'), href: '/accounting/annual', icon: FileBarChart, group: t('books.group_year') },
                  ].map((i) => ({ ...i, active: is(i.href), isNew: true }))
                : [{ name: t('books.section'), href: '/accounting/package', icon: Lock, active: is('/accounting'), locked: true }],
        },
    ];

    // Отворени секции: таа со активната страница е секогаш отворена; другите се паметат
    const [openSections, setOpenSections] = useState<Record<string, boolean>>(() => {
        try {
            return JSON.parse(localStorage.getItem(OPEN_KEY) || '{}');
        } catch {
            return {};
        }
    });
    const toggleSection = (key: string) => setOpenSections((prev) => {
        const next = { ...prev, [key]: !isOpen(key, prev) };
        try {
            localStorage.setItem(OPEN_KEY, JSON.stringify(next));
        } catch {
            /* private mode */
        }
        return next;
    });
    const isOpen = (key: string, state = openSections) => {
        const section = navSections.find((x) => x.key === key);
        if (!section?.label || section.items.some((i) => i.active)) return true;
        return state[key] ?? key === 'sales';
    };

    // Пребарување низ менито (⌘K / Ctrl+K)
    const [navSearch, setNavSearch] = useState('');
    const searchRef = useRef<HTMLInputElement>(null);
    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                setSidebarOpen(true);
                searchRef.current?.focus();
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);
    const query = navSearch.trim().toLocaleLowerCase();
    const searchResults = query
        ? navSections.flatMap((sec) => sec.items.map((i) => ({ ...i, section: sec.label })))
              .filter((i) => i.name.toLocaleLowerCase().includes(query) || (i.section ?? '').toLocaleLowerCase().includes(query))
        : [];
    const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform);

    const isAdmin = auth.isAdmin;
    const subscriptionActive = auth.subscription?.isActive ?? false;

    const handleLogout = () => {
        router.post('/logout');
    };

    const switchLanguage = (lang: string) => {
        window.location.href = `/language/${lang}`;
    };

    const userInitials = auth.user?.name
        ?.split(' ')
        .map((n) => n[0])
        .join('')
        .toUpperCase()
        .slice(0, 2) || 'U';

    return (
        <>
            <Toaster />
            <WhatsNew hasAccounting={hasAccounting} hasBusiness={hasBusiness} />
            <CurrencyCalculator open={calcOpen} onOpenChange={setCalcOpen} />
            <div className="min-h-screen">
                {/* Mobile backdrop */}
                {sidebarOpen && (
                    <div
                        className="fixed inset-0 bg-black/50 z-40 lg:hidden transition-opacity"
                        onClick={() => setSidebarOpen(false)}
                    />
                )}

                {/* Sidebar */}
                <aside
                    className={cn(
                        'fixed inset-y-0 left-0 z-50 w-[248px] bg-white border-r border-gray-200 flex flex-col transition-transform duration-200 ease-out lg:translate-x-0',
                        sidebarOpen ? 'translate-x-0' : '-translate-x-full'
                    )}
                >
                    {/* Logo */}
                    <div className="h-12 flex items-center px-4 border-b border-gray-100">
                        <Link href="/dashboard">
                            <FynvoLogo size={26} className="text-blue-600" textClassName="text-gray-900 text-base" />
                        </Link>
                        <button
                            onClick={() => setSidebarOpen(false)}
                            className="ml-auto p-2 -mr-2 text-gray-400 hover:text-gray-600 lg:hidden"
                        >
                            <X className="w-5 h-5" />
                        </button>
                    </div>

                    {/* Фирма: сметководител со пристап до повеќе фирми */}
                    {companies && (companies.acting || companies.list.length > 0) && (
                        <div className="border-b border-gray-100 px-3 py-2">
                            <select
                                className="w-full rounded-md border border-gray-200 bg-gray-50 px-2 py-1.5 text-[13px] font-medium text-gray-800"
                                value={companies.acting ? String(auth.user?.id) : 'own'}
                                onChange={(e) => (e.target.value === 'own' ? router.post('/company/back') : router.post(`/company/switch/${e.target.value}`))}
                            >
                                <option value="own">{companies.acting ? t('access.back') : companies.current}</option>
                                {companies.list.map((c) => (
                                    <option key={c.id} value={String(c.id)}>{c.name}{c.role === 'readonly' ? ' 👁' : ''}</option>
                                ))}
                            </select>
                            {companies.acting && <p className="mt-1 truncate text-[11px] text-amber-700">{t('access.company')}: {companies.current}</p>}
                        </div>
                    )}

                    {/* Пребарување */}
                    <div className="px-3 pt-3 pb-1">
                        <div className="relative">
                            <Search className="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-gray-400" />
                            <input
                                ref={searchRef}
                                value={navSearch}
                                onChange={(e) => setNavSearch(e.target.value)}
                                onKeyDown={(e) => {
                                    if (e.key === 'Escape') setNavSearch('');
                                    if (e.key === 'Enter' && searchResults[0]) {
                                        router.visit(searchResults[0].href);
                                        setNavSearch('');
                                        setSidebarOpen(false);
                                    }
                                }}
                                placeholder={t('navigation.search')}
                                className="h-8 w-full rounded-md border border-gray-200 bg-gray-50 pl-8 pr-10 text-[13px] text-gray-800 placeholder:text-gray-400 focus:border-blue-300 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-100"
                            />
                            <kbd className="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 rounded border border-gray-200 bg-white px-1 text-[10px] font-medium text-gray-400">
                                {isMac ? '⌘K' : 'Ctrl K'}
                            </kbd>
                        </div>
                    </div>

                    {/* Navigation */}
                    <nav className="flex-1 overflow-y-auto px-3 pb-3 pt-1">
                        {query ? (
                            <div className="space-y-px pt-1">
                                {searchResults.length === 0 && <p className="px-2 py-3 text-[13px] text-gray-400">{t('navigation.no_results')}</p>}
                                {searchResults.map((item) => (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        onClick={() => { setNavSearch(''); setSidebarOpen(false); }}
                                        className="flex items-center gap-2.5 rounded-md px-2 py-1.5 text-[13px] text-gray-700 hover:bg-gray-100"
                                    >
                                        <item.icon className="h-4 w-4 text-gray-400" />
                                        <span className="flex-1 truncate">{item.name}</span>
                                        {item.section && <span className="truncate text-[10px] text-gray-400">{item.section}</span>}
                                    </Link>
                                ))}
                            </div>
                        ) : (
                            navSections.map((section) => {
                                const open = isOpen(section.key);
                                const hasActive = section.items.some((i) => i.active);
                                const hasNew = showNew && section.items.some((i) => i.isNew && !i.locked);
                                return (
                                    <div key={section.key} className={section.label ? 'mt-1' : ''}>
                                        {section.label && (
                                            <button
                                                type="button"
                                                onClick={() => toggleSection(section.key)}
                                                aria-expanded={open}
                                                className={cn(
                                                    'group flex w-full items-center gap-2.5 rounded-md px-2 py-1.5 text-[13px] font-semibold transition-colors',
                                                    hasActive ? 'text-gray-900' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'
                                                )}
                                            >
                                                {section.icon && <section.icon className={cn('h-4 w-4', hasActive ? 'text-blue-600' : 'text-gray-400 group-hover:text-gray-500')} />}
                                                <span className="flex-1 truncate text-left">{section.label}</span>
                                                {!open && hasNew && <span className="h-1.5 w-1.5 rounded-full bg-green-500" title={t('books.new')} />}
                                                <ChevronRight className={cn('h-3.5 w-3.5 text-gray-400 transition-transform duration-150', open && 'rotate-90')} />
                                            </button>
                                        )}
                                        {open && (
                                            <div className={cn('space-y-px', section.label && 'mb-1 ml-[15px] border-l border-gray-100 pl-2')}>
                                                {section.items.map((item, index) => (
                                                    <div key={item.href}>
                                                        {item.group && item.group !== section.items[index - 1]?.group && (
                                                            <p className="px-2 pb-0.5 pt-2 text-[10px] font-semibold uppercase tracking-wider text-gray-400">{item.group}</p>
                                                        )}
                                                        <Link
                                                            href={item.href}
                                                            className={cn(
                                                                'relative flex items-center gap-2.5 rounded-md px-2 py-1.5 text-[13px] transition-colors',
                                                                item.active
                                                                    ? 'bg-blue-50 font-medium text-blue-700'
                                                                    : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'
                                                            )}
                                                            onClick={() => setSidebarOpen(false)}
                                                        >
                                                            {item.active && section.label && <span className="absolute -left-[9px] top-1.5 bottom-1.5 w-0.5 rounded-full bg-blue-600" />}
                                                            {!section.label && <item.icon className={cn('h-4 w-4', item.active ? 'text-blue-600' : 'text-gray-400')} />}
                                                            <span className="flex-1 truncate">{item.name}</span>
                                                            {item.locked && (
                                                                <span title={t('books.locked')}>
                                                                    <Lock className="h-3 w-3 text-gray-400" />
                                                                </span>
                                                            )}
                                                            {item.isNew && showNew && !item.locked && (
                                                                <span className="h-1.5 w-1.5 rounded-full bg-green-500" title={t('books.new')} />
                                                            )}
                                                        </Link>
                                                    </div>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                );
                            })
                        )}
                    </nav>

                    {/* Bottom section */}
                    <div className="border-t border-gray-100 px-3 py-2">
                        <div className="mb-1 space-y-px">
                            <Link
                                href="/settings/profile"
                                onClick={() => setSidebarOpen(false)}
                                className={cn(
                                    'flex items-center gap-2.5 rounded-md px-2 py-1.5 text-[13px] transition-colors',
                                    currentPath.startsWith('/settings') || currentPath === '/billing' ? 'bg-blue-50 font-medium text-blue-700' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'
                                )}
                            >
                                <Settings className="h-4 w-4 text-gray-400" />
                                <span className="flex-1">{t('navigation.section_settings')}</span>
                            </Link>
                            {isAdmin && (
                                <Link
                                    href="/admin"
                                    onClick={() => setSidebarOpen(false)}
                                    className="flex items-center gap-2.5 rounded-md px-2 py-1.5 text-[13px] text-indigo-600 transition-colors hover:bg-indigo-50"
                                >
                                    <Shield className="h-4 w-4" />
                                    {t('navigation.admin_panel')}
                                </Link>
                            )}
                        </div>

                        {/* User + language */}
                        <div className="flex items-center gap-2 rounded-md p-1.5">
                            <Avatar className="h-7 w-7">
                                <AvatarFallback className="bg-blue-100 text-[10px] font-semibold text-blue-700">
                                    {userInitials}
                                </AvatarFallback>
                            </Avatar>
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-xs font-medium text-gray-900">{auth.user?.name}</p>
                                {!isAdmin && auth.subscription ? (
                                    <p className={cn('truncate text-[10px]', subscriptionActive ? 'text-gray-500' : 'text-red-500')}>
                                        {subscriptionActive
                                            ? auth.subscription.status === 'trial'
                                                ? t('subscription.trial_days_left', { days: auth.subscription.daysRemaining ?? 0 })
                                                : auth.subscription.expiresAt
                                                    ? `${t('subscription.expires_at')}: ${formatDate(auth.subscription.expiresAt)}`
                                                    : t('subscription.status_active')
                                            : t('subscription.status_expired')}
                                    </p>
                                ) : (
                                    <p className="truncate text-[10px] text-gray-500">{auth.user?.email}</p>
                                )}
                            </div>
                            <div className="flex rounded-md bg-gray-100 p-0.5" title={t('navigation.language')}>
                                {(['mk', 'en'] as const).map((lang) => (
                                    <button
                                        key={lang}
                                        onClick={() => switchLanguage(lang)}
                                        className={cn(
                                            'rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase transition-colors',
                                            locale === lang ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-700'
                                        )}
                                    >
                                        {lang}
                                    </button>
                                ))}
                            </div>
                            <button
                                onClick={handleLogout}
                                className="rounded p-1.5 text-gray-400 transition-colors hover:bg-gray-100 hover:text-gray-600"
                                title={t('navigation.logout')}
                            >
                                <LogOut className="h-4 w-4" />
                            </button>
                        </div>
                    </div>
                </aside>

                {/* Main content */}
                <div className="lg:ml-[248px] min-h-screen">
                    {/* Mobile header */}
                    <header className="h-14 bg-white border-b border-gray-200 flex items-center px-4 lg:hidden">
                        <button
                            onClick={() => setSidebarOpen(true)}
                            className="p-2 -ml-2 text-gray-500 hover:text-gray-700 hover:bg-gray-100 rounded-lg"
                        >
                            <Menu className="w-5 h-5" />
                        </button>
                        <span className="ml-3 font-semibold text-gray-900">
                            <span className="font-bold tracking-tight">Fyn</span>
                            <span className="font-light tracking-tight">vo</span>
                        </span>
                    </header>

                    {/* Impersonation banner */}
                    {impersonating && (
                        <div className="bg-indigo-600 px-6 py-2.5">
                            <div className="flex items-center justify-between">
                                <p className="text-sm text-white">
                                    <Shield className="w-4 h-4 inline mr-2" />
                                    {t('admin.impersonating_banner', { name: auth.user?.name ?? '' })}
                                </p>
                                <button
                                    onClick={() => router.post('/admin/stop-impersonating')}
                                    className="inline-flex items-center px-3 py-1 text-xs font-medium rounded-md bg-white text-indigo-600 hover:bg-indigo-50 transition-colors"
                                >
                                    {t('admin.stop_impersonating')}
                                </button>
                            </div>
                        </div>
                    )}

                    {/* Expired subscription banner */}
                    {!subscriptionActive && !isAdmin && !impersonating && (
                        <div className="bg-yellow-50 border-b border-yellow-200 px-6 py-3">
                            <div className="flex items-center gap-3">
                                <AlertTriangle className="w-5 h-5 text-yellow-600 shrink-0" />
                                <p className="text-sm text-yellow-800 flex-1">
                                    {t('subscription.expired_banner')}
                                </p>
                                <Link
                                    href="/billing"
                                    className="shrink-0 inline-flex items-center px-3 py-1.5 text-xs font-medium rounded-md bg-yellow-600 text-white hover:bg-yellow-700 transition-colors"
                                >
                                    {t('navigation.billing')}
                                </Link>
                            </div>
                        </div>
                    )}

                    {/* Content */}
                    <main className="p-6">{children}</main>
                </div>
            </div>
        </>
    );
}

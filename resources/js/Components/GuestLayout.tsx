import { PropsWithChildren } from 'react';
import { Link } from '@inertiajs/react';
import { ArrowUpRight, BookOpenCheck, Check, FileText, Landmark, Package, Plug, ShoppingBag } from 'lucide-react';
import FynvoLogo from '@/Components/FynvoLogo';

const MODULES = [
    { icon: FileText, title: 'Фактурирање', desc: 'Фактури, профактури, понуди, е-Фактура' },
    { icon: BookOpenCheck, title: 'Сметководство', desc: 'Налози, ДДВ-04, плати, завршна сметка' },
    { icon: Landmark, title: 'Банка и наплата', desc: 'Изводи, ИОС, трошоци, патни налози' },
    { icon: Package, title: 'Магацин', desc: 'Приемници, испратници, ЕТ и МЕТГ' },
];

const SHOP_CHANNELS = ['Shopify', 'Ваша онлајн продавница', 'API интеграција'];

const HIGHLIGHTS = ['Курсеви од НБРМ', 'Пристап за сметководител', 'Македонски и англиски'];

function DevelopedBy({ dark = false }: { dark?: boolean }) {
    return (
        <a
            href="https://www.nexsollabs.com/"
            target="_blank"
            rel="noopener noreferrer"
            className={`group inline-flex items-center gap-1.5 rounded-full border py-1 pl-2.5 pr-2 text-xs transition-all duration-300 hover:-translate-y-px ${
                dark
                    ? 'border-white/10 bg-white/[0.03] text-slate-400 hover:border-white/25 hover:shadow-[0_0_24px_-4px_rgba(56,189,248,0.45)]'
                    : 'border-gray-200 bg-white text-gray-400 hover:border-gray-300 hover:shadow-md'
            }`}
        >
            <span>Developed by</span>
            <span className="bg-gradient-to-r from-sky-400 via-indigo-400 to-fuchsia-400 bg-[length:200%_100%] bg-clip-text font-semibold text-transparent transition-[background-position] duration-700 group-hover:bg-[position:100%_0]">
                Nexsol Labs
            </span>
            <ArrowUpRight className={`h-3 w-3 transition-transform duration-300 group-hover:-translate-y-0.5 group-hover:translate-x-0.5 ${dark ? 'text-slate-500 group-hover:text-sky-300' : 'text-gray-400 group-hover:text-indigo-500'}`} />
        </a>
    );
}

export default function GuestLayout({ children }: PropsWithChildren) {
    return (
        <div className="min-h-screen bg-white lg:grid lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] xl:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
            {/* Лев панел — само на десктоп */}
            <aside className="relative hidden overflow-hidden bg-slate-950 lg:sticky lg:top-0 lg:flex lg:h-screen">
                <div className="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_top_left,rgba(37,99,235,0.45),transparent_55%),radial-gradient(ellipse_at_bottom_right,rgba(79,70,229,0.35),transparent_50%)]" />
                <div
                    className="pointer-events-none absolute inset-0 opacity-[0.07]"
                    style={{ backgroundImage: 'linear-gradient(white 1px, transparent 1px), linear-gradient(90deg, white 1px, transparent 1px)', backgroundSize: '44px 44px' }}
                />

                <div className="relative z-10 flex w-full flex-col justify-between gap-8 overflow-y-auto p-10 xl:p-14 [@media(max-height:760px)]:p-8">
                    <Link href="/" className="w-fit shrink-0">
                        <FynvoLogo size={40} className="text-blue-600" textClassName="text-white text-xl" />
                    </Link>

                    <div className="max-w-xl">
                        <span className="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/5 px-3 py-1 text-xs font-medium text-blue-100">
                            <span className="h-1.5 w-1.5 rounded-full bg-emerald-400" />
                            За македонски фирми и сметководители
                        </span>
                        <h2 className="mt-5 text-3xl [@media(max-height:760px)]:mt-4 [@media(max-height:760px)]:text-2xl font-semibold leading-tight tracking-tight text-white xl:text-4xl">
                            Фактури, книговодство и магацин — на едно место.
                        </h2>
                        <p className="mt-4 max-w-lg text-base leading-relaxed text-slate-300 [@media(max-height:680px)]:hidden">
                            Од понуда до завршна сметка: фактурирајте, следете ја наплатата и водете ги книгите според прописите на УЈП.
                        </p>

                        <div className="mt-8 grid grid-cols-2 gap-3 [@media(max-height:760px)]:mt-6 [@media(max-height:760px)]:gap-2">
                            {MODULES.map(({ icon: Icon, title, desc }) => (
                                <div key={title} className="flex gap-3 rounded-xl border border-white/10 bg-white/[0.04] p-3.5 backdrop-blur-sm transition-colors hover:bg-white/[0.07] [@media(max-height:760px)]:items-center [@media(max-height:760px)]:p-2.5">
                                    <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-blue-500/15 text-blue-300">
                                        <Icon className="h-4 w-4" />
                                    </div>
                                    <div className="min-w-0">
                                        <p className="text-sm font-medium text-white">{title}</p>
                                        <p className="mt-0.5 text-xs leading-relaxed text-slate-400 [@media(max-height:760px)]:hidden">{desc}</p>
                                    </div>
                                </div>
                            ))}

                            {/* Е-трговија — истакнато */}
                            <div className="relative col-span-2 overflow-hidden rounded-xl bg-gradient-to-r from-sky-400/60 via-indigo-400/60 to-fuchsia-400/60 p-px">
                                <div className="relative flex items-start gap-3 rounded-[11px] bg-slate-950/90 p-4 backdrop-blur-sm [@media(max-height:760px)]:items-center [@media(max-height:760px)]:p-3">
                                    <div className="pointer-events-none absolute -right-10 -top-10 h-32 w-32 rounded-full bg-indigo-500/25 blur-2xl" />
                                    <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-sky-400 to-indigo-500 text-white shadow-lg shadow-indigo-500/30">
                                        <ShoppingBag className="h-4 w-4" />
                                    </div>
                                    <div className="relative min-w-0 flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <p className="text-sm font-semibold text-white">Е-трговија</p>
                                            <span className="inline-flex items-center gap-1 rounded-full bg-white/10 px-2 py-0.5 text-[10px] font-medium uppercase tracking-wide text-sky-200">
                                                <Plug className="h-3 w-3" />Интеграции
                                            </span>
                                        </div>
                                        <p className="mt-1 text-xs leading-relaxed text-slate-300 [@media(max-height:760px)]:hidden">
                                            Ја поврзуваме вашата онлајн продавница — нарачките, залихата и плаќањата влегуваат сами, без рачно внесување.
                                        </p>
                                        <div className="mt-2.5 flex flex-wrap gap-1.5 [@media(max-height:680px)]:hidden">
                                            {SHOP_CHANNELS.map((c) => (
                                                <span key={c} className="rounded-md border border-white/10 bg-white/5 px-2 py-0.5 text-[11px] text-slate-200">{c}</span>
                                            ))}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <ul className="mt-6 flex flex-wrap gap-x-5 gap-y-2">
                            {HIGHLIGHTS.map((h) => (
                                <li key={h} className="flex items-center gap-1.5 text-xs text-slate-300">
                                    <Check className="h-3.5 w-3.5 text-emerald-400" />{h}
                                </li>
                            ))}
                        </ul>
                    </div>

                    <div className="flex shrink-0 items-center justify-between gap-4">
                        <p className="text-xs text-slate-500">&copy; {new Date().getFullYear()} Fynvo</p>
                        <DevelopedBy dark />
                    </div>
                </div>
            </aside>

            {/* Десен панел — формулар */}
            <main className="flex min-h-screen flex-col bg-gray-50 lg:bg-white">
                <header className="flex items-center px-4 pt-6 sm:px-8 lg:hidden">
                    <Link href="/">
                        <FynvoLogo size={36} className="text-blue-600" textClassName="text-gray-900 text-xl" />
                    </Link>
                </header>

                <div className="flex flex-1 items-center justify-center px-4 py-10 sm:px-8 lg:py-12">
                    <div className="w-full max-w-[420px] rounded-2xl border border-gray-200 bg-white p-6 shadow-sm sm:p-8 lg:border-0 lg:p-0 lg:shadow-none">
                        {children}
                    </div>
                </div>

                <footer className="flex flex-col items-center gap-2 px-4 pb-6 text-xs text-gray-400 sm:px-8 lg:hidden">
                    <DevelopedBy />
                    <span>&copy; {new Date().getFullYear()} Fynvo</span>
                </footer>
            </main>
        </div>
    );
}

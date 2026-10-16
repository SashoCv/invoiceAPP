import { FormEventHandler } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import SettingsLayout from '@/Components/SettingsLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate } from '@/lib/utils';
import { ArrowRightLeft, Building2, Eye, Mail, PencilLine, Trash2, UserPlus, Users } from 'lucide-react';

interface Props {
    granted: { id: number; name: string; email: string; role: string; created_at?: string | null }[];
    accessCompanies: { id: number; name: string; role: string }[];
}

const initials = (name: string) => name.split(' ').map((p) => p.charAt(0)).join('').slice(0, 2).toUpperCase() || '?';

function RoleBadge({ role, label }: { role: string; label: string }) {
    return (
        <span className={cn('inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium',
            role === 'accountant' ? 'bg-blue-50 text-blue-700' : 'bg-gray-100 text-gray-600')}>
            {role === 'accountant' ? <PencilLine className="h-3 w-3" /> : <Eye className="h-3 w-3" />}{label}
        </span>
    );
}

export default function Access({ granted, accessCompanies: companies }: Props) {
    const { t } = useTranslation();
    const form = useForm({ email: '', role: 'accountant' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post('/settings/access', { preserveScroll: true, onSuccess: () => form.reset() });
    };

    const roles = [
        { value: 'accountant', icon: PencilLine, label: t('access.role_accountant'), desc: t('access.role_accountant_desc') },
        { value: 'readonly', icon: Eye, label: t('access.role_readonly'), desc: t('access.role_readonly_desc') },
    ];

    return (
        <SettingsLayout>
            <Head title={t('access.title')} />
            <div className="max-w-5xl space-y-6">
                {/* Давање пристап */}
                <form onSubmit={submit} className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div className="flex gap-3 border-b border-gray-100 p-5 sm:p-6">
                        <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-600"><UserPlus className="h-5 w-5" /></div>
                        <div>
                            <h2 className="text-base font-semibold text-gray-900">{t('access.title')}</h2>
                            <p className="mt-1 max-w-2xl text-sm text-gray-500">{t('access.subtitle')}</p>
                        </div>
                    </div>
                    <div className="space-y-5 p-5 sm:p-6">
                        <div className="max-w-md">
                            <Label htmlFor="access_email" className="text-sm font-medium text-gray-700">{t('access.email')}<span className="ml-0.5 text-red-500">*</span></Label>
                            <div className="relative mt-1.5">
                                <Mail className="pointer-events-none absolute left-3 top-3 h-4 w-4 text-gray-400" />
                                <Input id="access_email" type="email" placeholder="smetkovoditel@primer.mk" className="pl-9" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} error={form.errors.email} />
                            </div>
                            <p className="mt-1.5 text-xs text-gray-500">{t('access.email_hint')}</p>
                        </div>
                        <div>
                            <p className="text-sm font-medium text-gray-700">{t('access.role')}</p>
                            <div className="mt-1.5 grid gap-3 sm:grid-cols-2">
                                {roles.map((r) => {
                                    const active = form.data.role === r.value;
                                    return (
                                        <label key={r.value} className={cn('flex cursor-pointer gap-3 rounded-lg border p-3.5 transition-colors',
                                            active ? 'border-blue-600 bg-blue-50/50 ring-1 ring-blue-600' : 'border-gray-200 hover:border-gray-300')}>
                                            <input type="radio" name="role" value={r.value} checked={active} onChange={() => form.setData('role', r.value)} className="mt-0.5 h-4 w-4 accent-blue-600" />
                                            <span>
                                                <span className="flex items-center gap-1.5 text-sm font-medium text-gray-900"><r.icon className="h-4 w-4 text-gray-500" />{r.label}</span>
                                                <span className="mt-0.5 block text-xs text-gray-500">{r.desc}</span>
                                            </span>
                                        </label>
                                    );
                                })}
                            </div>
                        </div>
                    </div>
                    <div className="flex justify-end border-t border-gray-100 bg-gray-50/70 px-5 py-3 sm:px-6">
                        <Button type="submit" disabled={form.processing || !form.data.email} loading={form.processing}>
                            <UserPlus className="mr-1.5 h-4 w-4" />{t('access.grant')}
                        </Button>
                    </div>
                </form>

                {/* Корисници со пристап */}
                <div className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div className="flex items-center gap-2 border-b border-gray-100 px-5 py-4 sm:px-6">
                        <Users className="h-4 w-4 text-gray-500" />
                        <h2 className="text-sm font-semibold text-gray-900">{t('access.list')}</h2>
                        <span className="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">{granted.length}</span>
                    </div>
                    {granted.length === 0 ? (
                        <div className="flex flex-col items-center px-6 py-10 text-center">
                            <div className="flex h-11 w-11 items-center justify-center rounded-full bg-gray-100 text-gray-400"><Users className="h-5 w-5" /></div>
                            <p className="mt-3 text-sm font-medium text-gray-700">{t('access.none')}</p>
                            <p className="mt-1 max-w-sm text-xs text-gray-500">{t('access.none_hint')}</p>
                        </div>
                    ) : (
                        <ul className="divide-y divide-gray-100">
                            {granted.map((g) => (
                                <li key={g.id} className="flex items-center gap-3 px-5 py-3 sm:px-6">
                                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-semibold text-blue-700">{initials(g.name)}</span>
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-sm font-medium text-gray-900">{g.name}</p>
                                        <p className="truncate text-xs text-gray-500">{g.email}{g.created_at ? ` · ${t('access.since')} ${formatDate(g.created_at)}` : ''}</p>
                                    </div>
                                    <RoleBadge role={g.role} label={t(`access.role_${g.role}`)} />
                                    <Button variant="ghost" size="sm" className="text-gray-400 hover:text-red-600" title={t('access.remove')}
                                        onClick={() => router.delete(`/settings/access/${g.id}`, { preserveScroll: true })}>
                                        <Trash2 className="h-4 w-4" /><span className="sr-only">{t('access.remove')}</span>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>

                {/* Фирми каде сум сметководител */}
                {companies.length > 0 && (
                    <div className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                        <div className="flex items-center gap-2 border-b border-gray-100 px-5 py-4 sm:px-6">
                            <Building2 className="h-4 w-4 text-gray-500" />
                            <h2 className="text-sm font-semibold text-gray-900">{t('access.my_companies')}</h2>
                        </div>
                        <ul className="divide-y divide-gray-100">
                            {companies.map((c) => (
                                <li key={c.id} className="flex items-center gap-3 px-5 py-3 sm:px-6">
                                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-gray-500"><Building2 className="h-4 w-4" /></span>
                                    <p className="min-w-0 flex-1 truncate text-sm font-medium text-gray-900">{c.name}</p>
                                    <RoleBadge role={c.role} label={t(`access.role_${c.role}`)} />
                                    <Button size="sm" variant="outline" onClick={() => router.post(`/company/switch/${c.id}`)}>
                                        <ArrowRightLeft className="mr-1.5 h-4 w-4" />{t('access.switch')}
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </div>
        </SettingsLayout>
    );
}

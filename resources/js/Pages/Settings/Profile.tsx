import { FormEventHandler, PropsWithChildren, ReactNode, useState } from 'react';
import { Head, useForm } from '@inertiajs/react';
import SettingsLayout from '@/Components/SettingsLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Avatar, AvatarFallback, AvatarImage } from '@/Components/ui/avatar';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate } from '@/lib/utils';
import { BadgeCheck, Camera, Eye, EyeOff, KeyRound, Mail, Phone, ShieldCheck, Trash2, UserRound } from 'lucide-react';
import type { User as UserType } from '@/types';

interface ProfileProps {
    user: UserType;
}

/** Секција: наслов и опис лево, картичка со полиња десно */
function Section({ icon, title, description, footer, children }: PropsWithChildren<{ icon: ReactNode; title: string; description: string; footer: ReactNode }>) {
    return (
        <div className="grid gap-4 xl:grid-cols-[minmax(0,15rem)_minmax(0,1fr)] xl:gap-8">
            <div className="flex gap-3 xl:block">
                <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-gray-600 xl:mb-3">{icon}</div>
                <div>
                    <h2 className="text-base font-semibold text-gray-900">{title}</h2>
                    <p className="mt-1 text-sm text-gray-500">{description}</p>
                </div>
            </div>
            <div className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div className="space-y-5 p-5 sm:p-6">{children}</div>
                <div className="flex flex-wrap items-center justify-end gap-3 border-t border-gray-100 bg-gray-50/70 px-5 py-3 sm:px-6">{footer}</div>
            </div>
        </div>
    );
}

function Field({ id, label, required, icon, error, children }: PropsWithChildren<{ id: string; label: string; required?: boolean; icon?: ReactNode; error?: string }>) {
    return (
        <div>
            <Label htmlFor={id} className="text-sm font-medium text-gray-700">
                {label}{required && <span className="ml-0.5 text-red-500">*</span>}
            </Label>
            <div className="relative mt-1.5">
                {icon && <span className="pointer-events-none absolute left-3 top-0 flex h-10 items-center text-gray-400">{icon}</span>}
                {children}
            </div>
            {error && <p className="mt-1 text-sm text-destructive">{error}</p>}
        </div>
    );
}

/** Груба проценка на јачина: должина + разновидност на знаци */
function passwordStrength(pw: string): number {
    if (!pw) return 0;
    let score = pw.length >= 8 ? 1 : 0;
    if (pw.length >= 12) score++;
    if (/[a-zа-ш]/.test(pw) && /[A-ZА-Ш]/.test(pw)) score++;
    if (/\d/.test(pw) && /[^\w\s]/.test(pw)) score++;
    return Math.max(1, score);
}

export default function Profile({ user }: ProfileProps) {
    const { t } = useTranslation();
    const [avatarPreview, setAvatarPreview] = useState<string | null>(null);
    const [showPassword, setShowPassword] = useState(false);

    const { data, setData, post, processing, errors, isDirty } = useForm({
        first_name: user.first_name || '',
        last_name: user.last_name || '',
        email: user.email,
        phone: user.phone || '',
        avatar: null as File | null,
        remove_avatar: false,
        _method: 'PATCH',
    });

    const { data: passwordData, setData: setPasswordData, put: putPassword, processing: processingPassword, errors: passwordErrors, reset: resetPassword } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const handleAvatarChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (file) {
            setData((d) => ({ ...d, avatar: file, remove_avatar: false }));
            setAvatarPreview(URL.createObjectURL(file));
        }
    };

    const removeAvatar = () => {
        setData((d) => ({ ...d, avatar: null, remove_avatar: true }));
        setAvatarPreview(null);
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/profile', { forceFormData: true, preserveScroll: true });
    };

    const updatePassword: FormEventHandler = (e) => {
        e.preventDefault();
        putPassword('/password', { preserveScroll: true, onSuccess: () => resetPassword() });
    };

    const fullName = [data.first_name, data.last_name].filter(Boolean).join(' ') || user.name;
    const initials = ((data.first_name?.charAt(0) || '') + (data.last_name?.charAt(0) || '')).toUpperCase()
        || user.name?.split(' ').map((p) => p.charAt(0)).join('').slice(0, 2).toUpperCase() || '?';
    const avatarSrc = avatarPreview || (!data.remove_avatar && user.avatar ? `/storage/${user.avatar}` : undefined);
    const hasAvatar = !!avatarSrc;

    const strength = passwordStrength(passwordData.password);
    const strengthLabels = ['', t('settings.strength_weak'), t('settings.strength_fair'), t('settings.strength_good'), t('settings.strength_strong')];
    const strengthColors = ['bg-gray-200', 'bg-red-500', 'bg-amber-500', 'bg-lime-500', 'bg-green-600'];
    const mismatch = passwordData.password_confirmation !== '' && passwordData.password !== passwordData.password_confirmation;
    const pwType = showPassword ? 'text' : 'password';

    return (
        <SettingsLayout>
            <Head title={t('settings.profile_title')} />

            <div className="max-w-5xl space-y-8">
                {/* Заглавие со профилна слика */}
                <div className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div className="h-20 bg-gradient-to-r from-blue-600 via-blue-500 to-indigo-500 sm:h-24" />
                    <div className="flex flex-col gap-4 px-5 pb-5 sm:flex-row sm:items-end sm:px-6">
                        <label className="group relative -mt-10 w-fit cursor-pointer sm:-mt-12" title={t('settings.change_avatar')}>
                            <Avatar className="h-20 w-20 ring-4 ring-white sm:h-24 sm:w-24">
                                <AvatarImage src={avatarSrc} className="object-cover" />
                                <AvatarFallback className="bg-blue-100 text-2xl font-semibold text-blue-700">{initials}</AvatarFallback>
                            </Avatar>
                            <span className="absolute inset-0 flex items-center justify-center rounded-full bg-black/45 text-white opacity-0 transition-opacity group-hover:opacity-100">
                                <Camera className="h-6 w-6" />
                            </span>
                            <input type="file" accept="image/png,image/jpeg,image/webp" onChange={handleAvatarChange} className="sr-only" />
                        </label>

                        <div className="min-w-0 flex-1 sm:pt-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="truncate text-xl font-semibold text-gray-900">{fullName}</h2>
                                {user.role === 'admin' && (
                                    <span className="inline-flex items-center gap-1 rounded-full bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700">
                                        <ShieldCheck className="h-3.5 w-3.5" />{t('settings.role_admin')}
                                    </span>
                                )}
                            </div>
                            <div className="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-gray-500">
                                <span className="inline-flex items-center gap-1.5">
                                    <Mail className="h-4 w-4" />{user.email}
                                    {user.email_verified_at && <BadgeCheck className="h-4 w-4 text-green-600" aria-label={t('settings.email_verified')} />}
                                </span>
                                {user.created_at && <span>{t('settings.member_since')} {formatDate(user.created_at)}</span>}
                            </div>
                        </div>

                        <div className="flex gap-2">
                            <Button type="button" variant="outline" size="sm" asChild>
                                <label className="cursor-pointer">
                                    <Camera className="mr-1.5 h-4 w-4" />{t('settings.change_avatar')}
                                    <input type="file" accept="image/png,image/jpeg,image/webp" onChange={handleAvatarChange} className="sr-only" />
                                </label>
                            </Button>
                            {hasAvatar && (
                                <Button type="button" variant="ghost" size="sm" onClick={removeAvatar} className="text-gray-500 hover:text-red-600">
                                    <Trash2 className="h-4 w-4" /><span className="sr-only">{t('settings.remove_avatar')}</span>
                                </Button>
                            )}
                        </div>
                    </div>
                    {(data.avatar || data.remove_avatar) && (
                        <div className="flex items-center justify-between gap-3 border-t border-amber-100 bg-amber-50 px-5 py-2.5 text-sm text-amber-800 sm:px-6">
                            <span>{t('settings.avatar_pending')}</span>
                            <Button size="sm" onClick={() => post('/profile', { forceFormData: true, preserveScroll: true })} disabled={processing} loading={processing}>{t('settings.save_profile')}</Button>
                        </div>
                    )}
                    {errors.avatar && <p className="border-t border-red-100 bg-red-50 px-5 py-2 text-sm text-red-700 sm:px-6">{errors.avatar}</p>}
                </div>

                {/* Лични податоци */}
                <form onSubmit={submit}>
                    <Section
                        icon={<UserRound className="h-5 w-5" />}
                        title={t('settings.profile_info')}
                        description={t('settings.profile_info_desc')}
                        footer={
                            <>
                                {isDirty && <span className="mr-auto text-xs text-amber-700">{t('settings.unsaved_changes')}</span>}
                                <Button type="submit" disabled={processing || !isDirty} loading={processing}>{t('settings.save_profile')}</Button>
                            </>
                        }
                    >
                        <div className="grid gap-5 sm:grid-cols-2">
                            <Field id="first_name" label={t('settings.first_name')} error={errors.first_name}>
                                <Input id="first_name" autoComplete="given-name" value={data.first_name} onChange={(e) => setData('first_name', e.target.value)} />
                            </Field>
                            <Field id="last_name" label={t('settings.last_name')} error={errors.last_name}>
                                <Input id="last_name" autoComplete="family-name" value={data.last_name} onChange={(e) => setData('last_name', e.target.value)} />
                            </Field>
                            <Field id="email" label={t('settings.email')} required icon={<Mail className="h-4 w-4" />} error={errors.email}>
                                <Input id="email" type="email" autoComplete="email" className={cn('pl-9', errors.email && 'border-destructive')} value={data.email} onChange={(e) => setData('email', e.target.value)} />
                            </Field>
                            <Field id="phone" label={t('settings.phone')} icon={<Phone className="h-4 w-4" />} error={errors.phone}>
                                <Input id="phone" type="tel" autoComplete="tel" placeholder="+389 7x xxx xxx" className={cn('pl-9', errors.phone && 'border-destructive')} value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                            </Field>
                        </div>
                        {data.email !== user.email && <p className="rounded-lg bg-blue-50 px-3 py-2 text-xs text-blue-800">{t('settings.email_change_hint')}</p>}
                    </Section>
                </form>

                {/* Лозинка */}
                <form onSubmit={updatePassword}>
                    <Section
                        icon={<KeyRound className="h-5 w-5" />}
                        title={t('settings.change_password')}
                        description={t('settings.change_password_desc')}
                        footer={
                            <Button type="submit" disabled={processingPassword || !passwordData.current_password || !passwordData.password || mismatch} loading={processingPassword}>
                                {t('settings.update_password')}
                            </Button>
                        }
                    >
                        <div className="grid gap-5 sm:grid-cols-2">
                            <div className="sm:col-span-2 sm:max-w-[calc(50%-0.625rem)]">
                                <Field id="current_password" label={t('settings.current_password')} required error={passwordErrors.current_password}>
                                    <Input id="current_password" type={pwType} autoComplete="current-password" className={cn(passwordErrors.current_password && 'border-destructive')} value={passwordData.current_password} onChange={(e) => setPasswordData('current_password', e.target.value)} />
                                </Field>
                            </div>
                            <div>
                                <Field id="password" label={t('settings.new_password')} required error={passwordErrors.password}>
                                    <Input id="password" type={pwType} autoComplete="new-password" className={cn('pr-10', passwordErrors.password && 'border-destructive')} value={passwordData.password} onChange={(e) => setPasswordData('password', e.target.value)} />
                                    <button type="button" onClick={() => setShowPassword((s) => !s)} className="absolute right-0 top-0 flex h-10 w-10 items-center justify-center text-gray-400 hover:text-gray-700" aria-label={showPassword ? t('settings.hide_password') : t('settings.show_password')}>
                                        {showPassword ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                                    </button>
                                </Field>
                                <div className="mt-2 flex gap-1" aria-hidden>
                                    {[1, 2, 3, 4].map((i) => (
                                        <span key={i} className={cn('h-1 flex-1 rounded-full transition-colors', i <= strength ? strengthColors[strength] : 'bg-gray-200')} />
                                    ))}
                                </div>
                                <p className="mt-1 text-xs text-gray-500">
                                    {passwordData.password ? strengthLabels[strength] + ' · ' : ''}{t('settings.password_hint')}
                                </p>
                            </div>
                            <Field id="password_confirmation" label={t('settings.confirm_password')} required error={mismatch ? t('settings.password_mismatch') : undefined}>
                                <Input id="password_confirmation" type={pwType} autoComplete="new-password" className={cn(mismatch && 'border-destructive')} value={passwordData.password_confirmation} onChange={(e) => setPasswordData('password_confirmation', e.target.value)} />
                            </Field>
                        </div>
                    </Section>
                </form>
            </div>
        </SettingsLayout>
    );
}

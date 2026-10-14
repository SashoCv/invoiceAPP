import { FormEventHandler } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import SettingsLayout from '@/Components/SettingsLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { Trash2 } from 'lucide-react';

interface Props {
    granted: { id: number; name: string; email: string; role: string }[];
    companies: { id: number; name: string; role: string }[];
}

export default function Access({ granted, companies }: Props) {
    const { t } = useTranslation();
    const form = useForm({ email: '', role: 'accountant' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post('/settings/access', { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <SettingsLayout>
            <Head title={t('access.title')} />
            <div className="grid gap-6 lg:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle>{t('access.title')}</CardTitle>
                        <CardDescription>{t('access.subtitle')}</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <form onSubmit={submit} className="flex flex-wrap items-end gap-2">
                            <div className="flex-1">
                                <Label>{t('access.email')}</Label>
                                <Input type="email" className="mt-1" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} error={form.errors.email} />
                            </div>
                            <div className="w-48">
                                <Label>{t('access.role')}</Label>
                                <Select value={form.data.role} onValueChange={(v) => form.setData('role', v)}>
                                    <SelectTrigger className="mt-1"><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="accountant">{t('access.role_accountant')}</SelectItem>
                                        <SelectItem value="readonly">{t('access.role_readonly')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <Button type="submit" disabled={form.processing}>{t('access.grant')}</Button>
                        </form>
                        <div>
                            <p className="mb-2 text-sm font-medium">{t('access.list')}</p>
                            {granted.length === 0 && <p className="text-sm text-gray-500">{t('access.none')}</p>}
                            {granted.map((g) => (
                                <div key={g.id} className="flex items-center justify-between border-b py-2 text-sm">
                                    <span>{g.name} <span className="text-gray-400">{g.email}</span> · <span className="text-xs text-gray-500">{t(`access.role_${g.role}`)}</span></span>
                                    <Button variant="ghost" size="sm" onClick={() => router.delete(`/settings/access/${g.id}`, { preserveScroll: true })}><Trash2 className="h-4 w-4 text-red-500" /></Button>
                                </div>
                            ))}
                        </div>
                    </CardContent>
                </Card>
                {companies.length > 0 && (
                    <Card>
                        <CardHeader><CardTitle>{t('access.my_companies')}</CardTitle></CardHeader>
                        <CardContent className="space-y-1">
                            {companies.map((c) => (
                                <div key={c.id} className="flex items-center justify-between border-b py-2 text-sm">
                                    <span>{c.name} <span className="text-xs text-gray-500">· {t(`access.role_${c.role}`)}</span></span>
                                    <Button size="sm" variant="outline" onClick={() => router.post(`/company/switch/${c.id}`)}>{t('access.switch')}</Button>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                )}
            </div>
        </SettingsLayout>
    );
}

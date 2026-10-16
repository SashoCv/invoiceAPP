import { FormEventHandler } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import SettingsLayout from '@/Components/SettingsLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Checkbox } from '@/Components/ui/checkbox';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { formatDate } from '@/lib/utils';
import { CheckCircle2, PlugZap, ShieldCheck } from 'lucide-react';

interface Props {
    settings: { environment?: string; eujp_id?: string | null; certificate_serial?: string | null; certificate_subject?: string | null; certificate_valid_to?: string | null; auto_send?: boolean; has_certificate: boolean };
    edb: string | null;
}

export default function Efaktura({ settings, edb }: Props) {
    const { t } = useTranslation();
    const form = useForm<{ environment: string; eujp_id: string; auto_send: boolean; certificate: File | null; certificate_password: string }>({
        environment: settings.environment ?? 'test',
        eujp_id: settings.eujp_id ?? '',
        auto_send: !!settings.auto_send,
        certificate: null,
        certificate_password: '',
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post('/settings/efaktura', { forceFormData: true, preserveScroll: true, onSuccess: () => form.setData('certificate', null) });
    };

    return (
        <SettingsLayout>
            <Head title={t('efaktura.settings_title')} />
            <div className="grid gap-6 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader>
                        <CardTitle>{t('efaktura.settings_title')}</CardTitle>
                        <CardDescription>{t('efaktura.settings_hint')}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <Label>{t('efaktura.environment')}</Label>
                                    <Select value={form.data.environment} onValueChange={(v) => form.setData('environment', v)}>
                                        <SelectTrigger className="mt-1"><SelectValue /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="test">{t('efaktura.env_test')}</SelectItem>
                                            <SelectItem value="production">{t('efaktura.env_production')}</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div>
                                    <Label>EDB</Label>
                                    <Input className="mt-1" value={edb ?? ''} disabled />
                                </div>
                                <div className="sm:col-span-2">
                                    <Label>{t('efaktura.eujp_id')}</Label>
                                    <Input className="mt-1" value={form.data.eujp_id} onChange={(e) => form.setData('eujp_id', e.target.value)} error={form.errors.eujp_id} />
                                    <p className="mt-1 text-xs text-gray-500">{t('efaktura.eujp_id_hint')}</p>
                                </div>
                                <div>
                                    <Label>{t('efaktura.certificate')}</Label>
                                    <Input type="file" accept=".p12,.pfx" className="mt-1" onChange={(e) => form.setData('certificate', e.target.files?.[0] ?? null)} />
                                </div>
                                <div>
                                    <Label>{t('efaktura.certificate_password')}</Label>
                                    <Input type="password" className="mt-1" autoComplete="new-password" value={form.data.certificate_password} onChange={(e) => form.setData('certificate_password', e.target.value)} />
                                </div>
                                <p className="text-xs text-gray-500 sm:col-span-2">{t('efaktura.certificate_hint')}</p>
                                <label className="flex items-center gap-2 text-sm sm:col-span-2">
                                    <Checkbox checked={form.data.auto_send} onCheckedChange={(v) => form.setData('auto_send', !!v)} />
                                    {t('efaktura.auto_send')}
                                </label>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Button type="submit" disabled={form.processing}>{t('vat.save')}</Button>
                                <Button type="button" variant="outline" onClick={() => router.post('/settings/efaktura/test', {}, { preserveScroll: true })}>
                                    <PlugZap className="mr-2 h-4 w-4" />{t('efaktura.test')}
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader><CardTitle className="flex items-center gap-2 text-base"><ShieldCheck className="h-4 w-4" />{t('efaktura.certificate')}</CardTitle></CardHeader>
                    <CardContent className="space-y-1 text-sm">
                        {settings.has_certificate ? (
                            <>
                                <p className="flex items-center gap-1.5 text-green-700"><CheckCircle2 className="h-4 w-4" />{settings.certificate_subject}</p>
                                <p className="text-gray-500">{t('efaktura.serial')}: <span className="font-mono text-xs">{settings.certificate_serial}</span></p>
                                {settings.certificate_valid_to && <p className="text-gray-500">{t('efaktura.valid_to')}: {formatDate(settings.certificate_valid_to)}</p>}
                            </>
                        ) : (
                            <p className="text-gray-500">{t('efaktura.no_certificate')}</p>
                        )}
                        <div className="mt-4 rounded-md bg-blue-50 p-3 text-xs text-blue-900">
                            <p className="mb-1 font-semibold">{t('efaktura.steps_title')}</p>
                            <ol className="ml-4 list-decimal space-y-1">
                                <li>{t('efaktura.step1')}</li>
                                <li>{t('efaktura.step2')}</li>
                                <li>{t('efaktura.step3')}</li>
                                <li>{t('efaktura.step4')}</li>
                            </ol>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </SettingsLayout>
    );
}

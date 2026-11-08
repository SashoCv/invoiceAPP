import { FormEventHandler, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import SettingsLayout from '@/Components/SettingsLayout';
import VatMeter from '@/Components/Vat/VatMeter';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Checkbox } from '@/Components/ui/checkbox';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { formatDate, formatNumber } from '@/lib/utils';
import { CalendarClock, FileDown } from 'lucide-react';
import type { Agency, VatReturnPeriod, VatThreshold } from '@/types';
import { DateInput } from '@/Components/ui/date-input';

interface TaxProps {
    agency: Agency | null;
    threshold: VatThreshold;
    nextReturn: VatReturnPeriod | null;
    checklistKeys: string[];
    stockAtRegistration: { date: string; articles: number; value: number } | null;
}

const FIELDS_SIGNATORY = ['signatory_name', 'signatory_embg', 'signatory_role', 'signatory_address', 'signatory_email', 'signatory_phone'] as const;
const FIELDS_ACCOUNTANT = ['accountant_name', 'accountant_tax_number', 'accountant_address', 'accountant_email', 'accountant_phone'] as const;

const fieldLabel = (f: string) => {
    const base = f.replace(/^signatory_|^accountant_/, '');
    if (f.startsWith('signatory_') && ['name', 'embg', 'role'].includes(base)) return `vat.signatory_${base}`;
    if (f.startsWith('accountant_') && ['name', 'tax_number'].includes(base)) return `vat.accountant_${base}`;
    return `vat.${base}`;
};

export default function Tax({ agency, threshold, nextReturn, checklistKeys, stockAtRegistration }: TaxProps) {
    const { t } = useTranslation();
    const [registerDate, setRegisterDate] = useState(threshold.crossed?.liable_from ?? '');

    const { data, setData, put, processing, errors } = useForm({
        vat_status: agency?.vat_status ?? 'payer',
        vat_period: agency?.vat_period ?? 'quarterly',
        vat_registered_from: agency?.vat_registered_from?.slice(0, 10) ?? '',
        legal_form: agency?.legal_form ?? '',
        activity_code: agency?.activity_code ?? '',
        activity_description: agency?.activity_description ?? '',
        signatory_name: agency?.signatory_name ?? agency?.authorized_person ?? '',
        signatory_embg: agency?.signatory_embg ?? '',
        signatory_role: agency?.signatory_role ?? '',
        signatory_address: agency?.signatory_address ?? '',
        signatory_email: agency?.signatory_email ?? '',
        signatory_phone: agency?.signatory_phone ?? '',
        accountant_name: agency?.accountant_name ?? '',
        accountant_tax_number: agency?.accountant_tax_number ?? '',
        accountant_address: agency?.accountant_address ?? '',
        accountant_email: agency?.accountant_email ?? '',
        accountant_phone: agency?.accountant_phone ?? '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put('/settings/tax', { preserveScroll: true });
    };

    const isNonPayer = agency?.vat_status === 'non_payer';
    const checklist = agency?.vat_checklist ?? {};

    const text = (field: keyof typeof data, label: string, props: Record<string, unknown> = {}) => (
        <div>
            <Label htmlFor={field}>{t(label)}</Label>
            <Input
                id={field}
                className="mt-1"
                value={data[field]}
                onChange={(e) => setData(field, e.target.value)}
                error={errors[field]}
                {...props}
            />
        </div>
    );

    return (
        <SettingsLayout>
            <Head title={t('vat.title')} />

            <div className="grid gap-6 lg:grid-cols-3">
                <form onSubmit={submit} className="space-y-6 lg:col-span-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('vat.status')}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label>{t('vat.status')}</Label>
                                <Select value={data.vat_status} onValueChange={(v) => setData('vat_status', v as 'payer' | 'non_payer')}>
                                    <SelectTrigger className="mt-1"><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="payer">{t('vat.payer')}</SelectItem>
                                        <SelectItem value="non_payer">{t('vat.non_payer')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <Label>{t('vat.period')}</Label>
                                <Select value={data.vat_period} onValueChange={(v) => setData('vat_period', v as 'monthly' | 'quarterly')}>
                                    <SelectTrigger className="mt-1"><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="quarterly">{t('vat.quarterly')}</SelectItem>
                                        <SelectItem value="monthly">{t('vat.monthly')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            {data.vat_status === 'payer' && (
                                <div className="sm:col-span-2">
                                    {text('vat_registered_from', 'vat.registered_from', { type: 'date' })}
                                    <p className="mt-1 text-xs text-gray-500">{t('vat.registered_from_hint')}</p>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('vat.company_data')}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-4 sm:grid-cols-3">
                            <div>
                                <Label htmlFor="legal_form">{t('vat.legal_form')}</Label>
                                <Select value={data.legal_form || '__none__'} onValueChange={(v) => setData('legal_form', v === '__none__' ? '' : v)}>
                                    <SelectTrigger className="mt-1" id="legal_form"><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="__none__">—</SelectItem>
                                        {['ДООЕЛ', 'ДОО', 'АД', 'ТП', 'ЈТД', 'КД', 'Здружение', 'Друго'].concat(
                                            data.legal_form && !['ДООЕЛ', 'ДОО', 'АД', 'ТП', 'ЈТД', 'КД', 'Здружение', 'Друго'].includes(data.legal_form) ? [data.legal_form] : [],
                                        ).map((f) => <SelectItem key={f} value={f}>{f === 'ТП' ? t('vat.legal_form_tp') : f}</SelectItem>)}
                                    </SelectContent>
                                </Select>
                                {data.legal_form === 'ТП' && <p className="mt-1 text-[11px] text-amber-700">{t('vat.legal_form_tp_hint')}</p>}
                            </div>
                            {text('activity_code', 'vat.activity_code', { placeholder: '47.91' })}
                            {text('activity_description', 'vat.activity_description')}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('vat.signatory')}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-4 sm:grid-cols-3">
                            {FIELDS_SIGNATORY.map((f) => <div key={f}>{text(f, fieldLabel(f))}</div>)}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('vat.accountant')}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-4 sm:grid-cols-3">
                            {FIELDS_ACCOUNTANT.map((f) => <div key={f}>{text(f, fieldLabel(f))}</div>)}
                        </CardContent>
                    </Card>

                    <div className="flex justify-end">
                        <Button type="submit" disabled={processing} loading={processing}>{t('vat.save')}</Button>
                    </div>
                </form>

                <div className="space-y-6">
                    {nextReturn && (
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <CalendarClock className="h-4 w-4" />
                                    {t('vat.next_return', { period: nextReturn.label })}
                                </CardTitle>
                                <CardDescription>{t('vat.return_hint')}</CardDescription>
                            </CardHeader>
                            <CardContent className="text-sm">
                                <span className="font-semibold">{t('vat.next_return_due', { date: formatDate(nextReturn.due) })}</span>{' '}
                                <span className="text-gray-500">
                                    ({nextReturn.days_left >= 0
                                        ? t('vat.days_left', { days: String(nextReturn.days_left) })
                                        : t('vat.days_late', { days: String(-nextReturn.days_left) })})
                                </span>
                            </CardContent>
                        </Card>
                    )}

                    {isNonPayer && (
                        <>
                            <Card>
                                <CardHeader>
                                    <CardTitle>{t('vat.meter_title')}</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <VatMeter threshold={threshold} />
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle>{t('vat.guide_title')}</CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-4 text-sm">
                                    <ol className="ml-4 list-decimal space-y-1 text-gray-600">
                                        <li>{t('vat.guide_step1')}</li>
                                        <li>{t('vat.guide_step2')}</li>
                                        <li>{t('vat.guide_step3')}</li>
                                    </ol>
                                    <div className="flex flex-wrap gap-2">
                                        <Button variant="outline" size="sm" asChild>
                                            <a href="/settings/tax/ddv-01" target="_blank" rel="noreferrer">
                                                <FileDown className="mr-2 h-4 w-4" />
                                                {t('vat.download_ddv01')}
                                            </a>
                                        </Button>
                                        {!threshold.crossed && (
                                            <Button variant="ghost" size="sm" asChild>
                                                <a href="/settings/tax/ddv-01?basis=voluntary" target="_blank" rel="noreferrer">
                                                    {t('vat.download_ddv01_voluntary')}
                                                </a>
                                            </Button>
                                        )}
                                    </div>

                                    <div>
                                        <p className="mb-2 font-medium">{t('vat.checklist')}</p>
                                        <div className="space-y-2">
                                            {checklistKeys.map((key) => (
                                                <label key={key} className="flex items-center gap-2">
                                                    <Checkbox
                                                        checked={!!checklist[key]}
                                                        onCheckedChange={(v) => router.post('/settings/tax/checklist', { key, done: !!v }, { preserveScroll: true })}
                                                    />
                                                    {t(`vat.check_${key}`)}
                                                </label>
                                            ))}
                                        </div>
                                    </div>

                                    <div className="border-t pt-4">
                                        <Label>{t('vat.register_date')}</Label>
                                        <div className="mt-1 flex gap-2">
                                            <DateInput value={registerDate} onChange={(e) => setRegisterDate(e.target.value)} />
                                            <Button
                                                type="button"
                                                disabled={!registerDate}
                                                onClick={() => router.post('/settings/tax/register', { registered_from: registerDate }, { preserveScroll: true })}
                                            >
                                                {t('vat.register_button')}
                                            </Button>
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>
                        </>
                    )}

                    {stockAtRegistration && !isNonPayer && (
                        <Card>
                            <CardContent className="pt-6 text-sm text-gray-600">
                                {t('vat.stock_at_registration', {
                                    date: formatDate(stockAtRegistration.date),
                                    value: formatNumber(stockAtRegistration.value, 2),
                                    count: String(stockAtRegistration.articles),
                                })}
                            </CardContent>
                        </Card>
                    )}
                </div>
            </div>
        </SettingsLayout>
    );
}

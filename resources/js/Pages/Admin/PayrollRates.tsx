import { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AdminLayout from '@/Components/AdminLayout';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import { formatNumber } from '@/lib/utils';
import { AlertTriangle } from 'lucide-react';

interface Rate {
    year: number; pio: number; health: number; employment: number; additional: number; pit: number;
    personal_allowance: number; min_base: number | null; max_base: number | null; min_net_wage: number | null;
}

const FIELDS: { key: keyof Rate; suffix: string }[] = [
    { key: 'pio', suffix: '%' }, { key: 'health', suffix: '%' }, { key: 'employment', suffix: '%' }, { key: 'additional', suffix: '%' },
    { key: 'pit', suffix: '%' }, { key: 'personal_allowance', suffix: 'ден.' }, { key: 'min_base', suffix: 'ден.' },
    { key: 'max_base', suffix: 'ден.' }, { key: 'min_net_wage', suffix: 'ден.' },
];

/** Стапки за плата по година — ги внесува админот по потврда од законот (програмата не ги погодува) */
export default function PayrollRates({ rates }: { rates: Rate[] }) {
    const { t } = useTranslation();
    const latest = rates[0];
    const empty = { year: new Date().getFullYear() } as Partial<Rate>;
    const [form, setForm] = useState<Record<string, string>>(
        Object.fromEntries(Object.entries(latest ?? empty).map(([k, v]) => [k, v === null || v === undefined ? '' : String(v)])),
    );
    const [busy, setBusy] = useState(false);

    const save = () => {
        setBusy(true);
        router.post('/admin/payroll-rates', form, { preserveScroll: true, onFinish: () => setBusy(false) });
    };
    const edit = (r: Rate) => setForm(Object.fromEntries(Object.entries(r).map(([k, v]) => [k, v === null || v === undefined ? '' : String(v)])));

    return (
        <AdminLayout>
            <Head title={t('admin.payroll_rates')} />
            <h1 className="text-2xl font-bold text-gray-900">{t('admin.payroll_rates')}</h1>
            <p className="mb-6 mt-1 max-w-3xl text-sm text-gray-500">{t('admin.payroll_rates_hint')}</p>

            <Card className="mb-6">
                <CardHeader><CardTitle>{t('admin.payroll_rates_edit')}</CardTitle></CardHeader>
                <CardContent>
                    <div className="grid grid-cols-2 gap-4 md:grid-cols-5">
                        <div>
                            <Label>{t('admin.payroll_year')}</Label>
                            <Input type="number" className="mt-1" value={form.year ?? ''} onChange={(e) => setForm({ ...form, year: e.target.value })} />
                        </div>
                        {FIELDS.map((f) => (
                            <div key={f.key}>
                                <Label>{t(`admin.payroll_${f.key}`)} <span className="text-gray-400">({f.suffix})</span></Label>
                                <Input type="number" step="0.01" className="mt-1" value={form[f.key] ?? ''} onChange={(e) => setForm({ ...form, [f.key]: e.target.value })} />
                            </div>
                        ))}
                    </div>
                    {!form.max_base && (
                        <p className="mt-3 flex items-center gap-1.5 text-sm text-amber-700"><AlertTriangle className="h-4 w-4" />{t('admin.payroll_no_max_base')}</p>
                    )}
                    <Button className="mt-4" onClick={save} loading={busy} disabled={busy || !form.year}>{t('general.save')}</Button>
                </CardContent>
            </Card>

            <Card>
                <CardContent className="overflow-x-auto p-0">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b text-left text-xs uppercase tracking-wide text-gray-500">
                                <th className="px-4 py-2">{t('admin.payroll_year')}</th>
                                {FIELDS.map((f) => <th key={f.key} className="px-3 py-2 text-right">{t(`admin.payroll_${f.key}`)}</th>)}
                                <th />
                            </tr>
                        </thead>
                        <tbody>
                            {rates.map((r) => (
                                <tr key={r.year} className="border-b last:border-0">
                                    <td className="px-4 py-2 font-medium">{r.year}</td>
                                    {FIELDS.map((f) => (
                                        <td key={f.key} className="px-3 py-2 text-right tabular-nums">
                                            {r[f.key] === null ? <span className="text-amber-600">—</span> : formatNumber(Number(r[f.key]), f.suffix === '%' ? 2 : 0)}
                                        </td>
                                    ))}
                                    <td className="px-3 py-2 text-right"><Button size="sm" variant="ghost" onClick={() => edit(r)}>{t('general.edit')}</Button></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </CardContent>
            </Card>
        </AdminLayout>
    );
}

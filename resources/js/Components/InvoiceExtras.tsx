import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Label } from '@/Components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import { formatDate, formatNumber } from '@/lib/utils';
import { Globe } from 'lucide-react';

export interface OpenAdvance { id: number; client_id: number; number: string; date: string; currency: string; total: number; free: number }

interface Props {
    clientId: string;
    currency: string;
    vatRegime: string;
    costCenterId: string;
    advanceIds: number[];
    advances: OpenAdvance[];
    costCenters: { id: number; code: string; name: string }[];
    isVatPayer: boolean;
    isForeign?: boolean;
    language?: string;
    vatExemption?: string;
    total: number;
    error?: string;
    onChange: (patch: { vat_regime?: string; cost_center_id?: string; advance_ids?: number[]; language?: string; vat_exemption?: string }) => void;
}

/** Фактура: пренесување на даночна обврска (чл. 32-а), место на трошок и одбивање на примени аванси */
export default function InvoiceExtras({ clientId, currency, vatRegime, costCenterId, advanceIds, advances, costCenters, isVatPayer, isForeign = false, language = 'mk', vatExemption = '', total, error, onChange }: Props) {
    const { t } = useTranslation();
    const mine = advances.filter((a) => String(a.client_id) === clientId && a.currency === currency);
    const deducted = mine.filter((a) => advanceIds.includes(a.id)).reduce((s, a) => s + a.free, 0);
    const select = 'mt-1 h-10 w-full rounded-md border border-gray-200 bg-white px-2 text-sm';

    return (
        <>
        {isForeign && (
            <Card className="mb-6 border-indigo-200 bg-indigo-50/40">
                <CardHeader>
                    <CardTitle className="flex items-center gap-2"><Globe className="h-4 w-4 text-indigo-600" />{t('documents.foreign_title')}</CardTitle>
                    <p className="text-sm text-gray-600">{t('documents.foreign_hint')}</p>
                </CardHeader>
                <CardContent className="grid gap-4 md:grid-cols-2">
                    <div>
                        <Label>{t('documents.vat_exemption')}</Label>
                        <select className={select} value={vatExemption || 'export_goods'} onChange={(e) => onChange({ vat_exemption: e.target.value })}>
                            <option value="export_goods">{t('documents.exemption_export_goods')}</option>
                            <option value="foreign_services">{t('documents.exemption_foreign_services')}</option>
                        </select>
                        <p className="mt-1 text-[11px] text-gray-500">{t(`documents.exemption_${vatExemption || 'export_goods'}_hint`)}</p>
                    </div>
                    <div>
                        <Label>{t('documents.language')}</Label>
                        <select className={select} value={language} onChange={(e) => onChange({ language: e.target.value })}>
                            <option value="en">{t('documents.language_en')}</option>
                            <option value="mk_en">{t('documents.language_mk_en')}</option>
                            <option value="mk">{t('documents.language_mk')}</option>
                        </select>
                        {currency === 'MKD' && <p className="mt-1 text-[11px] text-amber-700">{t('documents.foreign_currency_hint')}</p>}
                    </div>
                </CardContent>
            </Card>
        )}
        <Card className="mb-6">
            <CardHeader><CardTitle>{t('documents.extras_title')}</CardTitle></CardHeader>
            <CardContent className="grid gap-4 md:grid-cols-2">
                {isVatPayer && !isForeign && (
                    <div>
                        <Label>{t('documents.vat_regime')}</Label>
                        <select className={select} value={vatRegime} onChange={(e) => onChange({ vat_regime: e.target.value })}>
                            {['standard', 'reverse_construction', 'reverse_waste'].map((r) => <option key={r} value={r}>{t(`documents.regime_${r}`)}</option>)}
                        </select>
                        {vatRegime !== 'standard' && <p className="mt-1 text-[11px] text-indigo-700">{t('documents.reverse_hint')}</p>}
                        {error && <p className="mt-1 text-xs text-red-600">{error}</p>}
                    </div>
                )}
                {costCenters.length > 0 && (
                    <div>
                        <Label>{t('cost_centers.single')}</Label>
                        <select className={select} value={costCenterId} onChange={(e) => onChange({ cost_center_id: e.target.value })}>
                            <option value="">—</option>
                            {costCenters.map((c) => <option key={c.id} value={c.id}>{c.code} {c.name}</option>)}
                        </select>
                    </div>
                )}
                {mine.length > 0 && (
                    <div className="md:col-span-2">
                        <Label>{t('documents.deduct_advances')}</Label>
                        <div className="mt-1 space-y-1">
                            {mine.map((a) => (
                                <label key={a.id} className="flex items-center justify-between gap-3 rounded-md border px-3 py-2 text-sm">
                                    <span className="flex items-center gap-2">
                                        <input type="checkbox" checked={advanceIds.includes(a.id)}
                                            onChange={(e) => onChange({ advance_ids: e.target.checked ? [...advanceIds, a.id] : advanceIds.filter((x) => x !== a.id) })} />
                                        {a.number} · {formatDate(a.date)}
                                    </span>
                                    <span className="text-gray-600">{t('documents.advance_free')} {formatNumber(a.free, 2)} {a.currency}</span>
                                </label>
                            ))}
                        </div>
                        {deducted > 0 && (
                            <p className="mt-2 text-sm font-medium">{t('documents.payable')}: {formatNumber(Math.max(0, total - deducted), 2)} {currency}</p>
                        )}
                    </div>
                )}
            </CardContent>
        </Card>
        </>
    );
}

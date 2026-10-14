import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Checkbox } from '@/Components/ui/checkbox';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { useTranslation } from '@/hooks/use-translation';

export interface PartnerTypeData {
    partner_type: string;
    kind: string;
    embg: string;
    is_foreign: boolean;
}

/** Партнер: купувач / добавувач / двете; фирма или физичко лице (ЕМБГ); домашен или странски */
export default function PartnerTypeFields({
    data,
    setData,
    errors,
}: {
    data: PartnerTypeData;
    setData: (key: keyof PartnerTypeData, value: string | boolean) => void;
    errors: Partial<Record<string, string>>;
}) {
    const { t } = useTranslation();

    return (
        <div className="grid grid-cols-1 gap-4 rounded-lg border border-dashed border-gray-200 bg-gray-50/50 p-4 md:grid-cols-3">
            <div>
                <Label>{t('partners.type')}</Label>
                <Select value={data.partner_type} onValueChange={(v) => setData('partner_type', v)}>
                    <SelectTrigger className="mt-1"><SelectValue /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="customer">{t('partners.type_customer')}</SelectItem>
                        <SelectItem value="supplier">{t('partners.type_supplier')}</SelectItem>
                        <SelectItem value="both">{t('partners.type_both')}</SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div>
                <Label>{t('partners.kind')}</Label>
                <Select value={data.kind} onValueChange={(v) => setData('kind', v)}>
                    <SelectTrigger className="mt-1"><SelectValue /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="company">{t('partners.kind_company')}</SelectItem>
                        <SelectItem value="individual">{t('partners.kind_individual')}</SelectItem>
                    </SelectContent>
                </Select>
            </div>
            {data.kind === 'individual' ? (
                <div>
                    <Label>{t('partners.embg')}</Label>
                    <Input className="mt-1" inputMode="numeric" maxLength={13} value={data.embg} onChange={(e) => setData('embg', e.target.value)} error={errors.embg} />
                </div>
            ) : (
                <label className="mt-6 flex items-center gap-2 text-sm">
                    <Checkbox checked={data.is_foreign} onCheckedChange={(v) => setData('is_foreign', !!v)} />
                    {t('partners.is_foreign')}
                </label>
            )}
        </div>
    );
}

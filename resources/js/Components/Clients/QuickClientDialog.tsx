import { FormEventHandler, useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Checkbox } from '@/Components/ui/checkbox';
import { useTranslation } from '@/hooks/use-translation';

/**
 * Брз внес на партнер без да се напушти формата (фактура, приемница).
 * По зачувување серверот враќа назад со flash.created_client_id, а формата го избира.
 */
export default function QuickClientDialog({
    open,
    onOpenChange,
    initialName = '',
    partnerType = 'customer',
    onCreated,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    initialName?: string;
    partnerType?: 'customer' | 'supplier';
    onCreated: (id: number) => void;
}) {
    const { t } = useTranslation();
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        company: '',
        name: '',
        tax_number: '',
        address: '',
        city: '',
        country: 'Северна Македонија',
        kind: 'company' as 'company' | 'individual',
        partner_type: partnerType,
        is_foreign: false,
        quick: true,
    });

    useEffect(() => {
        if (open) {
            clearErrors();
            reset();
            setData((d) => ({ ...d, company: initialName, partner_type: partnerType }));
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        e.stopPropagation();
        post('/clients', {
            preserveScroll: true,
            preserveState: true,
            onSuccess: (page) => {
                const id = (page.props as { flash?: { created_client_id?: number } }).flash?.created_client_id;
                if (id) onCreated(id);
                onOpenChange(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit}>
                    <DialogHeader>
                        <DialogTitle>{partnerType === 'supplier' ? t('clients.quick_title_supplier') : t('clients.quick_title')}</DialogTitle>
                        <DialogDescription>{t('clients.quick_desc')}</DialogDescription>
                    </DialogHeader>

                    <div className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <Label htmlFor="qc-company">{t('clients.company')} *</Label>
                            <Input id="qc-company" className="mt-1" value={data.company} onChange={(e) => setData('company', e.target.value)} error={errors.company} autoFocus />
                        </div>
                        <div>
                            <Label htmlFor="qc-tax">{t('clients.tax_number')}</Label>
                            <Input id="qc-tax" className="mt-1" inputMode="numeric" placeholder="МК4030012345678" value={data.tax_number} onChange={(e) => setData('tax_number', e.target.value)} error={errors.tax_number} />
                        </div>
                        <div>
                            <Label htmlFor="qc-city">{t('clients.city')}</Label>
                            <Input id="qc-city" className="mt-1" value={data.city} onChange={(e) => setData('city', e.target.value)} error={errors.city} />
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="qc-address">{t('clients.address')}</Label>
                            <Input id="qc-address" className="mt-1" value={data.address} onChange={(e) => setData('address', e.target.value)} error={errors.address} />
                        </div>
                        <label className="flex items-center gap-2 text-sm text-gray-700 sm:col-span-2">
                            <Checkbox checked={data.is_foreign} onCheckedChange={(v) => setData((d) => ({ ...d, is_foreign: v === true, country: v === true ? '' : 'Северна Македонија' }))} />
                            {t('clients.quick_foreign')}
                        </label>
                    </div>

                    <DialogFooter className="mt-6">
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            {t('general.cancel')}
                        </Button>
                        <Button type="submit" disabled={processing} loading={processing}>
                            {t('clients.quick_save')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

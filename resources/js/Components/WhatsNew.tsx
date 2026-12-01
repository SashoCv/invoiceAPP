import { useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { useTranslation } from '@/hooks/use-translation';
import { Sparkles } from 'lucide-react';

const KEY = 'whats-new-2026-10-accounting';

/** Кратко „Што е ново“ по update — се прикажува еднаш, може да се затвори засекогаш */
export default function WhatsNew({ hasAccounting, hasBusiness = true }: { hasAccounting: boolean; hasBusiness?: boolean }) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);

    useEffect(() => {
        try {
            if (!localStorage.getItem(KEY)) setOpen(true);
        } catch {
            // storage blocked — just don't show it
        }
    }, []);

    const close = () => {
        try {
            localStorage.setItem(KEY, '1');
        } catch {
            // ignore
        }
        setOpen(false);
    };

    const items: [string, string][] = [
        ['whatsnew.vat', '/settings/tax'],
        ['whatsnew.payments', '/payments'],
        ...(hasBusiness ? [['whatsnew.bank', '/bank-statements'] as [string, string]] : []),
        ['whatsnew.partners', '/clients?type=suppliers'],
        ['whatsnew.efaktura', '/invoices'],
        [hasAccounting ? 'whatsnew.accounting' : 'whatsnew.accounting_locked', hasAccounting ? '/accounting/journal' : '/accounting/package'],
    ];

    return (
        <Dialog open={open} onOpenChange={(o) => !o && close()}>
            <DialogContent>
                <DialogHeader><DialogTitle className="flex items-center gap-2"><Sparkles className="h-5 w-5 text-blue-600" />{t('whatsnew.title')}</DialogTitle></DialogHeader>
                <ul className="space-y-2 text-sm">
                    {items.map(([k, href]) => (
                        <li key={k}>
                            <Link href={href} onClick={close} className="block rounded-md px-2 py-1.5 hover:bg-gray-50">
                                {t(k)} <span className="text-blue-600">→</span>
                            </Link>
                        </li>
                    ))}
                </ul>
                <DialogFooter><Button onClick={close}>{t('whatsnew.ok')}</Button></DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

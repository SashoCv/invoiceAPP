import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { useSubscription } from '@/hooks/use-subscription';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
    TableFooter,
} from '@/Components/ui/table';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { useTranslation } from '@/hooks/use-translation';
import EFakturaCard, { type EFakturaInvoice } from '@/Components/EFakturaCard';
import { formatDate, formatNumber } from '@/lib/utils';
import { ArrowLeft, Pencil, Copy, FileText, Printer, Eye, Download, Send, Calculator, Undo2, FileMinus, FilePlus, Lock } from 'lucide-react';
import InvoicePreview from '@/Components/InvoicePreview';
import type { Invoice, Agency, BankAccount } from '@/types';

interface DocRef { id: number; invoice_number: string; document_type: string; issue_date: string; total?: number; currency?: string }
interface ShowInvoiceProps {
    invoice: Invoice & {
        document_type?: string;
        vat_regime?: string;
        reason_code?: string | null;
        reason?: string | null;
        related?: DocRef | null;
        related_documents?: DocRef[];
        advances?: { id: number; amount: number; base: number; tax: number; advance_invoice?: DocRef }[];
        advance_usages?: { id: number; amount: number; invoice?: DocRef }[];
        cost_center?: { id: number; code: string; name: string } | null;
        user?: {
            agency?: Agency;
            bank_accounts?: BankAccount[];
            invoice_template?: 'classic' | 'modern' | 'minimal';
        };
    };
    locked: boolean;
    payable: number;
    stornoReasons: { code: string; label: string }[];
}

const statusVariants: Record<string, 'success' | 'info' | 'gray' | 'destructive' | 'warning'> = {
    draft: 'gray',
    sent: 'info',
    unpaid: 'warning',
    paid: 'success',
    overdue: 'warning',
    cancelled: 'destructive',
};

export default function ShowInvoice({ invoice, locked, payable, stornoReasons }: ShowInvoiceProps) {
    const { isActive } = useSubscription();
    const { t } = useTranslation();
    const [previewOpen, setPreviewOpen] = useState(false);
    const [stornoOpen, setStornoOpen] = useState(false);
    const [storno, setStorno] = useState({ date: new Date().toISOString().slice(0, 10), reason_code: 'S-1', reason: '' });
    const docType = invoice.document_type ?? 'invoice';
    const isInvoice = docType === 'invoice';
    const stornoed = (invoice.related_documents ?? []).some((d) => d.document_type === 'storno');
    const canStorno = docType !== 'storno' && !stornoed && invoice.status !== 'cancelled';
    const docLabel = (type: string) => t(`documents.type_${type}`);
    const submitStorno = () => router.post(`/invoices/${invoice.id}/storno`, storno, { onSuccess: () => setStornoOpen(false) });
    const [sendDialogOpen, setSendDialogOpen] = useState(false);
    const [sendForm, setSendForm] = useState({
        to: '',
        subject: '',
        body: '',
    });
    const [sendErrors, setSendErrors] = useState<Record<string, string>>({});
    const [sendLoading, setSendLoading] = useState(false);
    const hasAdditionalDiscount = !!invoice.items?.some((item) => (item.additional_discount || 0) > 0);

    const openSendDialog = () => {
        setSendForm({
            to: invoice.client?.email || '',
            subject: `${t('invoices.invoice')} ${invoice.invoice_number}`,
            body: t('invoices.email_default_body').replace(/\\n/g, '\n'),
        });
        setSendErrors({});
        setSendDialogOpen(true);
    };

    const submitSend = () => {
        setSendLoading(true);
        router.post(`/invoices/${invoice.id}/send`, sendForm, {
            preserveScroll: true,
            onSuccess: () => {
                setSendDialogOpen(false);
                setSendLoading(false);
            },
            onError: (errors) => {
                setSendErrors(errors);
                setSendLoading(false);
            },
        });
    };

    const agency = invoice.user?.agency;
    const bankAccount = invoice.user?.bank_accounts?.find(
        (acc) => acc.currency === invoice.currency && acc.is_default
    ) || invoice.user?.bank_accounts?.find(
        (acc) => acc.currency === invoice.currency
    ) || invoice.user?.bank_accounts?.find(
        (acc) => acc.is_default
    );

    return (
        <AppLayout>
            <Head title={`${t('invoices.invoice')} ${invoice.invoice_number}`} />

            <div className="max-w-4xl mx-auto">
                {/* Header */}
                <div className="mb-6">
                    <Button variant="ghost" size="sm" asChild className="mb-4">
                        <Link href="/invoices" className="flex items-center gap-2">
                            <ArrowLeft className="w-4 h-4" />
                            {t('invoices.back_to_list')}
                        </Link>
                    </Button>

                    <div className="flex items-center justify-between">
                        <div className="flex items-center gap-4">
                            <div className="w-12 h-12 bg-blue-100 rounded-xl flex items-center justify-center">
                                <FileText className="w-6 h-6 text-blue-600" />
                            </div>
                            <div>
                                <h1 className="text-2xl font-bold text-gray-900">
                                    {!isInvoice && <span className="mr-2 text-base font-semibold text-indigo-700">{docLabel(docType)}</span>}
                                    {invoice.invoice_number}
                                </h1>
                                <p className="text-sm text-gray-500">{invoice.client?.company || invoice.client?.name}</p>
                                {invoice.related && (
                                    <p className="text-xs text-gray-500">
                                        {t('documents.related_to')} <Link href={`/invoices/${invoice.related.id}`} className="text-indigo-600 hover:underline">{docLabel(invoice.related.document_type)} {invoice.related.invoice_number}</Link> {t('documents.from')} {formatDate(invoice.related.issue_date)}
                                    </p>
                                )}
                            </div>
                        </div>

                        <div className="flex items-center gap-2">
                            {stornoed && <Badge variant="destructive" className="text-sm px-3 py-1">{t('documents.stornoed')}</Badge>}
                            <Badge variant={statusVariants[invoice.status] || 'gray'} className="text-sm px-3 py-1">
                                {t(`invoices.status_${invoice.status}`)}
                            </Badge>
                        </div>
                    </div>
                </div>

                {/* Actions */}
                <div className="flex flex-wrap items-center gap-2 mb-6">
                    {isInvoice && !locked && <Button variant="outline" asChild={isActive} disabled={!isActive}>
                        {isActive ? (
                            <Link href={`/invoices/${invoice.id}/edit`} className="flex items-center gap-2">
                                <Pencil className="w-4 h-4" />
                                {t('invoices.edit_invoice')}
                            </Link>
                        ) : (
                            <span className="flex items-center gap-2">
                                <Pencil className="w-4 h-4" />
                                {t('invoices.edit_invoice')}
                            </span>
                        )}
                    </Button>}
                    {isInvoice && <Button variant="outline" asChild={isActive} disabled={!isActive}>
                        {isActive ? (
                            <Link href={`/invoices/${invoice.id}/duplicate`} className="flex items-center gap-2">
                                <Copy className="w-4 h-4" />
                                {t('invoices.duplicate')}
                            </Link>
                        ) : (
                            <span className="flex items-center gap-2">
                                <Copy className="w-4 h-4" />
                                {t('invoices.duplicate')}
                            </span>
                        )}
                    </Button>}
                    <Button variant="outline" onClick={() => setPreviewOpen(true)} className="flex items-center gap-2">
                        <Eye className="w-4 h-4" />
                        {t('invoices.preview')}
                    </Button>
                    <Button variant="outline" asChild>
                        <a href={`/invoices/${invoice.id}/pdf`} className="flex items-center gap-2">
                            <Download className="w-4 h-4" />
                            {t('invoices.download_pdf')}
                        </a>
                    </Button>
                    <Button variant="outline" asChild>
                        <a href={`/invoices/${invoice.id}/pdf/preview`} target="_blank" className="flex items-center gap-2">
                            <Printer className="w-4 h-4" />
                            {t('invoices.print_pdf')}
                        </a>
                    </Button>
                    <Button variant="outline" asChild>
                        <a href={`/invoices/${invoice.id}/output-calculation/preview`} target="_blank" rel="noopener noreferrer" className="flex items-center gap-2">
                            <Calculator className="w-4 h-4" />
                            {t('invoices.output_calculation')}
                        </a>
                    </Button>
                    {canStorno && isActive && (
                        <Button variant="outline" onClick={() => setStornoOpen(true)} className="flex items-center gap-2 text-red-700">
                            <Undo2 className="w-4 h-4" />
                            {t('documents.storno')}
                        </Button>
                    )}
                    {(isInvoice || docType === 'debit_note') && !stornoed && isActive && (
                        <>
                            <Button variant="outline" asChild>
                                <Link href={`/invoice-notes/create?type=credit_note&invoice=${invoice.id}`} className="flex items-center gap-2"><FileMinus className="w-4 h-4" />{t('documents.type_credit_note')}</Link>
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href={`/invoice-notes/create?type=debit_note&invoice=${invoice.id}`} className="flex items-center gap-2"><FilePlus className="w-4 h-4" />{t('documents.type_debit_note')}</Link>
                            </Button>
                        </>
                    )}
                    {/* TODO: Enable when email sending is implemented
                    <Button onClick={openSendDialog} disabled={!isActive} className="flex items-center gap-2">
                        <Send className="w-4 h-4" />
                        {t('invoices.send_invoice')}
                    </Button>
                    */}
                </div>

                {/* Preview Dialog */}
                <Dialog open={previewOpen} onOpenChange={setPreviewOpen}>
                    <DialogContent className="max-w-5xl max-h-[90vh] overflow-y-auto p-0">
                        <InvoicePreview
                            document={invoice}
                            type="invoice"
                            agency={agency}
                            bankAccount={bankAccount}
                            template={invoice.user?.invoice_template || 'classic'}
                        />
                    </DialogContent>
                </Dialog>

                <EFakturaCard invoice={invoice as unknown as EFakturaInvoice} />

                {locked && (
                    <div className="mb-6 flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        <Lock className="mt-0.5 h-4 w-4 shrink-0" />
                        <span>{t(docType === 'storno' ? 'documents.locked_storno' : stornoed ? 'documents.locked_stornoed' : 'documents.locked_hint')}</span>
                    </div>
                )}
                {invoice.reason_code && (
                    <p className="mb-4 text-sm text-gray-600">{t('documents.reason')}: {t(`documents.reason_${invoice.reason_code}`)}{invoice.reason ? ` — ${invoice.reason}` : ''}</p>
                )}
                {invoice.vat_regime && invoice.vat_regime !== 'standard' && (
                    <p className="mb-4 rounded-md bg-indigo-50 px-3 py-2 text-sm text-indigo-900">{t(`documents.regime_${invoice.vat_regime}_note`)}</p>
                )}
                {((invoice.related_documents ?? []).length > 0 || (invoice.advance_usages ?? []).length > 0) && (
                    <Card className="mb-6">
                        <CardHeader><CardTitle className="text-base">{t('documents.related_title')}</CardTitle></CardHeader>
                        <CardContent className="space-y-1 text-sm">
                            {(invoice.related_documents ?? []).map((d) => (
                                <div key={d.id} className="flex justify-between">
                                    <Link href={`/invoices/${d.id}`} className="text-indigo-600 hover:underline">{docLabel(d.document_type)} {d.invoice_number}</Link>
                                    <span className="text-gray-600">{formatDate(d.issue_date)} · {formatNumber(d.total ?? 0, 2)} {d.currency}</span>
                                </div>
                            ))}
                            {(invoice.advance_usages ?? []).map((u) => u.invoice && (
                                <div key={`u${u.id}`} className="flex justify-between">
                                    <span>{t('documents.advance_used_in')} <Link href={`/invoices/${u.invoice.id}`} className="text-indigo-600 hover:underline">{u.invoice.invoice_number}</Link></span>
                                    <span className="text-gray-600">{formatNumber(u.amount, 2)} {invoice.currency}</span>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                )}

                {/* Invoice Details */}
                <div className="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('invoices.invoice_details')}</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="flex justify-between text-sm">
                                <span className="text-gray-500">{t('invoices.invoice_number')}:</span>
                                <span className="font-medium">{invoice.invoice_number}</span>
                            </div>
                            <div className="flex justify-between text-sm">
                                <span className="text-gray-500">{t('invoices.issue_date')}:</span>
                                <span className="font-medium">{formatDate(invoice.issue_date)}</span>
                            </div>
                            <div className="flex justify-between text-sm">
                                <span className="text-gray-500">{t('invoices.due_date')}:</span>
                                <span className="font-medium">{formatDate(invoice.due_date)}</span>
                            </div>
                            <div className="flex justify-between text-sm">
                                <span className="text-gray-500">{t('invoices.currency')}:</span>
                                <span className="font-medium">{invoice.currency}</span>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('invoices.client_details')}</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="text-sm">
                                <span className="font-medium">{invoice.client?.company || invoice.client?.name}</span>
                            </div>
                            {invoice.client?.address && (
                                <div className="text-sm text-gray-600">
                                    {invoice.client.address}
                                    {invoice.client.city && `, ${invoice.client.city}`}
                                </div>
                            )}
                            {invoice.client?.email && (
                                <div className="text-sm text-gray-600">{invoice.client.email}</div>
                            )}
                            {invoice.client?.tax_number && (
                                <div className="text-sm text-gray-600">
                                    {t('invoices.tax_number')}: {invoice.client.tax_number}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>

                {/* Items */}
                <Card className="mb-6">
                    <CardHeader>
                        <CardTitle className="text-base">{t('invoices.items')}</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="w-1/2">{t('invoices.description')}</TableHead>
                                    <TableHead className="text-right">{t('invoices.quantity')}</TableHead>
                                    <TableHead className="text-right">{t('invoices.unit_price')}</TableHead>
                                    <TableHead className="text-right">{t('invoices.discount')}</TableHead>
                                    {hasAdditionalDiscount && <TableHead className="text-right">{t('invoices.additional_discount')}</TableHead>}
                                    <TableHead className="text-right">{t('invoices.tax_rate')}</TableHead>
                                    <TableHead className="text-right">{t('invoices.total')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {invoice.items?.map((item, index) => {
                                    const itemSubtotal = item.quantity * item.unit_price;
                                    const afterDiscount = itemSubtotal * (1 - (item.discount || 0) / 100) * (1 - (item.additional_discount || 0) / 100);
                                    const itemTax = afterDiscount * (item.tax_rate / 100);
                                    const itemTotal = afterDiscount + itemTax;
                                    return (
                                        <TableRow key={index}>
                                            <TableCell>{item.description}</TableCell>
                                            <TableCell className="text-right">{formatNumber(item.quantity, 2)}</TableCell>
                                            <TableCell className="text-right">{formatNumber(item.unit_price, 2)}</TableCell>
                                            <TableCell className="text-right">{Number(item.discount || 0).toFixed(0)}%</TableCell>
                                            {hasAdditionalDiscount && (
                                                <TableCell className="text-right">{item.additional_discount ? `${Number(item.additional_discount).toFixed(0)}%` : '-'}</TableCell>
                                            )}
                                            <TableCell className="text-right">{item.tax_rate}%</TableCell>
                                            <TableCell className="text-right font-medium">{formatNumber(itemTotal, 2)}</TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                            <TableFooter>
                                <TableRow>
                                    <TableCell colSpan={hasAdditionalDiscount ? 6 : 5} className="text-right font-medium">
                                        {t('invoices.subtotal')}:
                                    </TableCell>
                                    <TableCell className="text-right font-medium whitespace-nowrap">
                                        {formatNumber(invoice.subtotal, 2)} {invoice.currency}
                                    </TableCell>
                                </TableRow>
                                <TableRow>
                                    <TableCell colSpan={hasAdditionalDiscount ? 6 : 5} className="text-right font-medium">
                                        {t('invoices.tax')}:
                                    </TableCell>
                                    <TableCell className="text-right font-medium whitespace-nowrap">
                                        {formatNumber(invoice.tax_amount, 2)} {invoice.currency}
                                    </TableCell>
                                </TableRow>
                                <TableRow>
                                    <TableCell colSpan={hasAdditionalDiscount ? 6 : 5} className="text-right text-lg font-bold">
                                        {t('invoices.total')}:
                                    </TableCell>
                                    <TableCell className="text-right text-lg font-bold whitespace-nowrap">
                                        {formatNumber(invoice.total, invoice.currency === 'MKD' ? 0 : 2)} {invoice.currency}
                                    </TableCell>
                                </TableRow>
                                {(invoice.advances ?? []).map((a) => (
                                    <TableRow key={`adv${a.id}`}>
                                        <TableCell colSpan={hasAdditionalDiscount ? 6 : 5} className="text-right text-sm text-gray-600">
                                            {t('documents.advance_deducted')} {a.advance_invoice && <Link href={`/invoices/${a.advance_invoice.id}`} className="text-indigo-600 hover:underline">{a.advance_invoice.invoice_number}</Link>} ({t('documents.vat')} {formatNumber(a.tax, 2)}):
                                        </TableCell>
                                        <TableCell className="text-right text-sm whitespace-nowrap">-{formatNumber(a.amount, 2)} {invoice.currency}</TableCell>
                                    </TableRow>
                                ))}
                                {(invoice.advances ?? []).length > 0 && (
                                    <TableRow>
                                        <TableCell colSpan={hasAdditionalDiscount ? 6 : 5} className="text-right font-bold">{t('documents.payable')}:</TableCell>
                                        <TableCell className="text-right font-bold whitespace-nowrap">{formatNumber(payable, invoice.currency === 'MKD' ? 0 : 2)} {invoice.currency}</TableCell>
                                    </TableRow>
                                )}
                            </TableFooter>
                        </Table>
                    </CardContent>
                </Card>

                {/* Notes */}
                {invoice.notes && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('invoices.notes')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-sm text-gray-600 whitespace-pre-wrap">{invoice.notes}</p>
                        </CardContent>
                    </Card>
                )}
            </div>

            <Dialog open={stornoOpen} onOpenChange={setStornoOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('documents.storno_title', { number: invoice.invoice_number })}</DialogTitle>
                        <DialogDescription>{t('documents.storno_hint')}</DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3">
                        <div>
                            <Label>{t('invoices.issue_date')}</Label>
                            <Input type="date" className="mt-1" value={storno.date} onChange={(e) => setStorno({ ...storno, date: e.target.value })} />
                        </div>
                        <div>
                            <Label>{t('documents.reason')}</Label>
                            <select className="mt-1 h-9 w-full rounded-md border border-gray-200 bg-white px-2 text-sm" value={storno.reason_code} onChange={(e) => setStorno({ ...storno, reason_code: e.target.value })}>
                                {stornoReasons.map((r) => <option key={r.code} value={r.code}>{r.code} — {r.label}</option>)}
                            </select>
                        </div>
                        <div>
                            <Label>{t('documents.reason_comment')}{storno.reason_code === 'S-5' ? ' *' : ''}</Label>
                            <Textarea className="mt-1" rows={2} value={storno.reason} onChange={(e) => setStorno({ ...storno, reason: e.target.value })} />
                        </div>
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setStornoOpen(false)}>{t('general.cancel')}</Button>
                        <Button variant="destructive" onClick={submitStorno} disabled={storno.reason_code === 'S-5' && !storno.reason}>{t('documents.storno_confirm')}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* TODO: Send Email Dialog - Enable when email sending is implemented */}
        </AppLayout>
    );
}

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
import { ArrowLeft, Pencil, Copy, FileText, Printer, Eye, Download, Send, Calculator, Undo2, FileMinus, FilePlus, Lock, CheckCircle2, Wallet, MoreHorizontal, RotateCcw } from 'lucide-react';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import type { Invoice, Agency, BankAccount } from '@/types';
import { DateInput } from '@/Components/ui/date-input';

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
    openAmount: number;
    revertBlocker: string | null;
    stornoReasons: { code: string; label: string }[];
}

const statusVariants: Record<string, 'success' | 'info' | 'gray' | 'destructive' | 'warning'> = {
    draft: 'gray',
    sent: 'info',
    paid: 'success',
    overdue: 'warning',
    cancelled: 'destructive',
};

/** Денешен датум по локално (македонско) време, не UTC */
const localToday = () => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

export default function ShowInvoice({ invoice, locked, payable, openAmount = 0, revertBlocker = null, stornoReasons }: ShowInvoiceProps) {
    const { isActive } = useSubscription();
    const { t } = useTranslation();
    const [previewOpen, setPreviewOpen] = useState(false);
    const [stornoOpen, setStornoOpen] = useState(false);
    const [storno, setStorno] = useState({ date: localToday(), reason_code: 'S-1', reason: '' });
    const docType = invoice.document_type ?? 'invoice';
    const isDraft = invoice.status === 'draft';
    const canPay = !isDraft && invoice.status !== 'cancelled' && openAmount > 0.009;
    const [issueOpen, setIssueOpen] = useState(false);
    const [revertOpen, setRevertOpen] = useState(false);
    const [paymentOpen, setPaymentOpen] = useState(false);
    const [payment, setPayment] = useState({ amount: String(openAmount > 0 ? openAmount : ''), date: localToday(), note: '' });
    const [payErrors, setPayErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const post = (url: string, body: Record<string, unknown>, done: () => void) => {
        setBusy(true);
        router.post(url, body as never, {
            preserveScroll: true,
            onSuccess: () => {
                setPayErrors({});
                done();
            },
            onError: (e) => setPayErrors(e),
            onFinish: () => setBusy(false),
        });
    };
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

                {/* Акции: нацрт → „Издади“; издадена → „Евидентирај плаќање“; останатото во „Повеќе“ */}
                {isDraft && (
                    <div className="mb-4 flex items-start gap-2 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-700">
                        <FileText className="mt-0.5 h-4 w-4 shrink-0 text-gray-500" />
                        <span>{t('invoices.draft_banner')}</span>
                    </div>
                )}
                <div className="mb-6 flex flex-wrap items-center gap-2">
                    {isDraft && isInvoice && (
                        <>
                            <Button onClick={() => setIssueOpen(true)} disabled={!isActive} className="flex items-center gap-2">
                                <CheckCircle2 className="h-4 w-4" />
                                {t('invoices.issue')}
                            </Button>
                            <Button variant="outline" asChild={isActive} disabled={!isActive}>
                                {isActive ? (
                                    <Link href={`/invoices/${invoice.id}/edit`} className="flex items-center gap-2">
                                        <Pencil className="h-4 w-4" />
                                        {t('invoices.edit_invoice')}
                                    </Link>
                                ) : (
                                    <span className="flex items-center gap-2"><Pencil className="h-4 w-4" />{t('invoices.edit_invoice')}</span>
                                )}
                            </Button>
                        </>
                    )}
                    {canPay && (
                        <Button onClick={() => setPaymentOpen(true)} disabled={!isActive} className="flex items-center gap-2">
                            <Wallet className="h-4 w-4" />
                            {t('invoices.record_payment')}
                        </Button>
                    )}
                    <Button variant="outline" onClick={() => setPreviewOpen(true)} className="flex items-center gap-2">
                        <Eye className="h-4 w-4" />
                        {t('invoices.preview')}
                    </Button>
                    <Button variant="outline" asChild>
                        <a href={`/invoices/${invoice.id}/pdf`} className="flex items-center gap-2">
                            <Download className="h-4 w-4" />
                            {t('invoices.download_pdf')}
                        </a>
                    </Button>
                    <Button variant="outline" asChild>
                        <a href={`/invoices/${invoice.id}/pdf/preview`} target="_blank" rel="noopener noreferrer" className="flex items-center gap-2">
                            <Printer className="h-4 w-4" />
                            {t('invoices.print_pdf')}
                        </a>
                    </Button>
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button variant="outline" className="flex items-center gap-2">
                                <MoreHorizontal className="h-4 w-4" />
                                {t('invoices.more_actions')}
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="w-60">
                            {isInvoice && (
                                <DropdownMenuItem disabled={!isActive} onSelect={() => router.visit(`/invoices/${invoice.id}/duplicate`)}>
                                    <Copy className="mr-2 h-4 w-4" />
                                    {t('invoices.duplicate')}
                                </DropdownMenuItem>
                            )}
                            <DropdownMenuItem onSelect={() => window.open(`/invoices/${invoice.id}/output-calculation/preview`, '_blank', 'noopener')}>
                                <Calculator className="mr-2 h-4 w-4" />
                                {t('invoices.output_calculation')}
                            </DropdownMenuItem>
                            {!isDraft && (isInvoice || docType === 'debit_note') && !stornoed && (
                                <>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem disabled={!isActive} onSelect={() => router.visit(`/invoice-notes/create?type=credit_note&invoice=${invoice.id}`)}>
                                        <FileMinus className="mr-2 h-4 w-4" />
                                        {t('documents.type_credit_note')}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem disabled={!isActive} onSelect={() => router.visit(`/invoice-notes/create?type=debit_note&invoice=${invoice.id}`)}>
                                        <FilePlus className="mr-2 h-4 w-4" />
                                        {t('documents.type_debit_note')}
                                    </DropdownMenuItem>
                                </>
                            )}
                            {!isDraft && canStorno && (
                                <DropdownMenuItem disabled={!isActive} onSelect={() => setStornoOpen(true)} className="text-red-700 focus:text-red-700">
                                    <Undo2 className="mr-2 h-4 w-4" />
                                    {t('documents.storno')}
                                </DropdownMenuItem>
                            )}
                            {!isDraft && isInvoice && !revertBlocker && (
                                <>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem disabled={!isActive} onSelect={() => setRevertOpen(true)}>
                                        <RotateCcw className="mr-2 h-4 w-4" />
                                        {t('invoices.revert_to_draft')}
                                    </DropdownMenuItem>
                                </>
                            )}
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>

                {/* Потврда: издавање */}
                <Dialog open={issueOpen} onOpenChange={setIssueOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>{t('invoices.issue_confirm_title')}</DialogTitle>
                            <DialogDescription>{t('invoices.issue_confirm_desc')}</DialogDescription>
                        </DialogHeader>
                        <DialogFooter>
                            <Button variant="outline" onClick={() => setIssueOpen(false)}>{t('general.cancel')}</Button>
                            <Button loading={busy} onClick={() => post(`/invoices/${invoice.id}/issue`, {}, () => setIssueOpen(false))}>{t('invoices.issue')}</Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>

                {/* Потврда: враќање во нацрт */}
                <Dialog open={revertOpen} onOpenChange={setRevertOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>{t('invoices.revert_confirm_title')}</DialogTitle>
                            <DialogDescription>{t('invoices.revert_confirm_desc')}</DialogDescription>
                        </DialogHeader>
                        <DialogFooter>
                            <Button variant="outline" onClick={() => setRevertOpen(false)}>{t('general.cancel')}</Button>
                            <Button loading={busy} onClick={() => post(`/invoices/${invoice.id}/revert-to-draft`, {}, () => setRevertOpen(false))}>{t('invoices.revert_to_draft')}</Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>

                {/* Евидентирај плаќање */}
                <Dialog open={paymentOpen} onOpenChange={setPaymentOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>{t('invoices.payment_title')}</DialogTitle>
                            <DialogDescription>{t('invoices.payment_desc')}</DialogDescription>
                        </DialogHeader>
                        <div className="space-y-4">
                            <p className="text-sm text-gray-600">
                                {t('invoices.payment_open')}: <span className="font-semibold tabular-nums text-gray-900">{formatNumber(openAmount, 2)} {invoice.currency}</span>
                            </p>
                            <div className="grid grid-cols-2 gap-4">
                                <div>
                                    <Label htmlFor="pay-amount">{t('invoices.payment_amount')} *</Label>
                                    <Input id="pay-amount" type="text" inputMode="decimal" className="mt-1 text-right tabular-nums" value={payment.amount}
                                        onChange={(e) => setPayment({ ...payment, amount: e.target.value.replace(/[^0-9.,]/g, '') })} error={payErrors.amount} />
                                </div>
                                <div>
                                    <Label htmlFor="pay-date">{t('invoices.payment_date')} *</Label>
                                    <DateInput id="pay-date" className="mt-1" value={payment.date} onChange={(e) => setPayment({ ...payment, date: e.target.value })} error={payErrors.date} />
                                </div>
                            </div>
                            <div>
                                <Label htmlFor="pay-note">{t('invoices.payment_note')}</Label>
                                <Input id="pay-note" className="mt-1" value={payment.note} onChange={(e) => setPayment({ ...payment, note: e.target.value })} error={payErrors.note} />
                            </div>
                        </div>
                        <DialogFooter>
                            <Button variant="outline" onClick={() => setPaymentOpen(false)}>{t('general.cancel')}</Button>
                            <Button
                                loading={busy}
                                onClick={() =>
                                    post(`/invoices/${invoice.id}/payments`, { ...payment, amount: parseFloat(payment.amount.replace(',', '.')) || 0 }, () => setPaymentOpen(false))
                                }
                            >
                                {t('invoices.record_payment')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>

                {/* Преглед: вистинскиот PDF (истиот документ што се печати и праќа), не посебна копија */}
                <Dialog open={previewOpen} onOpenChange={setPreviewOpen}>
                    <DialogContent className="h-[90vh] max-w-5xl p-0">
                        <DialogTitle className="sr-only">{t('invoices.preview')}</DialogTitle>
                        {previewOpen && (
                            <iframe src={`/invoices/${invoice.id}/pdf/preview`} title={`${t('invoices.invoice')} ${invoice.invoice_number}`} className="h-full w-full rounded-lg" />
                        )}
                    </DialogContent>
                </Dialog>

                {/* е-Фактура само за издадена фактура */}
                {!isDraft && invoice.status !== 'cancelled' && <EFakturaCard invoice={invoice as unknown as EFakturaInvoice} />}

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
                            {(invoice as { supply_date?: string | null }).supply_date && (invoice as { supply_date?: string }).supply_date!.slice(0, 10) !== String(invoice.issue_date).slice(0, 10) && (
                                <div className="flex justify-between text-sm">
                                    <span className="text-gray-500">{t('invoices.supply_date')}:</span>
                                    <span className="font-medium">{formatDate((invoice as { supply_date?: string }).supply_date!)}</span>
                                </div>
                            )}
                            <div className="flex justify-between text-sm">
                                <span className="text-gray-500">{t('invoices.due_date')}:</span>
                                <span className="font-medium">{formatDate(invoice.due_date)}</span>
                            </div>
                            {!isDraft && invoice.status !== 'cancelled' && (
                                <div className="flex justify-between border-t pt-3 text-sm">
                                    <span className="text-gray-500">{t('invoices.open_amount')}:</span>
                                    <span className={openAmount > 0.009 ? 'font-semibold text-gray-900' : 'font-medium text-emerald-700'}>
                                        {formatNumber(openAmount, 2)} {invoice.currency}
                                    </span>
                                </div>
                            )}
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
                            <DateInput className="mt-1" value={storno.date} onChange={(e) => setStorno({ ...storno, date: e.target.value })} />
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

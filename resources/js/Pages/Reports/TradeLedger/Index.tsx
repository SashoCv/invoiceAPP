import { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Card, CardContent } from '@/Components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { Textarea } from '@/Components/ui/textarea';
import DeleteConfirmDialog from '@/Components/DeleteConfirmDialog';
import { useTranslation } from '@/hooks/use-translation';
import { formatNumber, formatDate } from '@/lib/utils';
import { Download, Plus, Pencil, Trash2, BookText } from 'lucide-react';
import { DateInput } from '@/Components/ui/date-input';

interface LedgerRow {
    type: 'carryover' | 'opening' | 'receipt' | 'surplus' | 'return' | 'issue' | 'shortage' | 'writeoff' | 'invoice' | 'shopify' | 'register' | 'leveling' | 'fiscal';
    row_no: number;
    date_iso: string;
    booking_date: string;
    doc_number: string;
    doc_date: string;
    purchase_value: number;
    sales_value: number;
    daily_turnover: number;
}

interface Totals {
    purchase_value: number;
    sales_value: number;
    daily_turnover: number;
    turnover_sales: number;
    turnover_non_goods: number;
    turnover_issues: number;
    turnover_shortages: number;
}

interface FiscalReport {
    id: number;
    date: string;
    mode: 'register' | 'day';
    report_number: string | null;
    fiscal_device: string | null;
    amount: number;
    gross_18: number;
    gross_10: number;
    gross_5: number;
    gross_0: number;
    cash: number;
    card: number;
    other: number;
    receipts: number | null;
    cost_center_id: number | null;
    notes: string | null;
}

const RATES = ['18', '10', '5', '0'] as const;
const emptyReport = (date: string) => ({
    date, mode: 'register', report_number: '', fiscal_device: '', amount: '', gross_18: '', gross_10: '', gross_5: '', gross_0: '',
    cash: '', card: '', other: '', receipts: '', cost_center_id: '', notes: '',
});

interface Props {
    rows: LedgerRow[];
    periodTotals: Totals;
    reports: FiscalReport[];
    costCenters: { id: number; code: string; name: string }[];
    filters: {
        date_from: string;
        date_to: string;
    };
}

const todayStr = () => new Date().toISOString().slice(0, 10);

export default function TradeLedgerIndex({ rows, periodTotals, reports, costCenters, filters }: Props) {
    const { t } = useTranslation();

    const [dateFrom, setDateFrom] = useState(filters.date_from);
    const [dateTo, setDateTo] = useState(filters.date_to);

    const applyFilters = (from: string, to: string) => {
        router.get('/trade-ledger', { date_from: from, date_to: to }, { preserveState: true, preserveScroll: true });
    };

    const setRange = (from: string, to: string) => {
        setDateFrom(from);
        setDateTo(to);
        applyFilters(from, to);
    };

    const quickToday = () => {
        const d = todayStr();
        setRange(d, d);
    };
    const quickMonth = () => {
        const now = new Date();
        const from = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-01`;
        setRange(from, todayStr());
    };
    const quickYear = () => {
        const now = new Date();
        setRange(`${now.getFullYear()}-01-01`, todayStr());
    };

    const exportUrl = `/trade-ledger/pdf?date_from=${dateFrom}&date_to=${dateTo}`;

    const typeLabel = (type: LedgerRow['type']) => t(`ledger.type_${type}`);

    // --- Fiscal report dialog ---
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<FiscalReport | null>(null);
    const [deleteReport, setDeleteReport] = useState<FiscalReport | null>(null);

    const form = useForm<Record<string, string>>(emptyReport(todayStr()));
    const num = (v: string) => parseFloat(v) || 0;
    const splitTotal = RATES.reduce((sum, r) => sum + num(form.data[`gross_${r}`]), 0);
    const zTotal = splitTotal > 0 ? splitTotal : num(form.data.amount);

    const openAdd = () => {
        setEditing(null);
        form.setData(emptyReport(dateTo || todayStr()));
        form.clearErrors();
        setDialogOpen(true);
    };

    const openEdit = (report: FiscalReport) => {
        setEditing(report);
        const str = (v: number | null | undefined) => (v ? String(v) : '');
        form.setData({
            date: report.date.slice(0, 10),
            mode: report.mode || 'register',
            report_number: report.report_number || '',
            fiscal_device: report.fiscal_device || '',
            amount: String(report.amount),
            gross_18: str(report.gross_18), gross_10: str(report.gross_10), gross_5: str(report.gross_5), gross_0: str(report.gross_0),
            cash: str(report.cash), card: str(report.card), other: str(report.other),
            receipts: report.receipts != null ? String(report.receipts) : '',
            cost_center_id: report.cost_center_id ? String(report.cost_center_id) : '',
            notes: report.notes || '',
        });
        form.clearErrors();
        setDialogOpen(true);
    };

    const submit = () => {
        const opts = {
            preserveScroll: true,
            onSuccess: () => setDialogOpen(false),
        };
        if (editing) {
            form.put(`/trade-ledger/reports/${editing.id}`, opts);
        } else {
            form.post('/trade-ledger/reports', opts);
        }
    };

    return (
        <AppLayout>
            <Head title={t('ledger.title')} />

            <div>
                {/* Header */}
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
                    <div>
                        <h1 className="text-2xl font-bold text-gray-900">{t('ledger.title')}</h1>
                        <p className="mt-1 text-sm text-gray-500">{t('ledger.subtitle')}</p>
                    </div>
                    <Button variant="outline" asChild>
                        <a href={exportUrl} target="_blank" rel="noopener noreferrer" className="flex items-center gap-2">
                            <Download className="w-4 h-4" />
                            {t('ledger.export_pdf')}
                        </a>
                    </Button>
                </div>

                {/* Filters */}
                <Card className="mb-6">
                    <CardContent className="pt-6">
                        <div className="flex flex-wrap items-end gap-3">
                            <div className="space-y-1">
                                <Label className="text-xs text-gray-500">{t('ledger.date_from')}</Label>
                                <DateInput value={dateFrom} max={dateTo} onChange={(e) => setDateFrom(e.target.value)} className="w-40 h-9" />
                            </div>
                            <div className="space-y-1">
                                <Label className="text-xs text-gray-500">{t('ledger.date_to')}</Label>
                                <DateInput value={dateTo} min={dateFrom} onChange={(e) => setDateTo(e.target.value)} className="w-40 h-9" />
                            </div>
                            <Button size="sm" className="h-9" onClick={() => applyFilters(dateFrom, dateTo)}>
                                {t('ledger.filter')}
                            </Button>
                            <div className="flex items-center gap-2 ml-auto">
                                <Button size="sm" variant="outline" className="h-9" onClick={quickToday}>{t('ledger.today')}</Button>
                                <Button size="sm" variant="outline" className="h-9" onClick={quickMonth}>{t('ledger.this_month')}</Button>
                                <Button size="sm" variant="outline" className="h-9" onClick={quickYear}>{t('ledger.this_year')}</Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                {/* Ledger table */}
                <Card className="mb-6">
                    <CardContent className="p-0 overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="w-[60px]">{t('ledger.row_no')}</TableHead>
                                    <TableHead>{t('ledger.booking_date')}</TableHead>
                                    <TableHead>{t('ledger.document')}</TableHead>
                                    <TableHead>{t('ledger.document_number')}</TableHead>
                                    <TableHead>{t('ledger.document_date')}</TableHead>
                                    <TableHead className="text-right">{t('ledger.purchase_value')}</TableHead>
                                    <TableHead className="text-right">{t('ledger.sales_value')}</TableHead>
                                    <TableHead className="text-right bg-indigo-50 border-l-2 border-indigo-200">{t('ledger.daily_turnover')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={8} className="text-center text-gray-400 py-10">
                                            {t('ledger.no_rows')}
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    rows.map((row) => {
                                        const isFiscal = row.type === 'fiscal';
                                        return (
                                            <TableRow key={row.row_no} className={isFiscal ? 'bg-indigo-50/60' : undefined}>
                                                <TableCell className={isFiscal ? 'text-indigo-500 font-semibold' : 'text-gray-500'}>{row.row_no}</TableCell>
                                                <TableCell className={isFiscal ? 'font-semibold text-indigo-900' : undefined}>{row.booking_date}</TableCell>
                                                <TableCell className={isFiscal ? 'font-bold text-indigo-900' : 'font-medium text-gray-900'}>{typeLabel(row.type)}</TableCell>
                                                <TableCell className={isFiscal ? 'font-semibold text-indigo-900' : 'text-gray-600'}>
                                                    {row.type === 'leveling' ? (
                                                        <a
                                                            href={`/trade-ledger/leveling/${row.date_iso}`}
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            className="text-indigo-600 hover:underline"
                                                            title={t('ledger.leveling_open')}
                                                        >
                                                            {row.doc_number}
                                                        </a>
                                                    ) : row.doc_number}
                                                </TableCell>
                                                <TableCell className={isFiscal ? 'font-semibold text-indigo-900' : undefined}>{row.doc_date}</TableCell>
                                                <TableCell className="text-right">{formatNumber(row.purchase_value, 2)}</TableCell>
                                                <TableCell className={`text-right ${row.sales_value < 0 ? 'text-red-600' : ''}`}>{formatNumber(row.sales_value, 2)}</TableCell>
                                                <TableCell
                                                    className={
                                                        isFiscal
                                                            ? 'text-right font-bold text-indigo-900 bg-indigo-100 border-l-2 border-indigo-200'
                                                            : 'text-right text-gray-500 bg-indigo-50/40 border-l-2 border-indigo-200'
                                                    }
                                                >
                                                    {formatNumber(row.daily_turnover, 2)}
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })
                                )}
                            </TableBody>
                            <tfoot className="bg-gray-50 font-semibold text-gray-900">
                                <TableRow>
                                    <TableCell colSpan={5} className="text-right">{t('ledger.period_total')}</TableCell>
                                    <TableCell className="text-right">{formatNumber(periodTotals.purchase_value, 2)}</TableCell>
                                    <TableCell className="text-right">{formatNumber(periodTotals.sales_value, 2)}</TableCell>
                                    <TableCell className="text-right bg-indigo-100 border-l-2 border-indigo-200">{formatNumber(periodTotals.daily_turnover, 2)}</TableCell>
                                </TableRow>
                                {[
                                    ['ledger.turnover_sales', periodTotals.turnover_sales],
                                    ['ledger.turnover_non_goods', periodTotals.turnover_non_goods],
                                    ['ledger.turnover_issues', periodTotals.turnover_issues],
                                    ['ledger.turnover_shortages', periodTotals.turnover_shortages],
                                ].map(([key, value]) => (
                                    <TableRow key={key as string} className="bg-white text-sm font-normal text-gray-600">
                                        <TableCell colSpan={7} className="text-right py-1.5">{t(key as string)}</TableCell>
                                        <TableCell className="text-right py-1.5 border-l-2 border-indigo-200">{formatNumber(value as number, 2)}</TableCell>
                                    </TableRow>
                                ))}
                            </tfoot>
                        </Table>
                    </CardContent>
                </Card>

                {/* Daily fiscal reports management */}
                <Card>
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between p-4 border-b">
                        <div>
                            <h3 className="font-semibold text-gray-900 flex items-center gap-2">
                                <BookText className="w-4 h-4" />
                                {t('ledger.fiscal_reports')}
                            </h3>
                            <p className="mt-1 text-xs text-gray-500 max-w-2xl">{t('ledger.fiscal_reports_hint')}</p>
                        </div>
                        <Button size="sm" onClick={openAdd} className="gap-1.5 shrink-0">
                            <Plus className="w-4 h-4" />
                            {t('ledger.add_fiscal_report')}
                        </Button>
                    </div>
                    <CardContent className="p-0">
                        {reports.length === 0 ? (
                            <div className="py-8 text-center text-sm text-gray-400">{t('ledger.no_fiscal_reports')}</div>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('ledger.fiscal_date')}</TableHead>
                                        <TableHead>{t('ledger.fiscal_number')}</TableHead>
                                        <TableHead>{t('fiscal.mode')}</TableHead>
                                        <TableHead className="text-right">{t('ledger.fiscal_amount')}</TableHead>
                                        <TableHead className="text-right">{t('fiscal.cash')}</TableHead>
                                        <TableHead className="text-right">{t('fiscal.card')}</TableHead>
                                        <TableHead>{t('ledger.fiscal_notes')}</TableHead>
                                        <TableHead className="w-[100px]" />
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {reports.map((report) => (
                                        <TableRow key={report.id}>
                                            <TableCell>{formatDate(report.date)}</TableCell>
                                            <TableCell className="text-gray-600">{report.report_number || '—'}{report.fiscal_device ? <span className="ml-1 text-xs text-gray-400">({report.fiscal_device})</span> : null}</TableCell>
                                            <TableCell className="text-xs text-gray-500">{t(`fiscal.mode_${report.mode || 'register'}`)}</TableCell>
                                            <TableCell className="text-right font-medium">{formatNumber(report.amount, 2)}</TableCell>
                                            <TableCell className="text-right text-gray-600">{report.mode === 'day' ? '—' : formatNumber(report.cash, 2)}</TableCell>
                                            <TableCell className="text-right text-gray-600">{report.mode === 'day' ? '—' : formatNumber(Number(report.card) + Number(report.other), 2)}</TableCell>
                                            <TableCell className="text-gray-500 max-w-[240px] truncate">{report.notes || '-'}</TableCell>
                                            <TableCell>
                                                <div className="flex items-center justify-end gap-1">
                                                    <Button variant="ghost" size="icon" className="h-8 w-8" onClick={() => openEdit(report)}>
                                                        <Pencil className="w-4 h-4" />
                                                    </Button>
                                                    <Button variant="ghost" size="icon" className="h-8 w-8 text-red-600 hover:text-red-700" onClick={() => setDeleteReport(report)}>
                                                        <Trash2 className="w-4 h-4" />
                                                    </Button>
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>
            </div>

            {/* Add/Edit fiscal report dialog */}
            <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{editing ? t('ledger.edit_fiscal_report') : t('ledger.add_fiscal_report')}</DialogTitle>
                    </DialogHeader>
                    <div className="space-y-4">
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <Label className="mb-1.5 block">{t('ledger.fiscal_date')}</Label>
                                <DateInput value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} />
                                {form.errors.date && <p className="text-sm text-red-600 mt-1">{form.errors.date}</p>}
                            </div>
                            <div>
                                <Label className="mb-1.5 block">{t('ledger.fiscal_number')}</Label>
                                <Input value={form.data.report_number} onChange={(e) => form.setData('report_number', e.target.value)} placeholder="6285" />
                            </div>
                        </div>
                        <div>
                            <Label className="mb-1.5 block">{t('fiscal.mode')}</Label>
                            <div className="grid grid-cols-2 gap-2">
                                {(['register', 'day'] as const).map((m) => (
                                    <button key={m} type="button" onClick={() => form.setData('mode', m)}
                                        className={`rounded-md border px-3 py-2 text-left text-xs ${form.data.mode === m ? 'border-indigo-500 bg-indigo-50 text-indigo-900' : 'border-gray-200 text-gray-600'}`}>
                                        <div className="font-medium">{t(`fiscal.mode_${m}`)}</div>
                                        <div className="mt-0.5 text-[11px] text-gray-500">{t(`fiscal.mode_${m}_hint`)}</div>
                                    </button>
                                ))}
                            </div>
                        </div>
                        {form.data.mode === 'register' && (
                            <>
                                <div>
                                    <Label className="mb-1.5 block">{t('fiscal.by_rate')}</Label>
                                    <div className="grid grid-cols-4 gap-2">
                                        {RATES.map((r) => (
                                            <div key={r}>
                                                <span className="text-[11px] text-gray-500">{r}%</span>
                                                <Input type="number" step="0.01" min="0" value={form.data[`gross_${r}`]} onChange={(e) => form.setData(`gross_${r}`, e.target.value)} />
                                            </div>
                                        ))}
                                    </div>
                                    <p className="mt-1 text-[11px] text-gray-500">{t('fiscal.by_rate_hint')}</p>
                                </div>
                                <div className="grid grid-cols-3 gap-2">
                                    {(['cash', 'card', 'other'] as const).map((k) => (
                                        <div key={k}>
                                            <span className="text-[11px] text-gray-500">{t(`fiscal.${k}`)}</span>
                                            <Input type="number" step="0.01" min="0" value={form.data[k]} onChange={(e) => form.setData(k, e.target.value)} />
                                        </div>
                                    ))}
                                </div>
                                {form.errors.cash && <p className="text-sm text-red-600">{form.errors.cash}</p>}
                                <div className="grid grid-cols-3 gap-2">
                                    <div>
                                        <span className="text-[11px] text-gray-500">{t('fiscal.device')}</span>
                                        <Input value={form.data.fiscal_device} onChange={(e) => form.setData('fiscal_device', e.target.value)} placeholder="ИБ 1234567" />
                                    </div>
                                    <div>
                                        <span className="text-[11px] text-gray-500">{t('fiscal.receipts')}</span>
                                        <Input type="number" min="0" value={form.data.receipts} onChange={(e) => form.setData('receipts', e.target.value)} />
                                    </div>
                                    {costCenters.length > 0 && (
                                        <div>
                                            <span className="text-[11px] text-gray-500">{t('cost_centers.single')}</span>
                                            <select className="h-9 w-full rounded-md border border-gray-200 bg-white px-2 text-sm" value={form.data.cost_center_id} onChange={(e) => form.setData('cost_center_id', e.target.value)}>
                                                <option value="">—</option>
                                                {costCenters.map((c) => <option key={c.id} value={c.id}>{c.code} {c.name}</option>)}
                                            </select>
                                        </div>
                                    )}
                                </div>
                            </>
                        )}
                        {(form.data.mode === 'day' || splitTotal === 0) && (
                            <div>
                                <Label className="mb-1.5 block">{t('ledger.fiscal_amount')}</Label>
                                <Input type="number" step="0.01" min="0" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} />
                            </div>
                        )}
                        {form.errors.amount && <p className="text-sm text-red-600 mt-1">{form.errors.amount}</p>}
                        <div className="flex justify-between rounded-md bg-gray-50 px-3 py-2 text-sm">
                            <span className="text-gray-600">{t('ledger.fiscal_amount')}</span>
                            <span className="font-semibold">{formatNumber(zTotal, 2)}</span>
                        </div>
                        <div>
                            <Label className="mb-1.5 block">{t('ledger.fiscal_notes')}</Label>
                            <Textarea value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} rows={2} />
                        </div>
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setDialogOpen(false)}>{t('general.cancel')}</Button>
                        <Button onClick={submit} disabled={form.processing || zTotal <= 0}>{t('general.save')}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <DeleteConfirmDialog
                open={!!deleteReport}
                onOpenChange={(open) => !open && setDeleteReport(null)}
                deleteUrl={deleteReport ? `/trade-ledger/reports/${deleteReport.id}` : ''}
                title={t('ledger.delete_fiscal_title')}
                description={t('ledger.delete_fiscal_confirm')}
            />
        </AppLayout>
    );
}

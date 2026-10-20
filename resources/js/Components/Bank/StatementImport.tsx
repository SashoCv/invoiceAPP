import { useState } from 'react';
import axios from 'axios';
import { Link, router } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import { AlertTriangle, CheckCircle2, FileUp, Sparkles, X } from 'lucide-react';

interface PreviewLine {
    date: string;
    type: 'income' | 'expense';
    amount: number;
    name: string | null;
    purpose: string | null;
    reference: string | null;
    duplicate: boolean;
}

interface CsvInfo {
    headers: string[];
    sample: string[][];
    mapping: Record<string, number | null>;
    signature: string;
    saved?: boolean;
}

interface Preview {
    token: string;
    file_name: string;
    ai_available: boolean;
    error: string | null;
    needs_ai?: boolean;
    format?: 'camt053' | 'mt940' | 'csv' | 'ai' | null;
    number?: string | null;
    date?: string | null;
    currency?: string | null;
    account?: string | null;
    bank_account_id?: number | null;
    opening?: number | null;
    closing?: number | null;
    total_in?: number;
    total_out?: number;
    balanced?: boolean | null;
    duplicates?: number;
    transactions?: PreviewLine[];
    csv?: CsvInfo | null;
    csv_fields?: string[];
}

interface Account { id: number; bank_name: string; account_number: string; currency: string }

const SHOWN = 50;

/**
 * Увоз на извод во два чекора: прочитај → преглед (со избор на колони за CSV и читање со AI
 * за непознати формати) → потврди. Ништо не се зачувува пред потврдата.
 */
export default function StatementImport({ bankAccounts }: { bankAccounts: Account[] }) {
    const { t } = useTranslation();
    const [file, setFile] = useState<File | null>(null);
    const [accountId, setAccountId] = useState('');
    const [preview, setPreview] = useState<Preview | null>(null);
    const [mapping, setMapping] = useState<Record<string, number | null> | null>(null);
    const [remember, setRemember] = useState(true);
    const [busy, setBusy] = useState<'read' | 'ai' | 'import' | null>(null);

    const request = async (data: Record<string, unknown>, kind: 'read' | 'ai') => {
        setBusy(kind);
        try {
            const form = new FormData();
            Object.entries(data).forEach(([k, v]) => {
                if (v === undefined || v === null || v === '') return;
                if (k === 'mapping') Object.entries(v as Record<string, number | null>).forEach(([f, i]) => form.append(`mapping[${f}]`, i === null ? '' : String(i)));
                else form.append(k, v instanceof File ? v : String(v));
            });
            const res = await axios.post<Preview>('/bank-statements/preview', form);
            setPreview(res.data);
            setMapping(res.data.csv?.mapping ?? null);
            if (!accountId && res.data.bank_account_id) setAccountId(String(res.data.bank_account_id));
        } catch (e) {
            const msg = axios.isAxiosError(e) ? e.response?.data?.message ?? e.message : String(e);
            setPreview({ token: '', file_name: file?.name ?? '', ai_available: false, error: msg });
        } finally {
            setBusy(null);
        }
    };

    const read = () => file && request({ file, bank_account_id: accountId }, 'read');
    const readWithAi = () => preview?.token && request({ token: preview.token, bank_account_id: accountId, use_ai: 1 }, 'ai');
    const applyColumns = () => preview?.token && mapping && request({ token: preview.token, bank_account_id: accountId, mapping }, 'read');
    const reset = () => { setPreview(null); setMapping(null); setFile(null); };

    const confirm = () => {
        if (!preview?.token) return;
        setBusy('import');
        router.post('/bank-statements/import', {
            token: preview.token,
            bank_account_id: accountId || null,
            save_mapping: preview.format === 'csv' && remember ? 1 : 0,
        }, { onFinish: () => setBusy(null) });
    };

    const lines = preview?.transactions ?? [];
    const newLines = lines.filter((l) => !l.duplicate).length;
    const mappingChanged = !!(preview?.csv && mapping && JSON.stringify(mapping) !== JSON.stringify(preview.csv.mapping));

    return (
        <section className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <header className="border-b border-gray-100 px-5 py-4">
                <h2 className="text-sm font-semibold text-gray-900">{t('bank.import')}</h2>
                <p className="mt-0.5 text-xs text-gray-500">{t('bank.import_hint')}</p>
                <p className="mt-0.5 text-xs text-gray-500">{t('bank.import_ai_hint')} {t('bank.api_hint')}</p>
            </header>

            <div className="flex flex-wrap items-end gap-3 px-5 py-4">
                <div className="w-full sm:w-auto">
                    <Label className="text-sm text-gray-700">{t('bank.file')}</Label>
                    <Input type="file" className="mt-1.5"
                        accept=".xml,.txt,.sta,.mt940,.940,.csv,.xlsx,.xls,.ods,.pdf,.png,.jpg,.jpeg"
                        onChange={(e) => { setFile(e.target.files?.[0] ?? null); setPreview(null); }} />
                </div>
                <div className="w-full sm:w-72">
                    <Label className="text-sm text-gray-700">{t('bank.account')}</Label>
                    <Select value={accountId || '__auto__'} onValueChange={(v) => setAccountId(v === '__auto__' ? '' : v)}>
                        <SelectTrigger className="mt-1.5"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="__auto__">{t('bank.account_auto')}</SelectItem>
                            {bankAccounts.map((a) => <SelectItem key={a.id} value={String(a.id)}>{a.bank_name} · {a.account_number} ({a.currency})</SelectItem>)}
                        </SelectContent>
                    </Select>
                </div>
                <Button type="button" onClick={read} disabled={!file || busy !== null} loading={busy === 'read' && !preview}>
                    <FileUp className="mr-1.5 h-4 w-4" />{t('bank.read_file')}
                </Button>
            </div>

            {preview && (
                <div className="border-t border-gray-100">
                    {/* Error / needs AI */}
                    {preview.error && (
                        <div className="space-y-3 px-5 py-4">
                            <p className="flex items-start gap-2 text-sm text-amber-800"><AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />{preview.error}</p>
                            <p className="text-xs text-gray-500">
                                {t('bank.manual_fallback')}{' '}
                                <Link href="/bank-transactions" className="font-medium text-blue-600 hover:text-blue-700">{t('bank.manual_entry')}</Link>
                            </p>
                            {preview.needs_ai && preview.token && (
                                preview.ai_available ? (
                                    <div className="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3">
                                        <p className="text-xs text-gray-600">{t('bank.ai_notice')}</p>
                                        <Button type="button" size="sm" className="mt-2" onClick={readWithAi} disabled={busy !== null} loading={busy === 'ai'}>
                                            <Sparkles className="mr-1.5 h-4 w-4" />{t('bank.read_with_ai')}
                                        </Button>
                                    </div>
                                ) : <p className="text-xs text-gray-500">{t('bank.ai_not_configured')}</p>
                            )}
                        </div>
                    )}

                    {/* CSV columns */}
                    {preview.csv && mapping && preview.csv_fields && (
                        <div className="border-b border-gray-100 px-5 py-4">
                            <div className="flex flex-wrap items-baseline justify-between gap-2">
                                <h3 className="text-sm font-medium text-gray-900">{t('bank.columns')}</h3>
                                <p className="text-xs text-gray-500">{preview.csv.saved ? t('bank.columns_saved') : t('bank.columns_hint')}</p>
                            </div>
                            <div className="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                                {preview.csv_fields.map((f) => (
                                    <div key={f}>
                                        <Label className="text-xs text-gray-500">{t(`bank.field_${f}`)}</Label>
                                        <Select value={mapping[f] === null || mapping[f] === undefined ? '__none__' : String(mapping[f])}
                                            onValueChange={(v) => setMapping({ ...mapping, [f]: v === '__none__' ? null : Number(v) })}>
                                            <SelectTrigger className="mt-1 h-9 text-sm"><SelectValue /></SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="__none__">{t('bank.col_none')}</SelectItem>
                                                {preview.csv!.headers.map((h, i) => (
                                                    <SelectItem key={i} value={String(i)}>{h || `#${i + 1}`}{preview.csv!.sample[0]?.[i] ? ` · ${String(preview.csv!.sample[0][i]).slice(0, 24)}` : ''}</SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                ))}
                            </div>
                            {(mappingChanged || preview.error) && (
                                <Button type="button" size="sm" variant="outline" className="mt-3" onClick={applyColumns} disabled={busy !== null} loading={busy === 'read'}>
                                    {t('bank.apply_columns')}
                                </Button>
                            )}
                        </div>
                    )}

                    {/* Preview */}
                    {!preview.error && (
                        <>
                            <div className="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                                <div>
                                    <h3 className="flex items-center gap-2 text-sm font-medium text-gray-900">
                                        {t('bank.preview_title')}
                                        {preview.format && <span className="rounded border border-gray-200 px-1.5 py-0.5 text-[11px] font-normal text-gray-600">{t(`bank.format_${preview.format}`)}</span>}
                                    </h3>
                                    <p className="mt-0.5 text-xs text-gray-500">
                                        {[preview.file_name, preview.number && `№ ${preview.number}`, preview.date && formatDate(preview.date), preview.account].filter(Boolean).join(' · ')}
                                    </p>
                                </div>
                                <button type="button" onClick={reset} className="text-gray-400 hover:text-gray-700" title={t('general.cancel')}><X className="h-4 w-4" /></button>
                            </div>

                            <div className="grid grid-cols-2 gap-px border-y border-gray-100 bg-gray-100 sm:grid-cols-4">
                                {[
                                    { label: t('bank.opening'), value: preview.opening },
                                    { label: t('bank.in'), value: preview.total_in },
                                    { label: t('bank.out'), value: preview.total_out },
                                    { label: t('bank.closing'), value: preview.closing },
                                ].map((k) => (
                                    <div key={k.label} className="bg-white px-5 py-3">
                                        <p className="text-xs text-gray-500">{k.label}</p>
                                        <p className="mt-0.5 text-base font-semibold tabular-nums text-gray-900">{k.value === null || k.value === undefined ? '—' : formatNumber(k.value, 2)}</p>
                                    </div>
                                ))}
                            </div>

                            <div className="space-y-1.5 px-5 py-3 text-xs">
                                {preview.balanced === true && <p className="flex items-center gap-1.5 text-emerald-700"><CheckCircle2 className="h-3.5 w-3.5" />{t('bank.balance_ok')}</p>}
                                {preview.balanced === false && <p className="flex items-center gap-1.5 text-red-600"><AlertTriangle className="h-3.5 w-3.5" />{t('bank.balance_bad')}</p>}
                                {!accountId && <p className="text-amber-700">{t('bank.account_not_detected')}</p>}
                                {!!preview.duplicates && <p className="text-gray-500">{t('bank.duplicates_note', { count: String(preview.duplicates) })}</p>}
                                {preview.format === 'ai' && <p className="text-gray-500">{t('bank.ai_notice')}</p>}
                            </div>

                            <div className="max-h-96 overflow-auto border-t border-gray-100">
                                <table className="w-full text-sm">
                                    <thead className="sticky top-0 bg-gray-50 text-xs text-gray-500">
                                        <tr>
                                            <th className="px-5 py-2 text-left font-medium">{t('bank.date')}</th>
                                            <th className="px-3 py-2 text-left font-medium">{t('bank.field_name')}</th>
                                            <th className="hidden px-3 py-2 text-left font-medium md:table-cell">{t('bank.field_purpose')}</th>
                                            <th className="px-5 py-2 text-right font-medium">{t('bank.amount')}</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100">
                                        {lines.slice(0, SHOWN).map((l, i) => (
                                            <tr key={i} className={cn(l.duplicate && 'text-gray-400')}>
                                                <td className="whitespace-nowrap px-5 py-2 tabular-nums">{formatDate(l.date)}</td>
                                                <td className="max-w-[220px] truncate px-3 py-2">
                                                    {l.name || '—'}
                                                    {l.duplicate && <span className="ml-1.5 rounded bg-gray-100 px-1 text-[10px]">{t('bank.already_imported')}</span>}
                                                </td>
                                                <td className="hidden max-w-[320px] truncate px-3 py-2 text-gray-500 md:table-cell">{l.purpose || l.reference || ''}</td>
                                                <td className={cn('whitespace-nowrap px-5 py-2 text-right font-medium tabular-nums', l.duplicate ? '' : l.type === 'income' ? 'text-emerald-700' : 'text-gray-900')}>
                                                    {l.type === 'income' ? '+' : '−'}{formatNumber(l.amount, 2)}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                                {lines.length > SHOWN && <p className="px-5 py-2 text-xs text-gray-500">{t('bank.more_lines', { count: String(lines.length - SHOWN) })}</p>}
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 bg-gray-50/70 px-5 py-3">
                                <div className="flex flex-wrap items-center gap-4">
                                    <span className="text-sm text-gray-600">{t('bank.lines', { count: String(lines.length) })}</span>
                                    {preview.format === 'csv' && !preview.csv?.saved && (
                                        <label className="flex items-center gap-2 text-xs text-gray-600">
                                            <input type="checkbox" checked={remember} onChange={(e) => setRemember(e.target.checked)} className="h-3.5 w-3.5 accent-blue-600" />
                                            {t('bank.remember_columns')}
                                        </label>
                                    )}
                                    {preview.format !== 'ai' && preview.ai_available && (
                                        <button type="button" onClick={readWithAi} disabled={busy !== null} className="flex items-center gap-1 text-xs text-gray-500 hover:text-gray-800">
                                            <Sparkles className="h-3.5 w-3.5" />{t('bank.read_with_ai')}
                                        </button>
                                    )}
                                </div>
                                <div className="flex items-center gap-2">
                                    <Button type="button" variant="ghost" onClick={reset}>{t('general.cancel')}</Button>
                                    <Button type="button" onClick={confirm} disabled={newLines === 0 || busy !== null} loading={busy === 'import'}>
                                        {newLines === 0 ? t('bank.nothing_new') : t('bank.confirm_import', { count: String(newLines) })}
                                    </Button>
                                </div>
                            </div>
                        </>
                    )}
                </div>
            )}
        </section>
    );
}

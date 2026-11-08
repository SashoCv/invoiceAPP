import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate, formatNumber } from '@/lib/utils';
import { AlertTriangle, FileSignature } from 'lucide-react';

export interface SuggestedPerson {
    transaction_id: number;
    date: string;
    name: string;
    account: string | null;
    client_id: number | null;
    has_embg: boolean;
    net: number;
    income_type_code: string | null;
    income_type_name: string | null;
    gross: number | null;
    tax: number | null;
    tax_matches_bank: boolean;
    tax_transaction_id: number | null;
    tax_paid: number | null;
    inferred_normalized_costs: number | null;
    contract_id: number | null;
}
export interface SuggestionGroup { folio: string; date: string; people: SuggestedPerson[]; tax_bank: number; tax_suggested: number }
export interface IncomeTypeOption { code: string; name: string; tax_rate: number; normalized_costs: number }

/**
 * „Исплати по договор на дело“ на изводот: исплатите со ист 22-цифрен број на е-ПДД, а без
 * пресметка во програмата, се нудат како нацрт-договори (лице, нето, вид приход).
 */
export default function ContractSuggestionsCard({ statementId, groups, incomeTypes }: { statementId: number; groups: SuggestionGroup[]; incomeTypes: IncomeTypeOption[] }) {
    const { t } = useTranslation();
    const all = groups.flatMap((g) => g.people);
    const [selected, setSelected] = useState<Record<number, boolean>>(Object.fromEntries(all.map((p) => [p.transaction_id, true])));
    const [types, setTypes] = useState<Record<number, string>>(Object.fromEntries(all.map((p) => [p.transaction_id, p.income_type_code ?? incomeTypes[0]?.code ?? ''])));
    const [busy, setBusy] = useState(false);

    // Данок од нето за избраниот вид (истата формула како на серверот, заокружено на денар)
    const taxFor = (net: number, code: string) => {
        const it = incomeTypes.find((x) => x.code === code);
        if (!it) return null;
        const rate = it.tax_rate / 100;
        const norm = it.normalized_costs / 100;
        const gross = Math.round(net / (1 - rate * (1 - norm)));
        return gross - Math.round(net);
    };

    const count = all.filter((p) => selected[p.transaction_id]).length;
    const submit = () => {
        setBusy(true);
        router.post(
            `/accounting/payroll/contracts/from-statement/${statementId}`,
            { rows: all.filter((p) => selected[p.transaction_id]).map((p) => ({ transaction_id: p.transaction_id, income_type_code: types[p.transaction_id] })) },
            { onFinish: () => setBusy(false) },
        );
    };

    return (
        <section className="mb-6 rounded-xl border border-blue-100 bg-white p-5 shadow-sm">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="flex items-center gap-2 text-base font-semibold text-gray-900">
                        <FileSignature className="h-4 w-4 text-blue-600" />
                        {t('payroll.suggest_title')}
                    </h2>
                    <p className="mt-0.5 max-w-3xl text-sm text-gray-500">{t('payroll.suggest_desc')}</p>
                </div>
                <Button onClick={submit} disabled={busy || count === 0} loading={busy}>
                    {t('payroll.suggest_create', { count })}
                </Button>
            </div>

            {groups.map((g) => {
                // Платениот данок на лицето (од истиот извод) е вистината; пресметка по видот само кога го нема
                const taxNow = g.people.reduce((s, p) => s + (p.tax_paid ?? taxFor(p.net, types[p.transaction_id]) ?? 0), 0);
                const taxOk = Math.abs(taxNow - g.tax_bank) <= 1 * g.people.length;
                return (
                    <div key={g.folio} className="mt-4 overflow-x-auto">
                        <p className="mb-2 text-xs text-gray-500">
                            {t('payroll.suggest_folio')}: <span className="font-mono">{g.folio}</span> · {formatDate(g.date)}
                        </p>
                        <table className="w-full min-w-[640px] text-sm">
                            <thead>
                                <tr className="border-b text-left text-xs uppercase tracking-wide text-gray-500">
                                    <th className="w-8 py-2" />
                                    <th className="py-2">{t('payroll.suggest_person')}</th>
                                    <th className="py-2 text-right">{t('payroll.net')}</th>
                                    <th className="py-2">{t('payroll.income_type')}</th>
                                    <th className="py-2 text-right">{t('payroll.tax')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {g.people.map((p) => {
                                    const tax = p.tax_paid ?? taxFor(p.net, types[p.transaction_id]);
                                    return (
                                        <tr key={p.transaction_id} className="border-b border-gray-100 align-top">
                                            <td className="py-2">
                                                <Checkbox
                                                    checked={!!selected[p.transaction_id]}
                                                    onCheckedChange={(v) => setSelected({ ...selected, [p.transaction_id]: v === true })}
                                                    aria-label={p.name}
                                                />
                                            </td>
                                            <td className="py-2">
                                                <div className="font-medium text-gray-900">{p.name}</div>
                                                <div className="text-xs text-gray-500">
                                                    {p.account}
                                                    {!p.client_id && <span className="ml-2 rounded bg-blue-50 px-1.5 py-0.5 text-blue-700">{t('payroll.suggest_new_person')}</span>}
                                                    {p.client_id && !p.has_embg && <span className="ml-2 rounded bg-amber-50 px-1.5 py-0.5 text-amber-700">{t('payroll.suggest_no_embg')}</span>}
                                                </div>
                                            </td>
                                            <td className="py-2 text-right tabular-nums">{formatNumber(p.net, 2)}</td>
                                            <td className="py-2">
                                                <select
                                                    className="h-9 w-full max-w-xs rounded-md border border-gray-200 bg-white px-2 text-sm"
                                                    value={types[p.transaction_id]}
                                                    onChange={(e) => setTypes({ ...types, [p.transaction_id]: e.target.value })}
                                                >
                                                    {incomeTypes.map((it) => (
                                                        <option key={it.code} value={it.code}>
                                                            {it.code} · {it.tax_rate}%{it.normalized_costs ? `, ${it.normalized_costs}% ${t('payroll.normalized_short')}` : ''} — {it.name}
                                                        </option>
                                                    ))}
                                                </select>
                                                {p.inferred_normalized_costs !== null && (
                                                    <div className="mt-1 max-w-xs text-xs text-amber-700">
                                                        {t('payroll.suggest_inferred_norm', { tax: formatNumber(p.tax_paid ?? 0, 0), norm: p.inferred_normalized_costs })}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="py-2 text-right tabular-nums">{tax !== null ? formatNumber(tax, 0) : '—'}</td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                        <p className={cn('mt-2 flex items-center gap-1.5 text-xs', taxOk ? 'text-emerald-700' : 'text-amber-700')}>
                            {!taxOk && <AlertTriangle className="h-3.5 w-3.5" />}
                            {t(taxOk ? 'payroll.suggest_tax_ok' : 'payroll.suggest_tax_diff', { bank: formatNumber(g.tax_bank, 0), calc: formatNumber(taxNow, 0) })}
                        </p>
                    </div>
                );
            })}
        </section>
    );
}

<?php

namespace App\Services\Bank;

use App\Models\BankTransaction;

/**
 * Што недостасува за ставка од извод за да биде книговодствено „покриена“:
 *  - трошок / плаќање со картичка без влезна фактура → фискална сметка или фактура од продавачот;
 *  - непознато плаќање → да се поврзе со влезна фактура или да се означи видот;
 *  - уплата од купувач без фактура → да се издаде (или поврзе) фактура;
 *  - исплата до лице без е-ПДД → договор на дело и е-ПДД пресметка;
 *  - уплата до буџет препознаена само по текст → да се потврди видот на данокот.
 * Корисникот ги решава, сметководителот само проверува.
 */
class DocumentCheck
{
    /** Ставки што не бараат документ (сопствени преноси, заеми, сопственик, провизии…) */
    private const NO_DOCUMENT = ['card_settlement', 'bank_fee', 'transfer', 'loan', 'owner', 'salary', 'travel', 'vat', 'payroll_taxes', 'profit_tax'];

    /** @var array<string, bool> ДДВ обврзник на датумот, по корисник и ден */
    private static array $payer = [];

    private static function payer(BankTransaction $tx): bool
    {
        $key = $tx->user_id . '|' . $tx->date?->toDateString();

        return self::$payer[$key] ??= \App\Services\Accounting\VatService::isPayerOn(
            \App\Models\Agency::where('user_id', $tx->user_id)->first(), $tx->date
        );
    }

    /**
     * @param array{tax: float, net: float, name: string}|null $pair  исплата ↔ данок по е-ПДД од истиот извод
     * @return array{code: string, level: string, params?: array}|null
     */
    public static function for(BankTransaction $tx, ?float $allocated = null, ?array $pair = null): ?array
    {
        if ($tx->match_status === 'ignored') {
            return null;
        }
        $allocated ??= (float) $tx->allocations()->sum('amount');
        $covered = $allocated >= (float) $tx->amount - 0.5;
        if ($covered || $tx->document_path) {
            return null;
        }
        $category = $tx->category;
        // Уплата до буџет препознаена само по текстот — да се потврди видот (ДДВ, придонеси, добивка)
        if (in_array($category, ['vat', 'payroll_taxes', 'profit_tax'], true) && $tx->match_status === 'suggested') {
            return ['code' => 'confirm_tax', 'level' => 'info'];
        }
        if (in_array($category, self::NO_DOCUMENT, true)) {
            return null;
        }

        $payer = self::payer($tx);
        if ($tx->type === 'income') {
            if (!$payer) {
                // Не-обврзник: уплатата без фактура не е во прагот за ДДВ — а е промет
                return ['code' => 'needs_invoice_np', 'level' => ($tx->match_status === 'suggested' || $category) ? 'info' : 'warning'];
            }
            // Уплата означена рачно (камата, поврат…) — само потсетник; без ознака — фактура до купувачот
            return ['code' => 'needs_invoice', 'level' => ($tx->match_status === 'suggested' || $category) ? 'info' : 'warning'];
        }

        // Исплата по е-ПДД (22-цифрен број во целта) или уплата до Трезор
        $pdd = app(\App\Services\Payroll\ContractSuggestions::class);
        if (!$category && $tx->match_status !== 'suggested') {
            if ($pdd->folio($tx)) {
                $treasury = $pdd->isTreasury($tx);
                if ($pair) {
                    // Данокот е платен во истиот извод — недостасува само пресметката во програмата
                    $params = ['tax' => number_format((float) $pair['tax'], 0, ',', '.'), 'net' => number_format($pair['net'], 0, ',', '.'), 'name' => $pair['name']];
                    if (!empty($pair['contract'])) {
                        return ['code' => 'pdd_contract_ready', 'level' => 'warning', 'params' => $params];
                    }

                    return ['code' => $treasury ? 'pdd_tax_for' : 'pdd_tax_paid', 'level' => 'warning', 'params' => $params];
                }

                return ['code' => $treasury ? 'needs_pdd_tax' : 'needs_pdd', 'level' => 'warning'];
            }
            if ($pdd->isTreasury($tx)) {
                return ['code' => 'confirm_tax', 'level' => 'warning'];
            }
        }

        return match (true) {
            in_array($category, ['card_purchase', 'expense', 'other'], true) => ['code' => $payer ? 'needs_receipt' : 'needs_receipt_np', 'level' => 'warning'],
            $category === 'payroll' => ['code' => 'needs_pdd', 'level' => 'warning'],
            $category === 'tax' => $tx->match_status === 'suggested' ? ['code' => 'confirm_tax', 'level' => 'info'] : null,
            $tx->match_status === 'suggested' => ['code' => 'confirm_match', 'level' => 'info'],
            default => ['code' => 'unknown_payment', 'level' => 'warning'],
        };
    }
}

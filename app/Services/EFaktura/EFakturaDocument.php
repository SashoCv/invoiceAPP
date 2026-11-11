<?php

namespace App\Services\EFaktura;

use App\Models\Invoice;
use App\Services\Accounting\VatService;
use App\Services\CurrencyConverter;

/**
 * е-Фактура: фактурата како JSON документ според упатството на УЈП
 * (efakturawiki.ujp.gov.mk — „УПАТСТВО за начинот на пополнување на елементите на Е-фактура“,
 * тип на документ 100 / 170 / 510). Формули за износи и заокружување се од спецификацијата:
 *  - ставки: до 4 децимали, без заокружување;
 *  - тотали и ДДВ по даночен индикатор: збир од незаокружени ставки, заокружено на 2 децимали (HALF_UP);
 *  - docGrossAmountR и docFinalAmount: цели броеви.
 */
class EFakturaDocument
{
    /** Даночна група / индикатор по стапка (шифрарник „Даночни групи“) */
    private const GROUPS = ['18' => 'DDV-A', '10' => 'DDV-V', '5' => 'DDV-B'];

    /** Пренесување на даночна обврска (чл. 32-а): даночен индикатор и напомена */
    private const REVERSE = [
        'reverse_construction' => ['DDV-11-A-G', 'Пренесување на даночна обврска согласно член 32-а став 1 точка 1 од ЗДДВ'],
        'reverse_waste' => ['DDV-11-A-О', 'Пренесување на даночна обврска согласно член 32-а став 1 точка 2 од ЗДДВ'],
    ];

    /** Тип на документ: по видот на документот, а за фактура според купувачот. Сторно го носи типот на основниот документ. */
    public static function docType(Invoice $invoice): array
    {
        if ($invoice->document_type === 'storno' && $invoice->related) {
            return self::docType($invoice->related);
        }
        $client = $invoice->client;

        return match (true) {
            $invoice->document_type === 'advance' => ['130', 'Авансна фактура'],
            $invoice->document_type === 'credit_note' => ['110', 'Книжно одобрение'],
            $invoice->document_type === 'debit_note' => ['120', 'Книжно задолжение'],
            (bool) $client?->is_foreign => ['510', 'Фактура за промет кон странско лице'],
            $client?->kind === 'individual' => ['170', 'Фактура кон физичко лице'],
            default => ['100', 'Фактура'],
        };
    }

    /** Купувачот е домашно правно лице со ЕДБ (назив и адреса се земаат од регистарот на УЈП) */
    public static function domesticCompanyBuyer(Invoice $invoice): bool
    {
        $c = $invoice->client;

        return $c && !$c->is_foreign && $c->kind !== 'individual' && self::tin($c->tax_number);
    }

    /**
     * @param array|null $sellerRegistry  податоци за продавачот од регистарот на УЈП (сервис companies) — назив и адреса мора да се исти
     * @param array|null $buyerRegistry   истото за купувачот
     */
    public function build(Invoice $invoice, ?array $sellerRegistry = null, ?array $buyerRegistry = null): array
    {
        $invoice->loadMissing(['items', 'client', 'branch', 'user.agency', 'related', 'advances.advanceInvoice']);
        $agency = $invoice->user->agency;
        $client = $invoice->client;
        $payer = VatService::isPayerOn($agency, $invoice->issue_date);
        [$docType, $docTypeName] = self::docType($invoice);
        $foreign = (bool) $client?->is_foreign;
        $storno = $invoice->document_type === 'storno';
        // Книжно одобрение: износите се позитивни (видот на документот кажува дека е намалување)
        $sign = $invoice->document_type === 'credit_note' ? -1 : 1;
        $reverse = self::REVERSE[$invoice->vat_regime] ?? null;
        $date = $invoice->issue_date->toDateString();
        $r2 = fn (float $v) => round($v, 2, PHP_ROUND_HALF_UP);
        $r4 = fn (float $v) => round($v, 4, PHP_ROUND_HALF_UP);

        // --- Ставки
        $items = [];
        $groups = [];
        $net = $discount = $vat = 0.0;
        foreach ($invoice->items->values() as $i => $it) {
            $qty = $sign * (float) $it->quantity;
            $orig = (float) $it->unit_price;
            $after = $orig * (1 - (float) $it->discount / 100) * (1 - (float) ($it->additional_discount ?? 0) / 100);
            $unitDisc = $orig - $after;
            [$rate, $group, $indicator] = $reverse ? [18, 'DDV-A', $reverse[0]] : $this->tax((float) $it->tax_rate, $payer, $foreign, $invoice->vat_exemption);
            // Пренесена обврска: стапката се наведува, ДДВ го пресметува примателот
            $unitVat = $reverse ? 0.0 : $after * $rate / 100;

            $line = [
                'docItemLineNo' => $i + 1,
                'docItemSku' => $it->code ?: null,
                'docItemSenderCode' => $it->code ?: ($it->article_id ? (string) $it->article_id : null),
                'docItemReceiverCode' => null,
                'docItemDesc' => mb_substr(trim(strip_tags($it->description)), 0, 300),
                'docItemMUnit' => mb_substr((string) ($it->article?->unit ?? 'парче'), 0, 10),
                'docItemQty' => $r4($qty),
                'docItemUnitOriginalPriceWoVat' => $r4($orig),
                'docItemUnitDiscountAmount' => $r4($unitDisc),
                'docItemUnitPriceWoVat' => $r4($after),
                'docItemUnitVat' => $r4($unitVat),
                'docItemVat' => $rate,
                'docItemVatGroup' => $group,
                'docItemTotalOriginalPriceWoVat' => $r4($qty * $orig),
                'docItemTotalPriceWoVat' => $r4($qty * $after),
                'docItemTotalVat' => $r4($qty * $unitVat),
                'docItemTotalPriceWVat' => $r4($qty * ($after + $unitVat)),
                'docItemTaxIndicator' => $indicator,
                'docItemDomesticProduct' => null,
            ];
            $items[] = $line;

            $net += $qty * $orig;
            $discount += $qty * $unitDisc;
            $vat += $qty * $unitVat;
            $key = $group . '|' . $indicator;
            $groups[$key] ??= ['group' => $group, 'indicator' => $indicator, 'rate' => $rate, 'base' => 0.0, 'vat' => 0.0];
            $groups[$key]['base'] += $qty * $after;
            $groups[$key]['vat'] += $qty * $unitVat;
        }

        $gross = ($net - $discount) + $vat;
        $grossR = (int) round($gross, 0, PHP_ROUND_HALF_UP);

        $notes = [
            'DDV-G' => 'ДДВ не е пресметан согласно член 51 став 3 од ЗДДВ',
            'DDV-7-I' => 'ДДВ не е пресметан согласно член 24 став 1 точка 1 од ЗДДВ',
            'DDV-10-14-2' => 'Прометот не е предмет на оданочување во земјата согласно член 2 и 14 став 2 од ЗДДВ',
        ] + ($reverse ? [$reverse[0] => $reverse[1]] : []);

        // Аванси одбиени во конечната фактура
        $avans = $invoice->advances;
        $avansAmount = (int) round((float) $avans->sum('amount'), 0, PHP_ROUND_HALF_UP);
        $lastAvans = $avans->sortBy(fn ($a) => $a->advanceInvoice?->issue_date)->last()?->advanceInvoice;

        // Референтни документи: основната фактура (сторно, одобрение, задолжение) и авансните фактури
        $references = [];
        if ($invoice->related) {
            $rel = $invoice->related;
            [$relType, $relName] = self::docType($rel);
            $references[] = $storno
                ? ['docTypeRef' => 'ST', 'docNameRef' => 'Сторно/Корекција', 'docDateRef' => $rel->issue_date->toDateString(), 'docNumberRef' => $rel->efaktura_id ?: $rel->invoice_number]
                : ['docTypeRef' => $relType, 'docNameRef' => $relName, 'docDateRef' => $rel->issue_date->toDateString(), 'docNumberRef' => $rel->efaktura_id ?: $rel->invoice_number];
        }
        foreach ($avans as $a) {
            if ($adv = $a->advanceInvoice) {
                $references[] = ['docTypeRef' => '130', 'docNameRef' => 'Авансна фактура', 'docDateRef' => $adv->issue_date->toDateString(), 'docNumberRef' => $adv->efaktura_id ?: $adv->invoice_number];
            }
        }
        $turnover = in_array($docType, ['110', '120', '130'], true) && !$storno ? null : $date;

        $rate = 1.0;
        if ($invoice->currency !== 'MKD') {
            $rate = (new CurrencyConverter())->getRate($invoice->currency, $date);
            if (!$rate) {
                // Никогаш 1 EUR = 1 ден. во документ до УЈП
                throw new \RuntimeException(__('efaktura.no_rate', ['currency' => $invoice->currency, 'date' => \Carbon\Carbon::parse($date)->format('d.m.Y')]));
            }
            $rate = (float) $rate;
        }

        $sellerTin = self::tin($agency?->tax_number);
        $buyerTin = self::tin($client?->tax_number);

        $document = [
            'header' => [
                'docStorno' => $storno ? 1 : 0,
                'docType' => $docType,
                'docTypeName' => $docTypeName,
                'docDate' => $date,
                'docDeliveryDate' => null,
                'docDelivery' => null,
                'docTurnoverDate' => $turnover,
                'docPeriodStartDate' => null,
                'docPeriodEndDate' => null,
                // Сторно го носи бројот на документот што се сторнира
                'docNumber' => mb_substr($storno && $invoice->related ? $invoice->related->invoice_number : $invoice->invoice_number, 0, 30),
                'docId' => (string) $invoice->id,
                'docNotes' => $invoice->notes ? mb_substr(strip_tags($invoice->notes), 0, 300) : null,
                'docHeader' => null,
                'docFooter' => null,
            ],
            'docReferences' => $references,
            'seller' => $this->party('seller', 'MK', $sellerTin, null, $payer ? 'МК' . $sellerTin : null,
                $sellerRegistry['name'] ?? $agency?->name, $sellerRegistry['address'] ?? self::address($agency?->address, $agency?->postal_code, $agency?->city),
                $agency?->phone, $agency?->email),
            'buyer' => $this->party('buyer', $foreign ? (self::countryCode($client?->country) ?? 'XX') : 'MK',
                $foreign || $client?->kind === 'individual' ? null : $buyerTin,
                $foreign ? ($client?->tax_number ?: null) : null,
                null,
                $buyerRegistry['name'] ?? ($client?->company ?: $client?->name),
                $buyerRegistry['address'] ?? self::address($client?->address, $client?->postal_code, $client?->city),
                $client?->phone, $client?->email),
            'docPayment' => [
                'docPaymentTypeCode' => 'P12',
                'docPaymentTypeDesc' => 'Плаќање преку банка',
                'docPaymentTypeDueDays' => $invoice->due_date ? (int) $invoice->issue_date->diffInDays($invoice->due_date) : null,
                'docPaymentTypeDueDate' => $invoice->due_date?->toDateString(),
                'docPaymentTerms' => null,
                'docPaymentNote' => 'Повикување на број: ' . $invoice->invoice_number,
                'docPaymentInterest' => null,
                'docPaymentDiscount' => null,
                'docCurrency' => $invoice->currency,
                'docCurrencyCode' => $invoice->currency,
                'docCurrencyDate' => $date,
                'docCurrencyExchRate' => round($rate, 4),
            ],
            'docItems' => $items,
            'docTotals' => [
                'docNetAmount' => $r2($net),
                'docDiscountAmount' => $r2($discount),
                'docNetAmountDisc' => $r2($net - $discount),
                'docVatAmount' => $r2($vat),
                'docGrossAmount' => $r2($gross),
                'docGrossAmountR' => $grossR,
                'docAvansDate' => $lastAvans?->issue_date?->toDateString(),
                'docAvansDesc' => $avans->isNotEmpty() ? mb_substr('Аванс по ' . $avans->map(fn ($a) => $a->advanceInvoice?->invoice_number)->filter()->implode(', '), 0, 100) : null,
                'docAvansAmount' => $avansAmount,
                'docFinalAmount' => $grossR - $avansAmount,
            ],
            'vatTotals' => array_values(array_map(fn ($g) => [
                'vatTaxIndicator' => $g['indicator'],
                'vatTaxIndicatorNote' => $notes[$g['indicator']] ?? '',
                'vatCode' => $g['group'],
                'vatPercent' => $g['rate'],
                'vatTaxableAmount' => $r2($g['base']),
                'vatAmount' => $r2($g['vat']),
                'vatTotalAmount' => $r2($g['base'] + $g['vat']),
            ], $groups)),
        ];

        if ($storno) {
            $document['voidReason'] = [
                'voidCode' => $invoice->reason_code ?: 'S-5',
                'voidReason' => __('documents.reason_' . ($invoice->reason_code ?: 'S-5'), [], 'mk'),
                'voidComment' => $invoice->reason ? mb_substr($invoice->reason, 0, 200) : null,
            ];
        }
        if (in_array($invoice->document_type, ['credit_note', 'debit_note'], true) && $invoice->reason_code) {
            $document['correctionReason'] = [
                'correctionReasonCode' => $invoice->reason_code,
                'correctionReason' => __('documents.reason_' . $invoice->reason_code, [], 'mk'),
                'correctionReasonComment' => $invoice->reason ? mb_substr($invoice->reason, 0, 200) : null,
            ];
        }

        return $document;
    }

    /** [стапка, даночна група, даночен индикатор] */
    private function tax(float $rate, bool $payer, bool $foreign, ?string $exemption = null): array
    {
        if (!$payer) {
            return [0, 'DDV-G', 'DDV-G'];   // не е ДДВ обврзник (чл. 51 ст. 3)
        }
        if ($foreign) {
            // извоз (чл. 24 ст. 1 т. 1) или услуга кон странски обврзник — место на промет во странство (чл. 14 ст. 2)
            return [0, 'DDV-G', \App\Models\Invoice::EXEMPTIONS[$exemption ?: 'export_goods'][1]];
        }
        $key = (string) (int) round($rate);

        return isset(self::GROUPS[$key]) ? [(int) $key, self::GROUPS[$key], self::GROUPS[$key]] : [0, 'DDV-G', 'DDV-8'];
    }

    private function party(string $prefix, string $countryCode, ?string $tin, ?string $foreignTin, ?string $vatNumber, ?string $name, array $address, ?string $contact, ?string $email): array
    {
        return [
            "{$prefix}CCode" => $countryCode,
            "{$prefix}CName" => $countryCode === 'MK' ? 'Северна Македонија' : $countryCode,
            "{$prefix}Tin" => $tin,
            "{$prefix}ForeignTin" => $foreignTin,
            "{$prefix}VatNumber" => $vatNumber,
            "{$prefix}Name" => mb_substr((string) $name, 0, 150),
            "{$prefix}Address" => $address,
            "{$prefix}Contact" => $contact ? mb_substr($contact, 0, 200) : null,
            "{$prefix}Email" => $email ? mb_substr($email, 0, 60) : null,
        ];
    }

    /** ЕДБ без префикс МК / MK и празни места */
    public static function tin(?string $taxNumber): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $taxNumber);

        return $digits !== '' ? $digits : null;
    }

    /** „Кеј 13 Ноември бр.14/1-37“ → улица и број (УЈП ги бара одделно) */
    public static function address(?string $address, ?string $zip, ?string $city): array
    {
        $address = trim((string) $address);
        $street = $address;
        $number = null;
        if (preg_match('/^(.*?)[\s,]*(?:бр\.?|br\.?|број)\s*(\S.*)$/iu', $address, $m)) {
            [$street, $number] = [trim($m[1], " ,"), trim($m[2])];
        } elseif (preg_match('/^(.*\D)\s+(\d[\w\/\-]*)$/u', $address, $m)) {
            [$street, $number] = [trim($m[1], " ,"), $m[2]];
        }

        return ['streetAddress' => $street ?: null, 'streetNumber' => $number, 'postalCode' => $zip ?: null, 'city' => $city ?: null];
    }

    private static function countryCode(?string $country): ?string
    {
        $c = mb_strtoupper(trim((string) $country));

        return preg_match('/^[A-Z]{2}$/', $c) ? $c : null;
    }
}

<?php

namespace App\Services\EFaktura;

use App\Models\Invoice;
use App\Services\Accounting\VatService;
use App\Services\StockValuationService;
use XMLWriter;

/**
 * е-Фактура: фактурата како UBL 2.1 XML (европски стандард EN 16931), структурата што ја
 * користат системите за е-фактурирање. Националните правила на УЈП (CIUS, потпис со
 * квалификуван сертификат, eID) се додаваат кога УЈП ќе ја објави техничката спецификација.
 */
class UblInvoice
{
    private const NS = 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';
    private const CAC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';
    private const CBC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';

    public function build(Invoice $invoice): string
    {
        $invoice->loadMissing(['items', 'client', 'branch', 'user.agency', 'user.bankAccounts']);
        $agency = $invoice->user->agency;
        $client = $invoice->client;
        $cur = $invoice->currency;
        $payer = VatService::isPayerOn($agency, $invoice->issue_date);
        $amt = fn ($n) => number_format((float) $n, 2, '.', '');

        $x = new XMLWriter();
        $x->openMemory();
        $x->setIndent(true);
        $x->startDocument('1.0', 'UTF-8');
        $x->startElementNs(null, 'Invoice', self::NS);
        $x->writeAttribute('xmlns:cac', self::CAC);
        $x->writeAttribute('xmlns:cbc', self::CBC);

        $x->writeElement('cbc:CustomizationID', 'urn:cen.eu:en16931:2017');
        $x->writeElement('cbc:ID', $invoice->invoice_number);
        $x->writeElement('cbc:IssueDate', $invoice->issue_date->toDateString());
        if ($invoice->due_date) {
            $x->writeElement('cbc:DueDate', $invoice->due_date->toDateString());
        }
        $x->writeElement('cbc:InvoiceTypeCode', '380');
        if (!$payer) {
            $x->writeElement('cbc:Note', 'Издавачот не е регистриран за ДДВ.');
        }
        $x->writeElement('cbc:DocumentCurrencyCode', $cur);
        $x->writeElement('cbc:BuyerReference', $invoice->invoice_number);

        $this->party($x, 'cac:AccountingSupplierParty', $agency?->name, $agency?->address, $agency?->city, $agency?->postal_code, $agency?->tax_number, $agency?->registration_number, $agency?->email);
        $this->party($x, 'cac:AccountingCustomerParty', $client?->company ?: $client?->name, $client?->address, $client?->city, $client?->postal_code, $client?->tax_number, $client?->registration_number, $client?->email, $client?->is_foreign ? null : 'MK');

        // Плаќање: трансакциска сметка и повикување на број
        $bank = $invoice->user->bankAccounts->firstWhere('currency', $cur) ?? $invoice->user->bankAccounts->first();
        $x->startElement('cac:PaymentMeans');
        $x->writeElement('cbc:PaymentMeansCode', '30');
        $x->writeElement('cbc:PaymentID', $invoice->invoice_number);
        if ($bank) {
            $x->startElement('cac:PayeeFinancialAccount');
            $x->writeElement('cbc:ID', $bank->iban ?: $bank->account_number);
            $x->writeElement('cbc:Name', $bank->bank_name);
            $x->endElement();
        }
        $x->endElement();

        // Ставки и ДДВ по стапка
        $byRate = [];
        $lines = [];
        foreach ($invoice->items as $i => $it) {
            $net = StockValuationService::invoiceLineBase((float) $it->quantity, (float) $it->unit_price, (float) $it->discount, (float) ($it->additional_discount ?? 0));
            $rate = $payer ? (float) $it->tax_rate : 0.0;
            $byRate[(string) $rate]['base'] = ($byRate[(string) $rate]['base'] ?? 0) + $net;
            $byRate[(string) $rate]['tax'] = ($byRate[(string) $rate]['tax'] ?? 0) + ($payer ? (float) $it->tax_amount : 0);
            $lines[] = [$i + 1, $it, $net, $rate];
        }
        $taxTotal = array_sum(array_column($byRate, 'tax'));
        $netTotal = array_sum(array_column($byRate, 'base'));

        $x->startElement('cac:TaxTotal');
        $this->money($x, 'cbc:TaxAmount', $amt($taxTotal), $cur);
        foreach ($byRate as $rate => $v) {
            $x->startElement('cac:TaxSubtotal');
            $this->money($x, 'cbc:TaxableAmount', $amt($v['base']), $cur);
            $this->money($x, 'cbc:TaxAmount', $amt($v['tax']), $cur);
            $this->taxCategory($x, 'cac:TaxCategory', (float) $rate, $payer, (bool) $client?->is_foreign);
            $x->endElement();
        }
        $x->endElement();

        $x->startElement('cac:LegalMonetaryTotal');
        $this->money($x, 'cbc:LineExtensionAmount', $amt($netTotal), $cur);
        $this->money($x, 'cbc:TaxExclusiveAmount', $amt($netTotal), $cur);
        $this->money($x, 'cbc:TaxInclusiveAmount', $amt($netTotal + $taxTotal), $cur);
        $rounding = round((float) $invoice->total - ($netTotal + $taxTotal), 2);
        if (abs($rounding) >= 0.01) {
            $this->money($x, 'cbc:PayableRoundingAmount', $amt($rounding), $cur);
        }
        $this->money($x, 'cbc:PayableAmount', $amt($invoice->total), $cur);
        $x->endElement();

        foreach ($lines as [$n, $it, $net, $rate]) {
            $x->startElement('cac:InvoiceLine');
            $x->writeElement('cbc:ID', (string) $n);
            $x->startElement('cbc:InvoicedQuantity');
            $x->writeAttribute('unitCode', 'C62');
            $x->text((string) $it->quantity);
            $x->endElement();
            $this->money($x, 'cbc:LineExtensionAmount', $amt($net), $cur);
            $x->startElement('cac:Item');
            $x->writeElement('cbc:Name', mb_substr(strip_tags($it->description), 0, 200));
            if ($it->code) {
                $x->startElement('cac:SellersItemIdentification');
                $x->writeElement('cbc:ID', $it->code);
                $x->endElement();
            }
            $this->taxCategory($x, 'cac:ClassifiedTaxCategory', $rate, $payer, (bool) $client?->is_foreign);
            $x->endElement();
            $x->startElement('cac:Price');
            $this->money($x, 'cbc:PriceAmount', number_format((float) $it->unit_price, 4, '.', ''), $cur);
            $x->endElement();
            $x->endElement();
        }

        $x->endElement();
        $x->endDocument();

        return $x->outputMemory();
    }

    private function party(XMLWriter $x, string $tag, ?string $name, ?string $street, ?string $city, ?string $zip, ?string $taxNumber, ?string $regNumber, ?string $email, ?string $country = 'MK'): void
    {
        $x->startElement($tag);
        $x->startElement('cac:Party');
        if ($taxNumber) {
            $x->startElement('cbc:EndpointID');
            $x->writeAttribute('schemeID', '9947'); // national tax identifier
            $x->text(preg_replace('/\s/', '', $taxNumber));
            $x->endElement();
        }
        $x->startElement('cac:PartyName');
        $x->writeElement('cbc:Name', (string) $name);
        $x->endElement();
        $x->startElement('cac:PostalAddress');
        $x->writeElement('cbc:StreetName', (string) $street);
        $x->writeElement('cbc:CityName', (string) $city);
        $x->writeElement('cbc:PostalZone', (string) $zip);
        $x->startElement('cac:Country');
        $x->writeElement('cbc:IdentificationCode', $country ?: 'MK');
        $x->endElement();
        $x->endElement();
        if ($taxNumber) {
            $x->startElement('cac:PartyTaxScheme');
            $x->writeElement('cbc:CompanyID', preg_replace('/\s/', '', $taxNumber));
            $x->startElement('cac:TaxScheme');
            $x->writeElement('cbc:ID', 'VAT');
            $x->endElement();
            $x->endElement();
        }
        $x->startElement('cac:PartyLegalEntity');
        $x->writeElement('cbc:RegistrationName', (string) $name);
        if ($regNumber) {
            $x->writeElement('cbc:CompanyID', $regNumber);
        }
        $x->endElement();
        if ($email) {
            $x->startElement('cac:Contact');
            $x->writeElement('cbc:ElectronicMail', $email);
            $x->endElement();
        }
        $x->endElement();
        $x->endElement();
    }

    private function taxCategory(XMLWriter $x, string $tag, float $rate, bool $payer, bool $export): void
    {
        $x->startElement($tag);
        $x->writeElement('cbc:ID', !$payer ? 'O' : ($export ? 'G' : ($rate > 0 ? 'S' : 'E')));
        $x->writeElement('cbc:Percent', number_format($rate, 2, '.', ''));
        $x->startElement('cac:TaxScheme');
        $x->writeElement('cbc:ID', 'VAT');
        $x->endElement();
        $x->endElement();
    }

    private function money(XMLWriter $x, string $tag, string $value, string $currency): void
    {
        $x->startElement($tag);
        $x->writeAttribute('currencyID', $currency);
        $x->text($value);
        $x->endElement();
    }
}

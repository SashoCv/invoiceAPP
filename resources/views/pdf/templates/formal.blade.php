{{-- Formal Template (DomPDF) - Traditional Macedonian invoice style --}}
@php
    $isOffer = $type === 'offer';
    $hasItemsFlag = $isOffer ? ($hasItems ?? true) : true;

    $itemsData = [];
    // Основица и ДДВ по вистинската стапка (18 / 10 / 5 / 0) — не само 5 и 18
    $byRate = [];
    $totalBase = 0;
    $totalWithVat = 0;
    $showAdditionalDiscount = $hasItemsFlag ? collect($items)->contains(fn($i) => ($i->additional_discount ?? 0) > 0) : false;

    if ($hasItemsFlag && count($items) > 0) {
        foreach ($items as $item) {
            $lineSubtotal = $item->quantity * $item->unit_price;
            $effDiscountPct = 1 - (1 - ($item->discount ?? 0) / 100) * (1 - ($item->additional_discount ?? 0) / 100);
            $lineDiscount = $lineSubtotal * $effDiscountPct;
            $lineBase = round($lineSubtotal - $lineDiscount, 2);
            $lineTax = round($lineBase * ($item->tax_rate / 100), 2);
            $lineTotal = $lineBase + $lineTax;

            $totalBase += $lineBase;
            $totalWithVat += $lineTotal;

            $r = (int) round((float) $item->tax_rate);
            $byRate[$r] ??= ['base' => 0, 'tax' => 0];
            $byRate[$r]['base'] += $lineBase;
            $byRate[$r]['tax'] += $lineTax;

            $itemsData[] = [
                'description' => $item->description,
                'code' => $item->code,
                'quantity' => $item->quantity,
                'qty_text' => doc_qty($item),
                'unit_price' => $item->unit_price,
                'discount' => $item->discount ?? 0,
                'additional_discount' => $item->additional_discount ?? 0,
                'discounted_price' => round($item->unit_price * (1 - $effDiscountPct), 2),
                'base' => $lineBase,
                'tax_rate' => $item->tax_rate,
                'tax' => $lineTax,
                'total' => $lineTotal,
            ];
        }
    }

    krsort($byRate);
    $totalTax = array_sum(array_column($byRate, 'tax'));
@endphp

{{-- Header --}}
<div class="header">
    <div class="header-left">
        @if($agency && $agency->logo)
            <img src="{{ public_path('storage/' . $agency->logo) }}" alt="Logo" style="max-height: 100px; max-width: 180px; margin-bottom: 5px;">
        @endif
    </div>
    <div class="header-right" style="text-align: right; font-size: 7pt;">
        @if($agency)
            <div style="font-weight: bold; font-size: 8pt; margin-bottom: 3px;">{{ $agency->name }}</div>
            @if($agency->address){{ $agency->address }} {{ $agency->city ?? '' }}@endif
            @if($agency->phone) {{ doc_label('Телефон:') }} {{ $agency->phone }}@endif
            @if($agency->email)<br>email: {{ $agency->email }}@endif
            @if($agency->tax_number)<br>{{ doc_label('ЕДБ:') }}{{ $agency->tax_number }}@endif
            @if($bankAccount)<br>{{ doc_label('Жиро сметка:') }} {{ $bankAccount->account_number }} {{ $bankAccount->bank_name }}@endif
        @endif
    </div>
</div>

{{-- Document title and client info --}}
<div style="display: table; width: 100%; margin-bottom: 15px;">
    <div style="display: table-cell; width: 50%; vertical-align: top;">
        <div style="font-weight: bold; margin-bottom: 3px;">{{ doc_label('До') }}</div>
        <div style="font-weight: bold;">{{ $client->company ?? $client->name }}</div>
        @if(!empty($branch))<div style="font-weight: bold;">{{ $branch->name }}</div>@endif
        @if(!empty($branch) && $branch->address)
            <div>{{ $branch->address }}</div>
            @if($branch->postal_code || $branch->city)<div>{{ $branch->postal_code }} {{ $branch->city }}</div>@endif
        @else
            @if($client->address)<div>{{ $client->address }}</div>@endif
            @if($client->postal_code || $client->city)<div>{{ $client->postal_code }} {{ $client->city }}</div>@endif
            @if($client->tax_number)<div>{{ doc_label('ЕДБ:') }} {{ $client->tax_number }}</div>@endif
        @endif
    </div>
    <div style="display: table-cell; width: 50%; vertical-align: top; text-align: right;">
        <div style="font-size: 16pt; font-weight: bold; margin-bottom: 8px;">{{ $docTitle }}</div>
        <table style="margin-left: auto; font-size: 7pt;">
            <tr>
                <td style="padding-right: 10px; font-weight: bold;">{{ doc_label('Сериски број') }}</td>
                <td style="font-weight: bold;">{{ $docNumber }}</td>
            </tr>
            <tr>
                <td style="padding-right: 10px;">{{ doc_label('Датум:') }}</td>
                <td style="font-weight: bold;">{{ $issueDate }}</td>
            </tr>
            <tr>
                <td style="padding-right: 10px;">{{ doc_label('Валута (рок):') }}</td>
                <td style="font-weight: bold;">{{ $dueDate ?? $issueDate }}</td>
            </tr>
        </table>
    </div>
</div>

{{-- Items Table --}}
@if($hasItemsFlag && count($items) > 0)
<table class="items-table" style="margin-bottom: 5px;">
    <thead>
        <tr>
            <th style="width: 3%; text-align: left; border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 6px 3px;">{{ doc_label('Рб') }}</th>
            <th style="width: 19%; text-align: left; border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 6px 3px;">{{ doc_label('Опис на артикал - услуга') }}</th>
            <th class="right" style="width: 6%; border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 6px 3px;">{{ doc_label('Кол.') }}</th>
            <th class="right" style="width: 9%; border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 6px 3px;">{{ doc_label('Цена') }}</th>
            <th class="right" style="width: 6%; border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 6px 3px;">{{ doc_label('Рабат') }}</th>
            @if($showAdditionalDiscount)<th class="right" style="width: 6%; border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 6px 3px;">{{ doc_label('Доп. попуст') }}</th>@endif
            <th class="right" style="width: 10%; border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 6px 3px;">{{ doc_label('Цена со рабат') }}</th>
            <th class="right" style="width: 11%; border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 6px 3px;">{{ doc_label('Износ без ДДВ') }}</th>
            <th style="width: 6%; text-align: center; border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 6px 3px;">{{ doc_label('ДДВ') }}</th>
            <th class="right" style="width: 11%; border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 6px 3px;">{{ doc_label('ДДВ износ') }}</th>
            <th class="right" style="width: 12%; border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 6px 3px;">{{ doc_label('Вкупно со ДДВ') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach($itemsData as $index => $item)
        <tr>
            <td style="padding: 5px 3px; border-bottom: 1px solid #ddd;">{{ $index + 1 }}.</td>
            <td style="padding: 5px 3px; border-bottom: 1px solid #ddd;">{{ $item['code'] ? '[' . $item['code'] . '] ' : '' }}{{ $item['description'] }}</td>
            <td class="right" style="padding: 5px 3px; border-bottom: 1px solid #ddd;">{{ $item['qty_text'] }}</td>
            <td class="right" style="padding: 5px 3px; border-bottom: 1px solid #ddd;">{{ number_format($item['unit_price'], 2, ',', '.') }}</td>
            <td class="right" style="padding: 5px 3px; border-bottom: 1px solid #ddd;">{{ number_format($item['discount'], 0) }}%</td>
            @if($showAdditionalDiscount)<td class="right" style="padding: 5px 3px; border-bottom: 1px solid #ddd;">{{ $item['additional_discount'] > 0 ? number_format($item['additional_discount'], 0) . '%' : '-' }}</td>@endif
            <td class="right" style="padding: 5px 3px; border-bottom: 1px solid #ddd;">{{ number_format($item['discounted_price'], 2, ',', '.') }}</td>
            <td class="right" style="padding: 5px 3px; border-bottom: 1px solid #ddd;">{{ number_format($item['base'], 2, ',', '.') }}</td>
            <td style="text-align: center; padding: 5px 3px; border-bottom: 1px solid #ddd;">{{ number_format($item['tax_rate'], 0) }}%</td>
            <td class="right" style="padding: 5px 3px; border-bottom: 1px solid #ddd;">{{ number_format($item['tax'], 2, ',', '.') }}</td>
            <td class="right" style="padding: 5px 3px; border-bottom: 1px solid #ddd;">{{ number_format($item['total'], 2, ',', '.') }}</td>
        </tr>
        @endforeach
    </tbody>
</table>

<div style="font-size: 6pt; font-style: italic; margin-bottom: 10px;">
    {{ doc_label('Заклучно со реден број') }} {{ count($itemsData) }}.
</div>

{{-- Total with VAT --}}
<div style="text-align: right; border-top: 1px solid #000; padding-top: 5px; margin-bottom: 15px;">
    <span style="font-weight: bold;">{{ doc_label('Вкупна цена со ДДВ:') }}</span>
    <span style="font-weight: bold; margin-left: 15px;">{{ number_format($totalWithVat, 2, ',', '.') }}</span>
</div>

{{-- Tax breakdown --}}
<div style="display: table; width: 100%; margin-top: 10px;">
    <div style="display: table-cell; width: 40%; vertical-align: bottom; font-size: 7pt;">
        <div style="margin-bottom: 3px;">
            <span style="font-weight: bold;">{{ doc_label('Рок за плаќање:') }}</span>
        </div>
        <div style="font-weight: bold;">
            @if($dueDate && $dueDate !== $issueDate)
                {{ $dueDate }}
            @else
                {{ doc_label('Веднаш') }}
            @endif
        </div>
    </div>
    <div style="display: table-cell; width: 60%; vertical-align: top;">
        <table style="width: 100%; font-size: 6pt; border-collapse: collapse;">
            @foreach($byRate as $r => $row)
            <tr style="border-bottom: 1px solid #000;{{ $loop->first ? ' border-top: 1px solid #000;' : '' }}">
                <td style="padding: 4px;">{{ doc_label('Осн.') }} {{ $r }}%:</td>
                <td style="padding: 4px; text-align: right;">{{ number_format($row['base'], 2, ',', '.') }}</td>
                <td style="padding: 4px;">{{ doc_label('ДДВ') }} {{ $r }}%:</td>
                <td style="padding: 4px; text-align: right;">{{ number_format($row['tax'], 2, ',', '.') }}</td>
                <td colspan="2"></td>
            </tr>
            @endforeach
            <tr style="border-bottom: 1px solid #000;">
                <td colspan="2"></td>
                <td style="padding: 4px; font-weight: bold;">{{ doc_label('Основа:') }}</td>
                <td style="padding: 4px; text-align: right; font-weight: bold;">{{ number_format($totalBase, 2, ',', '.') }}</td>
                <td style="padding: 4px; font-weight: bold;">{{ doc_label('ДДВ:') }}</td>
                <td style="padding: 4px; text-align: right; font-weight: bold;">{{ number_format($totalTax, 2, ',', '.') }}</td>
            </tr>
            <tr>
                <td colspan="4"></td>
                <td style="padding: 6px 4px; font-weight: bold; font-size: 7pt;">{{ $currency === 'MKD' ? doc_label('Вкупно за наплата денари:') : doc_label('Вкупно за наплата:') . ' (' . $currency . ')' }}</td>
                <td style="padding: 6px 4px; text-align: right; font-weight: bold; font-size: 7pt;">{{ number_format($totalWithVat, $totalDecimals, ',', '.') }}</td>
            </tr>
        </table>
    </div>
</div>
@endif

{{-- Notes --}}
@include('pdf.partials.legal', ['withRecap' => false, 'withSignature' => false, 'legalFont' => '7pt'])
@include('pdf.partials.foreign')
    @include('pdf.partials.efaktura')
@if($notes)
<div style="margin-top: 10px; font-size: 6pt;">
    <span style="font-weight: bold;">{{ doc_label('Забелешка:') }}</span> {{ $notes }}
</div>
@endif

{{-- Signatures --}}
<div style="display: table; width: 100%; margin-top: 60px; font-size: 7pt;">
    <div style="display: table-cell; width: 33%; text-align: center;">
        <div style="border-top: 1px solid #000; width: 150px; margin: 0 auto 5px;"></div>
        <div>{{ doc_label('Примил') }}</div>
    </div>
    <div style="display: table-cell; width: 33%; text-align: center;">
        <div style="border-top: 1px solid #000; width: 150px; margin: 0 auto 5px;"></div>
        <div>{{ doc_label('Фактурирал') }}</div>
    </div>
    <div style="display: table-cell; width: 33%; text-align: center;">
        <div style="border-top: 1px solid #000; width: 150px; margin: 0 auto 5px;"></div>
        <div>{{ doc_label('Овластено лице') }}</div>
        @if($agency && $agency->authorized_person)
            <div style="font-size: 8pt; font-weight: bold; margin-top: 2px;">{{ $agency->authorized_person }}</div>
        @endif
    </div>
</div>

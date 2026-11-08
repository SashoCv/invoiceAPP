{{-- Formal Template - Traditional Macedonian invoice style --}}
@php
    $isOffer = $type === 'offer';
    $hasItems = $isOffer ? ($hasItems ?? true) : true;

    // Calculate per-item breakdown
    $itemsData = [];
    // Основица и ДДВ по вистинската стапка (18 / 10 / 5 / 0) — не само 5 и 18
    $byRate = [];
    $totalBase = 0;
    $totalWithVat = 0;
    $showAdditionalDiscount = $hasItems ? collect($items)->contains(fn($i) => ($i->additional_discount ?? 0) > 0) : false;

    if ($hasItems && count($items) > 0) {
        foreach ($items as $item) {
            $lineSubtotal = $item->quantity * $item->unit_price;
            $effDiscountPct = 1 - (1 - ($item->discount ?? 0) / 100) * (1 - ($item->additional_discount ?? 0) / 100);
            $lineDiscount = $lineSubtotal * $effDiscountPct;
            $lineBase = round($lineSubtotal - $lineDiscount, 2); // {{ doc_label('Износ') }} (before VAT)
            $lineTax = round($lineBase * ($item->tax_rate / 100), 2);
            $lineTotal = $lineBase + $lineTax; // {{ doc_label('Вкупно') }} (with VAT)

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

<div class="p-8 text-[9px] leading-relaxed" style="font-family: 'Inter', system-ui, sans-serif; color: #111;">

    {{-- Header: Company info top-right --}}
    <div class="flex justify-between items-start mb-6">
        <div class="w-1/3">
            {{-- Logo placeholder --}}
            @if($agency && $agency->logo)
                <img src="{{ public_path('storage/' . $agency->logo) }}" alt="Logo" style="max-height: 100px; max-width: 180px; margin-bottom: 8px;">
            @endif
        </div>
        <div class="text-right text-[8px] leading-snug">
            @if($agency)
                <div class="font-bold text-[10px] mb-1">{{ $agency->name }}</div>
                @if($agency->address){{ $agency->address }} {{ $agency->city ?? '' }}@endif
                @if($agency->phone) {{ doc_label('Телефон:') }} {{ $agency->phone }}@endif
                @if($agency->email)<br>email: {{ $agency->email }}@endif
                @if($agency->tax_number)<br>{{ doc_label('ЕДБ:') }}{{ $agency->tax_number }}@endif
                @if($bankAccount)<br>{{ doc_label('Жиро сметка:') }} {{ $bankAccount->account_number }} {{ $bankAccount->bank_name }}@endif
            @endif
        </div>
    </div>

    {{-- Document title and info --}}
    <div class="flex justify-between items-start mb-6">
        {{-- Client info (До) --}}
        <div>
            <div class="font-bold mb-1">{{ doc_label('До') }}</div>
            <div class="font-bold">{{ $client->company ?? $client->name }}</div>
            @if(!empty($branch))<div class="font-semibold">{{ $branch->name }}</div>@endif
            @if(!empty($branch) && $branch->address)
                <div>{{ $branch->address }}</div>
                @if($branch->postal_code || $branch->city)<div>{{ $branch->postal_code }} {{ $branch->city }}</div>@endif
            @else
                @if($client->address)<div>{{ $client->address }}</div>@endif
                @if($client->postal_code || $client->city)<div>{{ $client->postal_code }} {{ $client->city }}</div>@endif
                @if($client->tax_number)<div>{{ doc_label('ЕДБ:') }} {{ $client->tax_number }}</div>@endif
            @endif
        </div>

        {{-- Document title + details --}}
        <div class="text-right">
            <div class="text-[20px] font-bold mb-2">{{ $docTitle }}</div>
            <table class="ml-auto text-[9px]">
                <tr>
                    <td class="pr-4 font-bold">{{ doc_label('Сериски број') }}</td>
                    <td class="font-bold">{{ $docNumber }}</td>
                </tr>
                <tr>
                    <td class="pr-4">{{ doc_label('Датум:') }}</td>
                    <td class="font-bold">{{ $issueDate }}</td>
                </tr>
                <tr>
                    <td class="pr-4">{{ doc_label('Валута (рок):') }}</td>
                    <td class="font-bold">{{ $dueDate ?? $issueDate }}</td>
                </tr>
            </table>
        </div>
    </div>

    {{-- Items Table --}}
    @if($hasItems && count($items) > 0)
    <table class="w-full border-collapse mb-1 text-[7px]">
        <thead>
            <tr class="border-t border-b border-black">
                <th class="text-left py-2 px-1 font-bold" style="width: 3%;">{{ doc_label('Рб') }}</th>
                <th class="text-left py-2 px-1 font-bold" style="width: 19%;">{{ doc_label('Опис на артикал - услуга') }}</th>
                <th class="text-right py-2 px-1 font-bold" style="width: 6%;">{{ doc_label('Кол.') }}</th>
                <th class="text-right py-2 px-1 font-bold" style="width: 9%;">{{ doc_label('Цена') }}</th>
                <th class="text-right py-2 px-1 font-bold" style="width: 6%;">{{ doc_label('Рабат') }}</th>
                @if($showAdditionalDiscount)<th class="text-right py-2 px-1 font-bold" style="width: 6%;">{{ doc_label('Доп. попуст') }}</th>@endif
                <th class="text-right py-2 px-1 font-bold" style="width: 10%;">{{ doc_label('Цена со рабат') }}</th>
                <th class="text-right py-2 px-1 font-bold" style="width: 11%;">{{ doc_label('Износ без ДДВ') }}</th>
                <th class="text-center py-2 px-1 font-bold" style="width: 6%;">{{ doc_label('ДДВ') }}</th>
                <th class="text-right py-2 px-1 font-bold" style="width: 11%;">{{ doc_label('ДДВ износ') }}</th>
                <th class="text-right py-2 px-1 font-bold" style="width: 12%;">{{ doc_label('Вкупно со ДДВ') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($itemsData as $index => $item)
            <tr class="border-b border-gray-300">
                <td class="py-2 px-1">{{ $index + 1 }}.</td>
                <td class="py-2 px-1">{{ $item['code'] ? '[' . $item['code'] . '] ' : '' }}{{ $item['description'] }}</td>
                <td class="py-2 px-1 text-right">{{ $item['qty_text'] }}</td>
                <td class="py-2 px-1 text-right">{{ number_format($item['unit_price'], 2, ',', '.') }}</td>
                <td class="py-2 px-1 text-right">{{ number_format($item['discount'], 0) }}%</td>
                @if($showAdditionalDiscount)<td class="py-2 px-1 text-right">{{ $item['additional_discount'] > 0 ? number_format($item['additional_discount'], 0) . '%' : '-' }}</td>@endif
                <td class="py-2 px-1 text-right">{{ number_format($item['discounted_price'], 2, ',', '.') }}</td>
                <td class="py-2 px-1 text-right">{{ number_format($item['base'], 2, ',', '.') }}</td>
                <td class="py-2 px-1 text-center">{{ number_format($item['tax_rate'], 0) }}%</td>
                <td class="py-2 px-1 text-right">{{ number_format($item['tax'], 2, ',', '.') }}</td>
                <td class="py-2 px-1 text-right">{{ number_format($item['total'], 2, ',', '.') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    {{-- Closing row number --}}
    <div class="text-[8px] mb-4 mt-2 italic">
        {{ doc_label('Заклучно со реден број') }} {{ count($itemsData) }}.
    </div>

    {{-- {{ doc_label('Вкупна цена') }} (total with VAT) --}}
    <div class="flex justify-end mb-3">
        <table class="text-[9px]">
            <tr class="border-t border-black">
                <td class="py-2 pr-6 font-bold">{{ doc_label('Вкупна цена со ДДВ:') }}</td>
                <td class="py-2 text-right font-bold">{{ number_format($totalWithVat, 2, ',', '.') }}</td>
            </tr>
        </table>
    </div>

    {{-- Tax breakdown and totals --}}
    <div class="flex justify-between items-end mt-4">
        {{-- Left: Payment terms + words --}}
        <div class="text-[8px]">
            <div class="mb-1">
                <span class="font-bold">{{ doc_label('Рок за плаќање:') }}</span>
            </div>
            <div class="font-bold">
                @if($dueDate && $dueDate !== $issueDate)
                    {{ $dueDate }}
                @else
                    {{ doc_label('Веднаш') }}
                @endif
            </div>
        </div>

        {{-- Right: Tax breakdown table --}}
        <div>
            <table class="text-[8px] border-collapse">
                @foreach($byRate as $r => $row)
                <tr class="border-b border-black {{ $loop->first ? 'border-t' : '' }}">
                    <td class="py-1 px-2">{{ doc_label('Осн.') }} {{ $r }}%:</td>
                    <td class="py-1 px-2 text-right">{{ number_format($row['base'], 2, ',', '.') }}</td>
                    <td class="py-1 px-2">{{ doc_label('ДДВ') }} {{ $r }}%:</td>
                    <td class="py-1 px-2 text-right">{{ number_format($row['tax'], 2, ',', '.') }}</td>
                    <td colspan="2"></td>
                </tr>
                @endforeach
                <tr class="border-b border-black">
                    <td colspan="2"></td>
                    <td class="py-1 px-2 font-bold">{{ doc_label('Основа:') }}</td>
                    <td class="py-1 px-2 text-right font-bold">{{ number_format($totalBase, 2, ',', '.') }}</td>
                    <td class="py-1 px-2 font-bold">{{ doc_label('ДДВ:') }}</td>
                    <td class="py-1 px-2 text-right font-bold">{{ number_format($totalTax, 2, ',', '.') }}</td>
                </tr>
                <tr>
                    <td colspan="4"></td>
                    <td class="py-2 px-2 font-bold text-[9px]">{{ $currency === 'MKD' ? doc_label('Вкупно за наплата денари:') : doc_label('Вкупно за наплата:') . ' (' . $currency . ')' }}</td>
                    <td class="py-2 px-2 text-right font-bold text-[9px]">{{ number_format($totalWithVat, $totalDecimals, ',', '.') }}</td>
                </tr>
            </table>
        </div>
    </div>
    @endif

    {{-- Offer Content (when no items) --}}
    @if($isOffer && !$hasItems && !empty($offerContent))
    <div class="mb-8 p-4 border border-gray-300">
        <div class="font-bold mb-2">{{ doc_label('Опис на понудата') }}</div>
        <div class="text-[8px] leading-relaxed prose prose-sm max-w-none">{!! $offerContent !!}</div>
    </div>
    @endif

    {{-- Notes --}}
    @include('pdf.partials.legal', ['withRecap' => false, 'withSignature' => false, 'legalFont' => '7pt'])
    @include('pdf.partials.foreign')
    @include('pdf.partials.efaktura')
    @if($notes)
    <div class="mt-4 mb-4 text-[8px]">
        <span class="font-bold">{{ doc_label('Забелешка:') }}</span> {{ $notes }}
    </div>
    @endif

    {{-- Signatures --}}
    <div class="flex justify-between mt-16 pt-4 text-[8px]">
        <div class="text-center">
            <div class="border-t border-black w-40 mb-1"></div>
            <div>{{ doc_label('Примил') }}</div>
        </div>
        <div class="text-center">
            <div class="border-t border-black w-40 mb-1"></div>
            <div>{{ doc_label('Фактурирал') }}</div>
        </div>
        <div class="text-center">
            <div class="border-t border-black w-40 mb-1"></div>
            <div>{{ doc_label('Овластено лице') }}</div>
            @if($agency && $agency->authorized_person)
                <div class="text-[8px] font-bold mt-0.5">{{ $agency->authorized_person }}</div>
            @endif
        </div>
    </div>
</div>

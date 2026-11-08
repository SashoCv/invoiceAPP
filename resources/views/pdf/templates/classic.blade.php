{{-- Classic Template --}}

{{-- Header --}}
<div class="header">
    <div class="header-left">
        @if($agency)
            <div class="company-name">{{ $agency->name }}</div>
            <div class="company-info">
                @if($agency->address){{ $agency->address }}<br>@endif
                @if($agency->postal_code || $agency->city){{ $agency->postal_code }} {{ $agency->city }}<br>@endif
                @if($agency->phone){{ doc_label('Тел:') }} {{ $agency->phone }}<br>@endif
                @if($agency->email)Email: {{ $agency->email }}<br>@endif
                @if($agency->tax_number){{ doc_label('ЕДБ:') }} {{ $agency->tax_number }}@endif
            </div>
        @endif
    </div>
    <div class="header-right">
        <div class="doc-title">{{ $docTitle }}</div>
        <div class="doc-number">{{ doc_label('Бр.') }} {{ $docNumber }}</div>
    </div>
</div>

{{-- Info Section --}}
<div class="info-section">
    <div class="info-left">
        <div class="section-title">{{ doc_label('Клиент') }}</div>
        <div class="client-name">{{ $client->company ?? $client->name }}</div>
        @if(!empty($branch))<div class="client-info" style="font-weight: bold;">{{ $branch->name }}</div>@endif
        <div class="client-info">
            @if(!empty($branch) && $branch->address){{ $branch->address }}<br>@if($branch->postal_code || $branch->city){{ $branch->postal_code }} {{ $branch->city }}<br>@endif
            @else
                @if($client->address){{ $client->address }}<br>@endif
                @if($client->postal_code || $client->city){{ $client->postal_code }} {{ $client->city }}<br>@endif
            @endif
            @if($client->tax_number){{ doc_label('ЕДБ:') }} {{ $client->tax_number }}@endif
        </div>
    </div>
    <div class="info-right">
        <div class="section-title">{{ doc_label('Детали') }}</div>
        <table class="details-table">
            <tr>
                <td class="label">{{ doc_label('Датум:') }}</td>
                <td class="value">{{ $issueDate }}</td>
            </tr>
            @if($dueDate)
            <tr>
                <td class="label">{{ $dueDateLabel }}:</td>
                <td class="value">{{ $dueDate }}</td>
            </tr>
            @endif
            <tr>
                <td class="label">{{ doc_label('Валута:') }}</td>
                <td class="value">{{ $currency }}</td>
            </tr>
        </table>
    </div>
</div>

{{-- Items Table --}}
@if(count($items) > 0)
@php $showAdditionalDiscount = collect($items)->contains(fn($i) => ($i->additional_discount ?? 0) > 0); @endphp
<table class="items-table">
    <thead>
        <tr>
            <th style="width: 26%;">{{ doc_label('Опис') }}</th>
            <th class="right" style="width: 8%;">{{ doc_label('Кол.') }}</th>
            <th class="right" style="width: 11%;">{{ doc_label('Цена') }}</th>
            <th class="right" style="width: 8%;">{{ doc_label('Рабат') }}</th>
            @if($showAdditionalDiscount)<th class="right" style="width: 8%;">{{ doc_label('Доп. попуст') }}</th>@endif
            <th class="right" style="width: 13%;">{{ doc_label('Цена со попуст') }}</th>
            <th class="right" style="width: 8%;">{{ doc_label('ДДВ') }}</th>
            <th class="right" style="width: 14%;">{{ doc_label('Вкупно') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach($items as $item)
        <tr>
            <td>{{ $item->code ? '[' . $item->code . '] ' : '' }}{{ $item->description }}</td>
            <td class="right">{{ doc_qty($item) }}</td>
            <td class="right">{{ number_format($item->unit_price, 2, ',', ' ') }}</td>
            @php $effDiscount = 1 - (1 - $item->discount / 100) * (1 - ($item->additional_discount ?? 0) / 100); @endphp
            <td class="right">{{ number_format($item->discount, 0) }}%</td>
            @if($showAdditionalDiscount)<td class="right">{{ ($item->additional_discount ?? 0) > 0 ? number_format($item->additional_discount, 0) . '%' : '-' }}</td>@endif
            <td class="right">{{ number_format($item->unit_price * (1 - $effDiscount), 2, ',', ' ') }}</td>
            <td class="right">{{ number_format($item->tax_rate, 0) }}%</td>
            <td class="right">{{ number_format($item->quantity * $item->unit_price * (1 - $effDiscount) * (1 + $item->tax_rate / 100), 2, ',', ' ') }}</td>
        </tr>
        @endforeach
    </tbody>
</table>
@endif

{{-- Totals --}}
@php
    $grossSubtotal = $items->sum(fn($i) => $i->quantity * $i->unit_price);
    $discountTotal = $grossSubtotal - $subtotal;
@endphp
<div class="totals">
    <div class="totals-row">
        <span class="label">{{ doc_label('Меѓузбир:') }}</span>
        <span class="value">{{ number_format($grossSubtotal, 2, ',', ' ') }} {{ $currencySymbol }}</span>
    </div>
    @if($discountTotal > 0)
    <div class="totals-row">
        <span class="label">{{ doc_label('Рабат:') }}</span>
        <span class="value">-{{ number_format($discountTotal, 2, ',', ' ') }} {{ $currencySymbol }}</span>
    </div>
    @endif
    <div class="totals-row">
        <span class="label">{{ doc_label('ДДВ:') }}</span>
        <span class="value">{{ number_format($taxAmount, 2, ',', ' ') }} {{ $currencySymbol }}</span>
    </div>
    <div class="totals-row total">
        <span class="label">{{ doc_label('ВКУПНО:') }}</span>
        <span class="value">{{ number_format($total, $totalDecimals, ',', ' ') }} {{ $currencySymbol }}</span>
    </div>
</div>

{{-- Bank Account --}}
@if($bankAccount && $type !== 'offer')
<div class="bank-section">
    <div class="section-title">{{ doc_label('Банкарска сметка') }}</div>
    <div class="bank-info">
        <div class="bank-name">{{ $bankAccount->bank_name }}</div>
        <div>{{ doc_label('Сметка:') }} {{ $bankAccount->account_number }}</div>
        @if($bankAccount->iban)<div>IBAN: {{ $bankAccount->iban }}</div>@endif
    </div>
</div>
@endif

{{-- Notes --}}
@include('pdf.partials.legal')
@include('pdf.partials.foreign')
    @include('pdf.partials.efaktura')
@if($notes)
<div class="notes-section">
    <div class="section-title">{{ doc_label('Забелешки') }}</div>
    <div class="notes-text">{{ $notes }}</div>
</div>
@endif

{{-- Footer --}}
@if($agency)
<div class="footer">
    {{ collect([$agency->name, $agency->website, $agency->email])->filter()->implode(' | ') }}
</div>
@endif

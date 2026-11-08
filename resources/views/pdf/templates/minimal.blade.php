{{-- Minimal Template --}}

{{-- Header --}}
<div class="header">
    <div class="header-left">
        @if($agency)
            <div class="company-name">{{ $agency->name }}</div>
            <div class="company-info">
                @if($agency->address){{ $agency->address }}<br>@endif
                @if($agency->city){{ $agency->city }}<br>@endif
                @if($agency->tax_number){{ doc_label('ЕДБ') }} {{ $agency->tax_number }}@endif
            </div>
        @endif
    </div>
    <div class="header-right">
        <div class="doc-label">{{ $docTitle }}</div>
        <div class="doc-number">{{ $docNumber }}</div>
    </div>
</div>

{{-- Info Section --}}
<div class="info-section">
    <div class="info-left">
        <div class="section-label">{{ doc_label('Клиент') }}</div>
        <div class="client-name">{{ $client->company ?? $client->name }}</div>
        @if(!empty($branch))<div class="client-info" style="font-weight: bold;">{{ $branch->name }}</div>@endif
        <div class="client-info">
            @if(!empty($branch) && $branch->address){{ $branch->address }}<br>@if($branch->city){{ $branch->city }}<br>@endif
            @else
                @if($client->address){{ $client->address }}<br>@endif
                @if($client->city){{ $client->city }}<br>@endif
            @endif
            @if($client->tax_number){{ doc_label('ЕДБ') }} {{ $client->tax_number }}@endif
        </div>
    </div>
    <div class="info-right">
        <div class="section-label">{{ doc_label('Датум') }}</div>
        <div class="client-name">{{ $issueDate }}</div>
        @if($dueDate)
        <div class="client-info">{{ $dueDateLabel }}: {{ $dueDate }}</div>
        @endif
    </div>
</div>

{{-- Items Table --}}
@if(count($items) > 0)
@php $showAdditionalDiscount = collect($items)->contains(fn($i) => ($i->additional_discount ?? 0) > 0); @endphp
<table class="items-table">
    <thead>
        <tr>
            <th style="width: 30%;">{{ doc_label('Опис') }}</th>
            <th class="right" style="width: 8%;">{{ doc_label('Кол.') }}</th>
            <th class="right" style="width: 13%;">{{ doc_label('Цена') }}</th>
            <th class="right" style="width: 9%;">{{ doc_label('Рабат') }}</th>
            @if($showAdditionalDiscount)<th class="right" style="width: 9%;">{{ doc_label('Доп. попуст') }}</th>@endif
            <th class="right" style="width: 14%;">{{ doc_label('Цена со попуст') }}</th>
            <th class="right" style="width: 16%;">{{ doc_label('Износ') }}</th>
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
        <span class="label">{{ doc_label('Меѓузбир') }}</span>
        <span class="value">{{ number_format($grossSubtotal, 2, ',', ' ') }}</span>
    </div>
    @if($discountTotal > 0)
    <div class="totals-row">
        <span class="label">{{ doc_label('Рабат') }}</span>
        <span class="value">-{{ number_format($discountTotal, 2, ',', ' ') }}</span>
    </div>
    @endif
    <div class="totals-row">
        <span class="label">{{ doc_label('ДДВ') }}</span>
        <span class="value">{{ number_format($taxAmount, 2, ',', ' ') }}</span>
    </div>
    <div class="totals-row total">
        <span class="label">{{ doc_label('Вкупно') }} {{ $currencySymbol }}</span>
        <span class="value">{{ number_format($total, $totalDecimals, ',', ' ') }}</span>
    </div>
</div>

{{-- Bank Account --}}
@if($bankAccount && $type !== 'offer')
<div style="margin-top: 30px; padding-top: 15px; border-top: 1px solid #e5e7eb;">
    <div class="section-label">{{ doc_label('Банкарска сметка') }}</div>
    <div style="font-size: 9pt; color: #9ca3af; margin-top: 8px;">
        {{ $bankAccount->bank_name }} · {{ $bankAccount->account_number }}
        @if($bankAccount->iban) · {{ $bankAccount->iban }}@endif
    </div>
</div>
@endif

{{-- Notes --}}
@include('pdf.partials.legal')
@include('pdf.partials.foreign')
    @include('pdf.partials.efaktura')
@if($notes)
<div style="margin-top: 20px;">
    <div class="section-label">{{ doc_label('Забелешки') }}</div>
    <div style="font-size: 9pt; color: #6b7280; margin-top: 8px; white-space: pre-wrap;">{{ $notes }}</div>
</div>
@endif

{{-- Footer --}}
@if($agency)
<div class="footer">
    {{ $agency->name }}
</div>
@endif

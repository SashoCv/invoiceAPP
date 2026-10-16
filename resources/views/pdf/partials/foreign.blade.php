{{-- Фактура кон странски купувач: основ за ослободување од ДДВ, противвредност во денари, SWIFT --}}
@if(!empty($foreign))
<div style="margin: 10px 0; padding: 8px 10px; border: 1px solid #e5e7eb; border-radius: 6px; font-size: 8.5pt; color: #374151;">
    @if(!empty($foreign['buyer']))<div style="margin-bottom: 3px;">{{ doc_label('Купувач:') }} {{ $foreign['buyer'] }}</div>@endif
    @if(!empty($foreign['note']))<div style="font-weight: bold; margin-bottom: 3px;">{{ $foreign['note'] }}</div>@endif
    @if(!empty($foreign['mkd']))
        <div>{{ doc_label('Противвредност во денари') }}: {{ number_format($foreign['mkd'], 2, ',', '.') }} {{ doc_label('ден.') }} ({{ doc_label('по курс на НБРМ') }} {{ number_format($foreign['rate'], 4, ',', '.') }} {{ $foreign['date'] }})</div>
    @endif
    @if(!empty($foreign['swift']))<div>SWIFT/BIC: {{ $foreign['swift'] }}@if(!empty($foreign['iban'])) · IBAN: {{ $foreign['iban'] }}@endif</div>@endif
</div>
@endif

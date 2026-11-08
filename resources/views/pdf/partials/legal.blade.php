{{--
    Задолжителни елементи на фактура (ЗДДВ чл. 53 ст. 10), заеднички за сите шаблони и двата PDF мотори:
    место и датум на промет, ДДВ број / ЕДБ и ЕМБС на издавачот, основица и ДДВ по стапка,
    денарска противвредност кај домашна фактура во девизи и потпис на овластеното лице.
    $withRecap = false кај шаблон што веќе има своја рекапитулација (Formal).
--}}
@if(!empty($legal) && $type === 'invoice')
@php $withRecap = $withRecap ?? true; $withSignature = $withSignature ?? true; @endphp
@if(!empty($legal['draft']))
<div style="margin: 10px 0; padding: 6px 10px; border: 1px solid #f59e0b; background: #fffbeb; color: #92400e; font-size: 9pt; font-weight: bold; text-align: center;">
    {{ doc_label('НАЦРТ — не е издадена фактура и нема важност на сметководствена исправа') }}
</div>
@endif
<div style="margin: 12px 0 6px; font-size: {{ $legalFont ?? '8.5pt' }}; color: #374151;">
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td style="vertical-align: top; padding: 0 12px 0 0;">
                @if($legal['place'])<div>{{ doc_label('Место на издавање:') }} <strong>{{ $legal['place'] }}</strong></div>@endif
                @if($legal['supplyDate'])<div>{{ doc_label('Датум на промет:') }} <strong>{{ $legal['supplyDate'] }}</strong></div>@endif
                @if($legal['vatNumber'])
                    <div>{{ doc_label('ДДВ број на издавачот:') }} <strong>{{ $legal['vatNumber'] }}</strong></div>
                @elseif($legal['taxNumber'])
                    <div>{{ doc_label('ЕДБ на издавачот:') }} <strong>{{ $legal['taxNumber'] }}</strong></div>
                @endif
                @if($legal['registrationNumber'])<div>{{ doc_label('ЕМБС:') }} {{ $legal['registrationNumber'] }}</div>@endif
                @if(!empty($legal['counter']))
                    <div style="margin-top: 4px;">
                        {{ doc_label('Противвредност во денари') }} ({{ doc_label('по курс на НБРМ') }} {{ number_format($legal['counter']['rate'], 4, ',', '.') }}, {{ $legal['counter']['date'] }}):
                        {{ doc_label('основица') }} {{ number_format($legal['counter']['base'], 2, ',', '.') }},
                        {{ doc_label('ДДВ') }} {{ number_format($legal['counter']['vat'], 2, ',', '.') }},
                        {{ doc_label('вкупно') }} {{ number_format($legal['counter']['total'], 2, ',', '.') }} {{ doc_label('ден.') }}
                    </div>
                @endif
            </td>
            @if($withRecap && $legal['payer'] && count($legal['byRate']) > 0)
            <td style="vertical-align: top; width: 46%;">
                <table style="width: 100%; border-collapse: collapse; font-size: 8pt;">
                    <thead>
                        <tr style="border-bottom: 1px solid #9ca3af;">
                            <th style="text-align: left; padding: 2px 4px;">{{ doc_label('Стапка') }}</th>
                            <th style="text-align: right; padding: 2px 4px;">{{ doc_label('Основица') }}</th>
                            <th style="text-align: right; padding: 2px 4px;">{{ doc_label('ДДВ') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($legal['byRate'] as $rate => $row)
                        <tr style="border-bottom: 1px solid #e5e7eb;">
                            <td style="padding: 2px 4px;">{{ $rate }}%</td>
                            <td style="text-align: right; padding: 2px 4px;">{{ number_format($row['base'], 2, ',', '.') }}</td>
                            <td style="text-align: right; padding: 2px 4px;">{{ number_format($row['vat'], 2, ',', '.') }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </td>
            @endif
        </tr>
    </table>
</div>
@if($withSignature)
<table style="width: 100%; margin-top: 28px; font-size: 8pt; color: #374151;">
    <tr>
        <td style="width: 40%; text-align: center;">
            <div style="border-top: 1px solid #6b7280; margin: 0 20px 3px;"></div>
            {{ doc_label('Примил') }}
        </td>
        <td></td>
        <td style="width: 40%; text-align: center;">
            <div style="border-top: 1px solid #6b7280; margin: 0 20px 3px;"></div>
            {{ doc_label('Овластено лице') }}@if($legal['authorizedPerson']): {{ $legal['authorizedPerson'] }}@endif
        </td>
    </tr>
</table>
@endif
@endif

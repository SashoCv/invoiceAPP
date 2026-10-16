{{-- е-Фактура: EUID и QR код за проверка кај УЈП (задолжително на документот по испраќање) --}}
@if(!empty($efaktura['euid']))
<div style="margin: 10px 0; padding: 8px 10px; border: 1px solid #c7d2fe; border-radius: 6px; display: table; width: 100%; font-family: DejaVu Sans, sans-serif;">
    @if(!empty($efaktura['qr']))
    <div style="display: table-cell; width: 90px; vertical-align: middle;">
        <img src="{{ $efaktura['qr'] }}" alt="QR" style="width: 82px; height: 82px;">
    </div>
    @endif
    <div style="display: table-cell; vertical-align: middle; font-size: 8pt; color: #374151;">
        <div style="font-weight: bold; color: #3730a3;">{{ doc_label('е-Фактура (УЈП)') }}</div>
        <div>EUID: {{ $efaktura['euid'] }}</div>
        @if(!empty($efaktura['received']))<div>{{ doc_label('Примена:') }} {{ $efaktura['received'] }}</div>@endif
        @if(!empty($efaktura['link']))<div style="color: #6b7280;">{{ $efaktura['link'] }}</div>@endif
    </div>
</div>
@endif

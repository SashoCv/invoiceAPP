<!DOCTYPE html>
<html lang="mk">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Платни листи {{ $run->period }}</title>
    @php $m = fn ($n) => number_format((float) $n, 0, ',', '.'); @endphp
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5pt; color: #111827; }
        .slip { margin: 18px 28px; border: 1px solid #6b7280; padding: 12px 16px; page-break-inside: avoid; }
        .top { display: table; width: 100%; margin-bottom: 8px; }
        .top > div { display: table-cell; vertical-align: top; }
        h2 { font-size: 11pt; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 2px 4px; border-bottom: 1px dotted #d1d5db; }
        .r { text-align: right; }
        tr.b td { font-weight: bold; border-top: 1px solid #111827; }
    </style>
</head>
<body>
@foreach($run->items as $i)
    <div class="slip">
        <div class="top">
            <div><strong>{{ $agency?->name }}</strong><br>ЕДБ {{ $agency?->tax_number }}</div>
            <div style="text-align: right;"><h2>ПЛАТНА ЛИСТА</h2>за {{ \Carbon\Carbon::createFromFormat('Y-m', $run->period)->format('m.Y') }} · исплата {{ $run->payment_date->format('d.m.Y') }}</div>
        </div>
        <table>
            <tr><td>Вработен</td><td class="r"><strong>{{ $i->employee->name }}</strong> · ЕМБГ {{ $i->employee->embg }}</td></tr>
            <tr><td>Работно место</td><td class="r">{{ $i->employee->position }}</td></tr>
            <tr><td>Часови</td><td class="r">{{ $i->hours }}</td></tr>
            <tr class="b"><td>Бруто плата</td><td class="r">{{ $m($i->gross) }}</td></tr>
            <tr><td>Пензиско и инвалидско осигурување</td><td class="r">{{ $m($i->pio) }}</td></tr>
            <tr><td>Здравствено осигурување</td><td class="r">{{ $m($i->health) }}</td></tr>
            <tr><td>Осигурување во случај на невработеност</td><td class="r">{{ $m($i->employment) }}</td></tr>
            <tr><td>Дополнителен придонес (повреда при работа / проф. заболување)</td><td class="r">{{ $m($i->additional) }}</td></tr>
            <tr><td>Лично ослободување</td><td class="r">{{ $m($i->allowance) }}</td></tr>
            <tr><td>Даночна основа</td><td class="r">{{ $m($i->tax_base) }}</td></tr>
            <tr><td>Персонален данок на доход</td><td class="r">{{ $m($i->pit) }}</td></tr>
            <tr class="b"><td>НЕТО ПЛАТА ЗА ИСПЛАТА</td><td class="r">{{ $m($i->net) }}{{ $i->employee->bank_account ? ' → ' . $i->employee->bank_account : '' }}</td></tr>
        </table>
    </div>
@endforeach
</body>
</html>

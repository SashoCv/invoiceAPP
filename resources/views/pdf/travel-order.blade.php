<!DOCTYPE html>
<html lang="mk">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Патен налог {{ $order->number }}</title>
    @php
        $fmt = fn ($v) => number_format((float) $v, 2, ',', '.');
        $transport = ['own_car' => 'сопствено возило', 'company_car' => 'службено возило', 'bus' => 'автобус', 'train' => 'воз', 'plane' => 'авион', 'other' => 'друго'];
    @endphp
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9.5pt; color: #111827; }
        .page { margin: 26px 36px; }
        .top { display: table; width: 100%; margin-bottom: 14px; }
        .top > div { display: table-cell; vertical-align: top; }
        h1 { font-size: 15pt; letter-spacing: 1px; }
        h2 { font-size: 11pt; margin: 16px 0 6px; border-bottom: 1.5px solid #111827; padding-bottom: 2px; }
        .label { color: #4b5563; font-size: 8.5pt; }
        .row { margin-top: 7px; border-bottom: 1px dotted #6b7280; padding-bottom: 3px; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        td, th { border: 1px solid #9ca3af; padding: 4px 6px; }
        th { background: #f3f4f6; font-size: 8.5pt; text-align: left; }
        .right { text-align: right; }
        .total td { font-weight: bold; background: #f9fafb; }
        .sign { margin-top: 30px; display: table; width: 100%; }
        .sign > div { display: table-cell; width: 33%; text-align: center; font-size: 8.5pt; }
        .line { border-top: 1px solid #111827; display: inline-block; min-width: 150px; padding-top: 3px; }
        .note { margin-top: 10px; font-size: 8pt; color: #4b5563; }
    </style>
</head>
<body>
<div class="page">
    <div class="top">
        <div><strong>{{ $agency?->name }}</strong><br><span class="label">{{ $agency?->address }} {{ $agency?->city }} · ЕДБ {{ $agency?->tax_number }}</span></div>
        <div style="text-align: right;"><h1>ПАТЕН НАЛОГ</h1>бр. {{ $order->number }} · {{ $order->date->format('d.m.Y') }}</div>
    </div>

    <div class="row"><span class="label">Се упатува:</span> {{ $order->traveller() }}{{ $order->position ? ', ' . $order->position : ($order->employee?->position ? ', ' . $order->employee->position : '') }}</div>
    <div class="row"><span class="label">Место / држава:</span> {{ $order->destination }} ({{ $order->country }})</div>
    <div class="row"><span class="label">Задача (цел на патувањето):</span> {{ $order->purpose }}</div>
    <div class="row"><span class="label">Превозно средство:</span> {{ $transport[$order->transport] ?? $order->transport }}{{ $order->vehicle ? ' — ' . $order->vehicle : '' }}</div>
    <div class="row"><span class="label">Заминување:</span> {{ $order->departure_at->format('d.m.Y H:i') }} &nbsp; <span class="label">Враќање:</span> {{ $order->return_at?->format('d.m.Y H:i') ?? '—' }}</div>
    <div class="row"><span class="label">Аконтација:</span> {{ $fmt($order->advance) }} ден.{{ $order->costCenter ? ' · место на трошок ' . $order->costCenter->code . ' ' . $order->costCenter->name : '' }}</div>

    <div class="sign">
        <div><span class="line">Патник</span></div>
        <div><span class="line">М.П.</span></div>
        <div><span class="line">Налогодавач{{ $agency?->authorized_person ? ': ' . $agency->authorized_person : '' }}</span></div>
    </div>

    <h2>ПРЕСМЕТКА НА ПАТНИ ТРОШОЦИ</h2>
    <table>
        <tr><th>Опис</th><th class="right" style="width: 22%;">Основа</th><th class="right" style="width: 18%;">Износ (ден.)</th></tr>
        <tr>
            <td>Дневници — {{ rtrim(rtrim(number_format($perDiems, 1, ',', '.'), '0'), ',') }} × {{ $fmt($order->per_diem_rate) }} {{ $order->per_diem_currency }}{{ $order->per_diem_reduction > 0 ? ' (намалување ' . rtrim(rtrim(number_format($order->per_diem_reduction, 2, ',', ''), '0'), ',') . '%)' : '' }}</td>
            <td class="right">{{ $order->return_at ? round($order->departure_at->diffInMinutes($order->return_at) / 60, 1) . ' часа' : '' }}</td>
            <td class="right">{{ $fmt($perDiemAmount) }}</td>
        </tr>
        @if($order->km > 0)
        <tr><td>Превоз со сопствено возило</td><td class="right">{{ $fmt($order->km) }} км × {{ $fmt($order->km_rate) }}</td><td class="right">{{ $fmt($kmAmount) }}</td></tr>
        @endif
        @if($order->transport_cost > 0)
        <tr><td>Превоз (билети, патарини, гориво по сметка)</td><td></td><td class="right">{{ $fmt($order->transport_cost) }}</td></tr>
        @endif
        @if($order->accommodation > 0)
        <tr><td>Сместување (по сметка)</td><td></td><td class="right">{{ $fmt($order->accommodation) }}</td></tr>
        @endif
        @if($order->other_costs > 0)
        <tr><td>Останати трошоци</td><td></td><td class="right">{{ $fmt($order->other_costs) }}</td></tr>
        @endif
        <tr class="total"><td colspan="2">Вкупно трошоци</td><td class="right">{{ $fmt($total) }}</td></tr>
        <tr><td colspan="2">Примена аконтација</td><td class="right">{{ $fmt($order->advance) }}</td></tr>
        <tr class="total"><td colspan="2">{{ $balance >= 0 ? 'За доплата на патникот' : 'За враќање од патникот' }}</td><td class="right">{{ $fmt(abs($balance)) }}</td></tr>
    </table>

    @if($order->report)
        <h2>ИЗВЕШТАЈ ОД ПАТУВАЊЕТО</h2>
        <p style="white-space: pre-line;">{{ $order->report }}</p>
    @endif

    <p class="note">Дневница: до 8 часа не се исплаќа, од 8 до 12 часа половина, над 12 часа цела; за подолго патување секои 24 часа по една дневница. Сметките за сместување и превоз се прилог кон пресметката.</p>

    <div class="sign">
        <div><span class="line">Патник</span></div>
        <div><span class="line">Ликвидатор</span></div>
        <div><span class="line">Одобрил</span></div>
    </div>
</div>
</body>
</html>

<!DOCTYPE html>
<html lang="mk">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    @php
        $m = fn ($n) => number_format((float) $n, 2, ',', '.');
        $d = fn ($s) => $s ? \Carbon\Carbon::parse($s)->format('d.m.Y') : '';
        $customers = $card['side'] === 'customers';
        $partnerName = $partner->company ?: $partner->name;
        // Купувач: Должи = задолжување (фактура), Побарува = уплата. Добавувач: обратно.
        $debit = fn ($r) => $customers ? $r['charge'] : $r['payment'];
        $credit = fn ($r) => $customers ? $r['payment'] : $r['charge'];
    @endphp
    <title>Аналитичка картица — {{ $partnerName }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8pt; color: #111827; line-height: 1.4; }
        .page { padding: 26px 30px; }
        .head { display: table; width: 100%; margin-bottom: 12px; }
        .head > div { display: table-cell; vertical-align: top; width: 50%; }
        .company { font-weight: bold; font-size: 10pt; }
        .muted { color: #4b5563; }
        .title { text-align: center; font-size: 13pt; font-weight: bold; margin: 6px 0 2px; }
        .sub { text-align: center; color: #4b5563; margin-bottom: 12px; }
        .summary { display: table; width: 100%; margin-bottom: 10px; border-collapse: separate; border-spacing: 6px 0; }
        .summary > div { display: table-cell; border: 1px solid #d1d5db; border-radius: 4px; padding: 6px 8px; }
        .summary .lbl { font-size: 7pt; color: #6b7280; text-transform: uppercase; }
        .summary .val { font-size: 10pt; font-weight: bold; margin-top: 2px; }
        h2 { font-size: 9pt; margin: 12px 0 4px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #9ca3af; padding: 3px 5px; vertical-align: top; }
        th { background: #f3f4f6; font-size: 7.5pt; }
        .r { text-align: right; white-space: nowrap; }
        .nw { white-space: nowrap; }
        tr.opening td { background: #f9fafb; font-style: italic; }
        tr.total td { font-weight: bold; background: #f3f4f6; border-top: 2px solid #111827; }
        .late { color: #b91c1c; }
        .balance { margin-top: 12px; padding: 8px; border: 2px solid #111827; font-size: 10pt; font-weight: bold; text-align: center; }
        .sign { margin-top: 34px; display: table; width: 100%; }
        .sign > div { display: table-cell; width: 50%; text-align: center; }
        .line { border-top: 1px solid #111827; display: inline-block; min-width: 200px; padding-top: 3px; font-size: 8pt; }
        .foot { margin-top: 14px; font-size: 7pt; color: #6b7280; }
    </style>
</head>
<body>
<div class="page">
    <div class="head">
        <div>
            <div class="company">{{ $agency?->name }}</div>
            <div class="muted">{{ $agency?->address }} {{ $agency?->city }}</div>
            @if($agency?->tax_number)<div class="muted">ЕДБ: {{ $agency->tax_number }}</div>@endif
        </div>
        <div style="text-align: right;">
            <div class="company">{{ $partnerName }}</div>
            @if($partner->company && $partner->name)<div class="muted">{{ $partner->name }}</div>@endif
            <div class="muted">{{ $partner->address }} {{ $partner->city }}</div>
            @if($partner->tax_number)<div class="muted">ЕДБ: {{ $partner->tax_number }}</div>@endif
        </div>
    </div>

    <div class="title">Аналитичка картица на {{ $customers ? 'купувач' : 'добавувач' }}</div>
    <div class="sub">за периодот од {{ $d($card['from']) }} до {{ $d($card['to']) }}</div>

    @forelse($card['currencies'] as $c)
        @if(count($card['currencies']) > 1)<h2>Валута: {{ $c['currency'] }}</h2>@endif
        <div class="summary">
            <div><div class="lbl">Почетно салдо</div><div class="val">{{ $m($c['opening']) }}</div></div>
            <div><div class="lbl">{{ $customers ? 'Фактурирано' : 'Примени фактури' }}</div><div class="val">{{ $m($c['charge']) }}</div></div>
            <div><div class="lbl">{{ $customers ? 'Наплатено' : 'Платено' }}</div><div class="val">{{ $m($c['payment']) }}</div></div>
            <div><div class="lbl">{{ $customers ? 'Должи' : 'Должиме' }}</div><div class="val">{{ $m($c['closing']) }} {{ $c['currency'] }}</div></div>
        </div>
        <table>
            <thead>
                <tr>
                    <th style="width: 10%;">Датум</th>
                    <th style="width: 14%;">Документ</th>
                    <th>Опис</th>
                    <th style="width: 10%;">Доспева</th>
                    <th style="width: 13%;">Должи</th>
                    <th style="width: 13%;">Побарува</th>
                    <th style="width: 14%;">Салдо</th>
                </tr>
            </thead>
            <tbody>
                <tr class="opening">
                    <td class="nw">{{ $d($card['from']) }}</td>
                    <td colspan="5">Почетно салдо</td>
                    <td class="r">{{ $m($c['opening']) }}</td>
                </tr>
                @foreach($c['rows'] as $r)
                <tr>
                    <td class="nw">{{ $d($r['date']) }}</td>
                    <td class="nw">{{ $r['number'] }}</td>
                    <td>{{ $r['description'] }}</td>
                    <td class="nw">{{ $d($r['due_date']) }}</td>
                    <td class="r">{{ $debit($r) ? $m($debit($r)) : '' }}</td>
                    <td class="r">{{ $credit($r) ? $m($credit($r)) : '' }}</td>
                    <td class="r">{{ $m($r['balance']) }}</td>
                </tr>
                @endforeach
                <tr class="total">
                    <td colspan="4" class="r">Промет во периодот</td>
                    <td class="r">{{ $m($customers ? $c['charge'] : $c['payment']) }}</td>
                    <td class="r">{{ $m($customers ? $c['payment'] : $c['charge']) }}</td>
                    <td class="r">{{ $m($c['closing']) }}</td>
                </tr>
            </tbody>
        </table>
    @empty
        <p class="sub">Нема документи за овој партнер во периодот.</p>
    @endforelse

    @if(count($card['open']))
        <h2>Отворени документи на {{ $d($card['as_of']) }}</h2>
        <table>
            <thead>
                <tr>
                    <th style="width: 14%;">Документ</th>
                    <th style="width: 11%;">Датум</th>
                    <th style="width: 11%;">Доспева</th>
                    <th style="width: 9%;">Денови доцнење</th>
                    <th>Износ</th>
                    <th>Платено</th>
                    <th>Останува</th>
                </tr>
            </thead>
            <tbody>
                @foreach($card['open'] as $o)
                <tr>
                    <td class="nw">{{ $o['number'] }}</td>
                    <td class="nw">{{ $d($o['date']) }}</td>
                    <td class="nw">{{ $d($o['due_date']) }}</td>
                    <td class="r {{ $o['days_overdue'] > 0 ? 'late' : '' }}">{{ $o['days_overdue'] ?: '' }}</td>
                    <td class="r">{{ $m($o['total']) }} {{ $o['currency'] }}</td>
                    <td class="r">{{ $m($o['paid']) }}</td>
                    <td class="r"><strong>{{ $m($o['open']) }}</strong></td>
                </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @foreach($card['currencies'] as $c)
        <div class="balance">
            Салдо на {{ $d($card['to']) }}: {{ $m(abs($c['closing'])) }} {{ $c['currency'] }}
            —
            @if(abs($c['closing']) < 0.01)
                нема отворен долг
            @elseif($customers)
                {{ $c['closing'] > 0 ? $partnerName . ' должи' : 'должиме на ' . $partnerName . ' (преплата)' }}
            @else
                {{ $c['closing'] > 0 ? 'должиме на ' . $partnerName : $partnerName . ' ни должи (преплата)' }}
            @endif
        </div>
    @endforeach

    <div class="sign">
        <div><span class="line">Составил</span></div>
        <div><span class="line">Одговорно лице{{ $agency?->authorized_person ? ': ' . $agency->authorized_person : '' }}</span></div>
    </div>
    <div class="foot">Отпечатено на {{ $printed }} · Fynvo</div>
</div>
</body>
</html>

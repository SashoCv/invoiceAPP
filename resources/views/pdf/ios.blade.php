<!DOCTYPE html>
<html lang="mk">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ $number }} — {{ $partner->company ?: $partner->name }}</title>
    @php
        $m = fn ($n) => number_format((float) $n, 2, ',', '.');
        $d = fn ($s) => $s ? \Carbon\Carbon::parse($s)->format('d.m.Y') : '';
    @endphp
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5pt; color: #111827; line-height: 1.4; }
        .page { padding: 28px 34px; }
        .head { display: table; width: 100%; margin-bottom: 14px; }
        .head > div { display: table-cell; vertical-align: top; width: 50%; }
        .company { font-weight: bold; font-size: 10pt; }
        .title { text-align: center; font-size: 13pt; font-weight: bold; margin: 8px 0 2px; }
        .sub { text-align: center; color: #4b5563; margin-bottom: 12px; }
        h2 { font-size: 9pt; margin: 12px 0 4px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #9ca3af; padding: 3px 5px; }
        th { background: #f3f4f6; font-size: 8pt; }
        .r { text-align: right; white-space: nowrap; }
        tr.total td { font-weight: bold; background: #f9fafb; }
        .balance { margin-top: 14px; padding: 8px; border: 2px solid #111827; font-size: 10pt; font-weight: bold; text-align: center; }
        .note { margin-top: 12px; font-size: 8pt; color: #374151; }
        .confirm { margin-top: 16px; border-top: 1px dashed #6b7280; padding-top: 10px; }
        .sign { margin-top: 30px; display: table; width: 100%; }
        .sign > div { display: table-cell; width: 50%; text-align: center; }
        .line { border-top: 1px solid #111827; display: inline-block; min-width: 200px; padding-top: 3px; font-size: 8pt; }
    </style>
</head>
<body>
<div class="page">
    <div class="head">
        <div>
            <div class="company">{{ $agency?->name }}</div>
            <div>{{ $agency?->address }} {{ $agency?->city }}</div>
            <div>ЕДБ: {{ $agency?->tax_number }}</div>
        </div>
        <div style="text-align: right;">
            <div>До: <strong>{{ $partner->company ?: $partner->name }}</strong></div>
            <div>{{ $partner->address }} {{ $partner->city }}</div>
            @if($partner->tax_number)<div>ЕДБ: {{ $partner->tax_number }}</div>@endif
        </div>
    </div>

    <div class="title">ИЗВОД НА ОТВОРЕНИ СТАВКИ (ИОС)</div>
    <div class="sub">бр. {{ $number }} — состојба на {{ $asOf }}</div>

    @foreach([['Ваш долг кон нас (наши побарувања)', $receivable], ['Наш долг кон вас (наши обврски)', $payable]] as [$label, $rows])
        @if($rows->isNotEmpty())
            <h2>{{ $label }}</h2>
            <table>
                <thead><tr><th>Документ</th><th>Датум</th><th>Доспева</th><th class="r">Износ</th><th class="r">Платено</th><th class="r">Отворено</th></tr></thead>
                <tbody>
                @foreach($rows as $r)
                    <tr>
                        <td>{{ $r['type'] === 'invoice' ? 'Фактура' : 'Влезна фактура' }} {{ $r['number'] }}</td>
                        <td>{{ $d($r['date']) }}</td>
                        <td>{{ $d($r['due_date']) }}</td>
                        <td class="r">{{ $m($r['total']) }}</td>
                        <td class="r">{{ $m($r['paid']) }}</td>
                        <td class="r">{{ $m($r['open']) }}</td>
                    </tr>
                @endforeach
                <tr class="total"><td colspan="5" class="r">Вкупно</td><td class="r">{{ $m($rows->sum('open')) }}</td></tr>
                </tbody>
            </table>
        @endif
    @endforeach

    <div class="balance">
        @if($balance > 0)
            Салдо: ВИЕ НИ ДОЛЖИТЕ {{ $m($balance) }} ден.
        @elseif($balance < 0)
            Салдо: НИЕ ВИ ДОЛЖИМЕ {{ $m(-$balance) }} ден.
        @else
            Салдо: 0,00 — нема отворени ставки.
        @endif
    </div>

    <div class="note">
        Ве молиме да ја потврдите состојбата во рок од 8 дена. Доколку не се согласувате, наведете ги ставките со кои не се согласувате.
        Ако во рокот не добиеме одговор, сметаме дека состојбата е усогласена.
    </div>

    <div class="sign">
        <div><span class="line">Составил<br>{{ $agency?->name }}</span></div>
        <div><span class="line">Одговорно лице</span></div>
    </div>

    <div class="confirm">
        <strong>ПОТВРДА ОД ПАРТНЕРОТ</strong> — ☐ Ја потврдуваме состојбата &nbsp;&nbsp; ☐ Не се согласуваме, разлика: ______________ ден.
        <div class="sign">
            <div><span class="line">Датум</span></div>
            <div><span class="line">Потпис и печат</span></div>
        </div>
    </div>
</div>
</body>
</html>

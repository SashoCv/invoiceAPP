<!DOCTYPE html>
<html lang="mk">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>ДДВ-04 {{ $from }}–{{ $to }}</title>
    @php
        $m = fn ($n) => number_format((float) $n, 0, ',', '.');
        $rows = [
            ['Оданочив промет по општа даночна стапка', 1, 2],
            ['Оданочив промет по повластена даночна стапка од 10%', 3, 4],
            ['Оданочив промет по повластена даночна стапка од 5%', 5, 6],
            ['Извоз', 7, null],
            ['Промет ослободен од данок со право на одбивка на претходниот данок', 8, null],
            ['Промет ослободен од данок без право на одбивка на претходниот данок', 9, null],
            ['Промет извршен спрема даночни обврзници кои немаат седиште во земјата', 10, null],
            ['Промет во земјата за кој данокот го пресметува примателот на прометот', 11, null],
            ['Примен промет извршен од даночни обврзници кои немаат седиште во земјата (општа стапка)', 12, 13],
            ['Примен промет извршен од даночни обврзници кои немаат седиште во земјата (повластена стапка)', 14, 15],
            ['Примен промет во земјата за кој данокот го пресметува примателот (општа стапка)', 16, 17],
            ['Примен промет во земјата за кој данокот го пресметува примателот (повластена стапка)', 18, 19],
            ['Вкупен ДДВ', null, 20],
            ['Влезен промет', 21, 22],
            ['Влезен промет за кој данокот го пресметува примателот (од странство)', 23, 24],
            ['Влезен промет во земјата за кој данокот го пресметува примателот', 25, 26],
            ['Увоз', 27, 28],
            ['Претходни даноци за одбивање', null, 29],
            ['Останати даноци, претходни даноци и износи за одбивање', null, 30],
            ['Даночен долг / побарување', null, 31],
            ['Отстапување на побарување', null, 32],
        ];
    @endphp
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5pt; color: #111827; line-height: 1.35; }
        .page { padding: 26px 32px; }
        .head { display: table; width: 100%; margin-bottom: 10px; }
        .head > div { display: table-cell; vertical-align: top; }
        .title { font-size: 12pt; font-weight: bold; }
        .form { text-align: right; font-size: 14pt; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; }
        td, th { border: 1px solid #6b7280; padding: 3px 6px; }
        th { background: #f3f4f6; font-size: 8pt; }
        .n { width: 34px; text-align: center; color: #374151; background: #f9fafb; }
        .r { text-align: right; white-space: nowrap; width: 110px; }
        tr.sum td { font-weight: bold; background: #f3f4f6; }
        .info td { border: none; padding: 1px 0; }
        .note { margin-top: 10px; font-size: 7.5pt; color: #4b5563; }
    </style>
</head>
<body>
<div class="page">
    <div class="head">
        <div>
            <div class="title">ДАНОЧНА ПРИЈАВА на данокот на додадена вредност</div>
            <table class="info" style="width: auto; margin-top: 6px;">
                <tr><td>Даночен обврзник:&nbsp;</td><td><strong>{{ $agency?->name }}</strong></td></tr>
                <tr><td>ЕДБ:&nbsp;</td><td>{{ $agency?->tax_number }}</td></tr>
                <tr><td>Даночен период:&nbsp;</td><td><strong>{{ $from }} – {{ $to }}</strong></td></tr>
            </table>
        </div>
        <div class="form">ДДВ-04</div>
    </div>

    <table>
        <thead><tr><th>Опис</th><th class="n">Поле</th><th class="r">Даночна основа</th><th class="n">Поле</th><th class="r">ДДВ</th></tr></thead>
        <tbody>
        @foreach($rows as [$label, $b, $t])
            <tr class="{{ in_array($t, [20, 29, 31], true) ? 'sum' : '' }}">
                <td>{{ $label }}</td>
                <td class="n">{{ $b ? str_pad($b, 2, '0', STR_PAD_LEFT) : '' }}</td>
                <td class="r">{{ $b ? $m($f[$b] ?? 0) : '' }}</td>
                <td class="n">{{ $t ? str_pad($t, 2, '0', STR_PAD_LEFT) : '' }}</td>
                <td class="r">{{ $t ? $m($f[$t] ?? 0) : '' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    @if($reason30)
        <div class="note"><strong>Основ за искажување на податок во поле 30:</strong> {{ $reason30 }}</div>
    @endif
    <div class="note">
        {{ ($f[31] ?? 0) >= 0 ? 'Даночен долг за уплата' : 'Даночно побарување' }}: <strong>{{ $m(abs($f[31] ?? 0)) }} ден.</strong>
        Пријавата се поднесува преку etax.ujp.gov.mk до 25-ти во месецот по истекот на даночниот период, заедно со евиденцијата на излезни и влезни фактури (.xls).
        Подготвено во Fynvo — износите се препишуваат во електронскиот образец.
    </div>
</div>
</body>
</html>

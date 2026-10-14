<!DOCTYPE html>
<html lang="mk">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Пописна листа {{ $date }}</title>
    @php $q = fn ($n) => $n === null || $n === '' ? '' : number_format((float) $n, 2, ',', '.'); $tot = 0; @endphp
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8pt; color: #111827; }
        .page { padding: 24px 30px; }
        h1 { font-size: 13pt; text-align: center; }
        .sub { text-align: center; color: #4b5563; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #9ca3af; padding: 3px 4px; }
        th { background: #f3f4f6; }
        .r { text-align: right; white-space: nowrap; }
        .sign { margin-top: 30px; display: table; width: 100%; }
        .sign > div { display: table-cell; text-align: center; }
        .line { border-top: 1px solid #111827; display: inline-block; min-width: 160px; padding-top: 3px; }
    </style>
</head>
<body>
<div class="page">
    <div><strong>{{ $agency?->name }}</strong> · ЕДБ {{ $agency?->tax_number }}</div>
    <h1>ПОПИСНА ЛИСТА НА СТОКИ</h1>
    <div class="sub">состојба на {{ $date }}{{ $commission ? ' · Комисија: ' . $commission : '' }}</div>
    <table>
        <thead><tr><th>Р.бр.</th><th>Шифра</th><th>Назив</th><th>Ед. м.</th><th class="r">Книговодствено</th><th class="r">Пописано</th><th class="r">Разлика</th><th class="r">Наб. цена</th><th class="r">Вредност на разлика</th></tr></thead>
        <tbody>
        @foreach($items as $n => $i)
            @php $diff = ($i['counted_qty'] ?? null) === null ? null : (float) $i['counted_qty'] - (float) $i['book_qty']; $tot += ($diff ?? 0) * (float) $i['unit_cost']; @endphp
            <tr>
                <td class="r">{{ $n + 1 }}</td><td>{{ $i['code'] }}</td><td>{{ $i['name'] }}</td><td>{{ $i['unit'] }}</td>
                <td class="r">{{ $q($i['book_qty']) }}</td><td class="r">{{ $q($i['counted_qty'] ?? null) }}</td><td class="r">{{ $q($diff) }}</td>
                <td class="r">{{ $q($i['unit_cost']) }}</td><td class="r">{{ $diff === null ? '' : $q($diff * $i['unit_cost']) }}</td>
            </tr>
        @endforeach
        <tr><td colspan="8" class="r"><strong>Вкупно разлика</strong></td><td class="r"><strong>{{ $q($tot) }}</strong></td></tr>
        </tbody>
    </table>
    <div class="sign"><div><span class="line">Член на комисија</span></div><div><span class="line">Член на комисија</span></div><div><span class="line">Претседател на комисија</span></div></div>
</div>
</body>
</html>

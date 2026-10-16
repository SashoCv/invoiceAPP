<!DOCTYPE html>
<html lang="mk">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Годишна сметка {{ $year }}</title>
    @php $m = fn ($n) => number_format((float) $n, 0, ',', '.'); @endphp
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5pt; color: #111827; }
        .page { padding: 24px 32px; }
        h1 { font-size: 13pt; text-align: center; margin: 10px 0 2px; }
        h2 { font-size: 10pt; margin: 14px 0 4px; }
        .sub { text-align: center; color: #4b5563; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #9ca3af; padding: 3px 6px; }
        th { background: #f3f4f6; }
        .r { text-align: right; width: 110px; white-space: nowrap; }
        tr.t td { font-weight: bold; background: #f9fafb; }
        .note { margin-top: 10px; font-size: 7.5pt; color: #4b5563; }
    </style>
</head>
<body>
<div class="page">
    <div><strong>{{ $agency?->name }}</strong> · ЕДБ {{ $agency?->tax_number }} · ЕМБС {{ $agency?->registration_number }}</div>
    <h1>ГОДИШНА СМЕТКА ЗА {{ $year }}</h1>
    <div class="sub">состојба на 31.12.{{ $year }}</div>

    <h2>БИЛАНС НА СОСТОЈБА</h2>
    <table>
        <thead><tr><th>Позиција</th><th class="r">{{ $year }}</th><th class="r">{{ $year - 1 }}</th></tr></thead>
        <tbody>
        <tr class="t"><td colspan="3">АКТИВА</td></tr>
        @foreach($bs['assets'] as $i => $l)
            <tr><td>{{ __('yearend.bs_' . $l['key'], [], 'mk') }}</td><td class="r">{{ $m($l['amount']) }}</td><td class="r">{{ $m($bsPrev['assets'][$i]['amount']) }}</td></tr>
        @endforeach
        <tr class="t"><td>Вкупна актива</td><td class="r">{{ $m($bs['total_assets']) }}</td><td class="r">{{ $m($bsPrev['total_assets']) }}</td></tr>
        <tr class="t"><td colspan="3">ПАСИВА</td></tr>
        @foreach($bs['liabilities'] as $i => $l)
            <tr><td>{{ __('yearend.bs_' . $l['key'], [], 'mk') }}</td><td class="r">{{ $m($l['amount']) }}</td><td class="r">{{ $m($bsPrev['liabilities'][$i]['amount']) }}</td></tr>
        @endforeach
        <tr class="t"><td>Вкупна пасива</td><td class="r">{{ $m($bs['total_liabilities']) }}</td><td class="r">{{ $m($bsPrev['total_liabilities']) }}</td></tr>
        </tbody>
    </table>

    <h2>БИЛАНС НА УСПЕХ</h2>
    <table>
        <thead><tr><th>Позиција</th><th class="r">{{ $year }}</th><th class="r">{{ $year - 1 }}</th></tr></thead>
        <tbody>
        @foreach($is['lines'] as $i => $l)
            <tr><td>{{ __('yearend.is_' . $l['key'], [], 'mk') }}</td><td class="r">{{ $m($l['amount']) }}</td><td class="r">{{ $m($isPrev['lines'][$i]['amount']) }}</td></tr>
        @endforeach
        <tr class="t"><td>Вкупни приходи</td><td class="r">{{ $m($is['income']) }}</td><td class="r">{{ $m($isPrev['income']) }}</td></tr>
        <tr class="t"><td>Вкупни расходи</td><td class="r">{{ $m($is['expenses']) }}</td><td class="r">{{ $m($isPrev['expenses']) }}</td></tr>
        <tr class="t"><td>Добивка / загуба пред оданочување</td><td class="r">{{ $m($is['profit']) }}</td><td class="r">{{ $m($isPrev['profit']) }}</td></tr>
        <tr><td>{{ !empty($tax['sole_trader']) ? 'Данок на личен доход од вршење дејност (ДЛД-ДБ)' : 'Данок на добивка (' . ($tax['regime'] === 'db_vp' ? 'ДБ-ВП' : 'ДБ') . ')' }}</td><td class="r">{{ $m($tax['regime'] === 'db_vp' ? $tax['db_vp']['tax'] : $tax['tax']) }}</td><td class="r"></td></tr>
        <tr class="t"><td>Нето добивка / загуба</td><td class="r">{{ $m($is['profit'] - ($tax['regime'] === 'db_vp' ? $tax['db_vp']['tax'] : $tax['tax'])) }}</td><td class="r"></td></tr>
        </tbody>
    </table>
    <div class="note">Составено од главната книга во Fynvo. Годишната сметка (Биланс на состојба, Биланс на успех, образец ДЕ, СПД, белешки) се поднесува електронски до Централниот регистар до 15 март, а даночниот биланс до УЈП. Позициите АОП во образецот се проверуваат и потпишуваат од овластен сметководител.</div>
</div>
</body>
</html>

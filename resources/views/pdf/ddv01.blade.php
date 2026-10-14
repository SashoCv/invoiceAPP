<!DOCTYPE html>
<html lang="mk">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>ДДВ-01 — {{ $agency->name }}</title>
    @php
        $box = fn ($on) => $on ? '☒' : '☐';
        $amount = fn ($n) => number_format((float) $n, 0, ',', '.');
    @endphp
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #111827; line-height: 1.4; }
        .page { padding: 28px 34px; }
        .head { display: table; width: 100%; margin-bottom: 12px; }
        .head > div { display: table-cell; vertical-align: top; }
        .title { font-size: 13pt; font-weight: bold; text-align: center; }
        .subtitle { text-align: center; font-size: 10pt; margin-bottom: 2px; }
        .form { text-align: right; font-size: 14pt; font-weight: bold; }
        .note { font-size: 7.5pt; color: #6b7280; }
        h2 { font-size: 8.5pt; background: #e5e7eb; padding: 3px 6px; margin: 12px 0 0; text-transform: uppercase; letter-spacing: .3px; }
        table { width: 100%; border-collapse: collapse; }
        td { border: 1px solid #6b7280; padding: 4px 6px; vertical-align: top; }
        td.l { width: 28%; background: #f9fafb; font-size: 8pt; color: #374151; }
        .opts span { margin-right: 22px; }
        .sign { margin-top: 26px; display: table; width: 100%; }
        .sign > div { display: table-cell; width: 50%; text-align: center; font-size: 8pt; }
        .line { border-top: 1px solid #111827; display: inline-block; min-width: 200px; padding-top: 3px; }
        .footer { margin-top: 18px; font-size: 7.5pt; color: #6b7280; border-top: 1px dashed #9ca3af; padding-top: 6px; }
    </style>
</head>
<body>
<div class="page">
    <div class="head">
        <div style="width: 70%;">
            <div class="title">ПРИЈАВА</div>
            <div class="subtitle">за регистрација за данокот на додадена вредност</div>
        </div>
        <div style="width: 30%;" class="form">ДДВ-01<div class="note">Сл. весник на РСМ бр. 279/19</div></div>
    </div>

    <table>
        <tr><td class="l">ЕДБ / ЕМБГ</td><td>{{ $agency->tax_number }}</td></tr>
        <tr><td class="l">Назив / Име и презиме</td><td>{{ $agency->name }}</td></tr>
        <tr><td class="l">Седиште / Адреса</td><td>{{ trim($agency->address . ', ' . $agency->postal_code . ' ' . $agency->city, ', ') }}</td></tr>
        <tr><td class="l">Телефон</td><td>{{ $agency->phone }}</td></tr>
        <tr><td class="l">е-пошта</td><td>{{ $agency->email }}</td></tr>
    </table>

    <h2>Правен основ</h2>
    <table><tr><td class="opts">
        <span>{{ $box($basis === 'voluntary') }} Доброволна регистрација</span>
        <span>{{ $box($basis === 'mandatory') }} Задолжителна регистрација</span>
        <span>{{ $box($basis === 'change') }} Промена на податоци</span>
    </td></tr></table>

    <h2>Податоци за вршење на дејност</h2>
    <table>
        <tr><td class="l">Претежна дејност — шифра</td><td>{{ $agency->activity_code }}</td></tr>
        <tr><td class="l">Претежна дејност — опис</td><td>{{ $agency->activity_description }}</td></tr>
        <tr><td class="l">Правна форма</td><td>{{ $agency->legal_form }}</td></tr>
        <tr><td class="l">Датум на почеток на вршење на дејност</td><td>{{ $startDate ? \Carbon\Carbon::parse($startDate)->format('d.m.Y') : '' }}</td></tr>
        <tr><td class="l">Вкупен промет</td><td class="opts">
            <span>{{ $box($turnoverKind === 'actual') }} Остварен</span>
            <span>{{ $box($turnoverKind === 'expected') }} Претпоставен</span>
            <span>Износ: <strong>{{ $amount($turnover) }}</strong> ден.</span>
        </td></tr>
    </table>

    <h2>Податоци за овластени лица</h2>
    <table>
        <tr><td class="l">Потписник — ЕМБГ</td><td>{{ $agency->signatory_embg }}</td></tr>
        <tr><td class="l">Име и презиме</td><td>{{ $agency->signatory_name ?: $agency->authorized_person }}</td></tr>
        <tr><td class="l">Својство</td><td>{{ $agency->signatory_role ?: 'управител' }}</td></tr>
        <tr><td class="l">Адреса</td><td>{{ $agency->signatory_address }}</td></tr>
        <tr><td class="l">е-Пошта / Телефон</td><td>{{ $agency->signatory_email }} {{ $agency->signatory_phone ? ' / ' . $agency->signatory_phone : '' }}</td></tr>
        <tr><td class="l">Сметководствено биро / Сметководител — ЕДБ / ЕМБГ</td><td>{{ $agency->accountant_tax_number }}</td></tr>
        <tr><td class="l">Назив / Име и презиме</td><td>{{ $agency->accountant_name }}</td></tr>
        <tr><td class="l">Адреса</td><td>{{ $agency->accountant_address }}</td></tr>
        <tr><td class="l">е-Пошта / Телефон</td><td>{{ $agency->accountant_email }} {{ $agency->accountant_phone ? ' / ' . $agency->accountant_phone : '' }}</td></tr>
    </table>

    <h2>Согласност од подносителот</h2>
    <table><tr><td>☐ Подносителот на пријавата е согласен неговите / нивните лични податоци да бидат предмет на обработка и да се користат во даночна постапка во Управата за јавни приходи.</td></tr></table>

    <div class="sign">
        <div><span class="line">Составувач, датум на пополнување: {{ $filledAt }}</span></div>
        <div><span class="line">Потписник: {{ $agency->signatory_name ?: $agency->authorized_person }}</span></div>
    </div>

    <div class="footer">
        Подготвено во Fynvo од податоците на фирмата. Се поднесува до Регионалната дирекција на УЈП или електронски преку etax.ujp.gov.mk.
        Рок: до 15 јануари (промет над 2.000.000 ден. минатата година или доброволна регистрација); до 15-ти во месецот по месецот
        во кој прометот го надминал износот од 2.000.000 ден.; во рок од 15 дена од почетокот на дејноста. Вкупниот промет го вклучува ДДВ.
    </div>
</div>
</body>
</html>

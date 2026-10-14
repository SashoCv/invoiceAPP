<!DOCTYPE html>
<html lang="mk">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Договор на дело {{ $contract->number }}</title>
    @php
        $m = fn ($n) => number_format((float) $n, 0, ',', '.');
        $d = fn ($date) => $date ? $date->format('d.m.Y') : '';
        $person = $contract->person;
    @endphp
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #111827; line-height: 1.55; }
        .page { padding: 40px 48px; }
        h1 { text-align: center; font-size: 15pt; margin-bottom: 2px; letter-spacing: .5px; }
        .num { text-align: center; color: #4b5563; margin-bottom: 18px; }
        p { margin-bottom: 9px; text-align: justify; }
        .parties td { vertical-align: top; padding: 2px 0; }
        h2 { font-size: 10.5pt; text-align: center; margin: 14px 0 6px; }
        table.calc { border-collapse: collapse; margin: 6px 0 10px; width: 60%; }
        table.calc td { border: 1px solid #9ca3af; padding: 3px 8px; }
        table.calc td.r { text-align: right; white-space: nowrap; }
        .sign { margin-top: 42px; display: table; width: 100%; }
        .sign > div { display: table-cell; width: 50%; text-align: center; }
        .line { border-top: 1px solid #111827; display: inline-block; min-width: 210px; padding-top: 4px; font-size: 9pt; }
    </style>
</head>
<body>
<div class="page">
    <h1>ДОГОВОР НА ДЕЛО</h1>
    <div class="num">бр. {{ $contract->number }} од {{ $d($contract->date) }}</div>

    <p>Склучен помеѓу:</p>
    <table class="parties">
        <tr><td style="width: 24px;">1.</td><td><strong>{{ $agency?->name }}</strong>{{ $agency?->address ? ', ' . $agency->address : '' }}{{ $agency?->city ? ', ' . $agency->city : '' }}, ЕДБ {{ $agency?->tax_number }}, застапувано од {{ $agency?->signatory_name ?: $agency?->authorized_person }} (во понатамошниот текст: Нарачател), и</td></tr>
        <tr><td>2.</td><td><strong>{{ $person?->name }}</strong>{{ $person?->address ? ', ' . $person->address : '' }}{{ $person?->city ? ', ' . $person->city : '' }}, ЕМБГ {{ $person?->embg }} (во понатамошниот текст: Изведувач).</td></tr>
    </table>

    <h2>Член 1 — Предмет</h2>
    <p>Изведувачот се обврзува за сметка на Нарачателот да ја изврши следната работа: {{ $contract->description }}</p>

    <h2>Член 2 — Рок</h2>
    <p>
        @if($contract->period_from || $contract->period_to)
            Работата ќе се изврши во периодот од {{ $d($contract->period_from) }} до {{ $d($contract->period_to) }}.
        @else
            Работата ќе се изврши во рок договорен меѓу страните.
        @endif
        Изведувачот работата ја врши самостојно, со свои средства и не засновува работен однос кај Нарачателот.
    </p>

    <h2>Член 3 — Надоместок</h2>
    <p>За извршената работа Нарачателот на Изведувачот ќе му исплати надоместок во бруто износ од <strong>{{ $m($contract->gross) }} денари</strong>, од кој согласно Законот за данокот на личен доход се пресметува и плаќа персонален данок на доход (вид приход {{ $contract->income_type_code }}{{ $incomeType ? ' — ' . $incomeType->name : '' }}):</p>
    <table class="calc">
        <tr><td>Бруто износ</td><td class="r">{{ $m($contract->gross) }} ден.</td></tr>
        @if($contract->normalized_costs > 0)
            <tr><td>Нормирани трошоци</td><td class="r">{{ $m($contract->normalized_costs) }} ден.</td></tr>
            <tr><td>Даночна основа</td><td class="r">{{ $m($contract->tax_base) }} ден.</td></tr>
        @endif
        <tr><td>Персонален данок на доход ({{ rtrim(rtrim(number_format($incomeType->tax_rate ?? 10, 2, ',', ''), '0'), ',') }}%)</td><td class="r">{{ $m($contract->tax) }} ден.</td></tr>
        <tr><td><strong>Нето износ за исплата</strong></td><td class="r"><strong>{{ $m($contract->net) }} ден.</strong></td></tr>
    </table>
    <p>Нето износот се исплаќа на трансакциската сметка на Изведувачот{{ $person?->bank_account ? ' бр. ' . $person->bank_account : '' }}{{ $person?->bank_name ? ' во ' . $person->bank_name : '' }}, по извршената работа, преку електронската пресметка во системот е-ПДД на Управата за јавни приходи.</p>

    <h2>Член 4 — Завршни одредби</h2>
    <p>За сè што не е предвидено со овој договор се применуваат одредбите од Законот за облигационите односи. Евентуалните спорови страните ќе ги решаваат спогодбено, а доколку тоа не е можно — надлежен е судот според седиштето на Нарачателот. Договорот е составен во два истоветни примероци, по еден за секоја страна.</p>

    <div class="sign">
        <div><span class="line">НАРАЧАТЕЛ<br>{{ $agency?->name }}</span></div>
        <div><span class="line">ИЗВЕДУВАЧ<br>{{ $person?->name }}</span></div>
    </div>
</div>
</body>
</html>

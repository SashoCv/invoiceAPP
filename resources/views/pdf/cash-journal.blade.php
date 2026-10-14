<!DOCTYPE html>
<html lang="mk">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Благајнички дневник {{ $from }}–{{ $to }}</title>
    @php $m = fn ($n) => number_format((float) $n, 2, ',', '.'); $balance = $opening; @endphp
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5pt; color: #111827; }
        .page { padding: 26px 32px; }
        h1 { font-size: 13pt; text-align: center; margin-bottom: 2px; }
        .sub { text-align: center; color: #4b5563; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #9ca3af; padding: 3px 5px; }
        th { background: #f3f4f6; }
        .r { text-align: right; white-space: nowrap; }
        tr.day td { background: #f9fafb; font-weight: bold; }
    </style>
</head>
<body>
<div class="page">
    <div><strong>{{ $agency?->name }}</strong> · ЕДБ {{ $agency?->tax_number }}</div>
    <h1>БЛАГАЈНИЧКИ ДНЕВНИК</h1>
    <div class="sub">од {{ $from }} до {{ $to }}</div>
    <table>
        <thead><tr><th>Датум</th><th>Број</th><th>Опис / партнер</th><th class="r">Прием</th><th class="r">Издаток</th><th class="r">Салдо</th></tr></thead>
        <tbody>
            <tr class="day"><td colspan="5">Почетно салдо</td><td class="r">{{ $m($opening) }}</td></tr>
            @foreach($entries->groupBy(fn ($e) => $e->date->toDateString()) as $day => $rows)
                @foreach($rows as $e)
                    @php $balance += $e->type === 'in' ? $e->amount : -$e->amount; @endphp
                    <tr>
                        <td>{{ $e->date->format('d.m.Y') }}</td>
                        <td>{{ $e->number }}</td>
                        <td>{{ $e->description }}{{ ($e->client || $e->person) ? ' — ' . ($e->client?->company ?: $e->client?->name ?: $e->person) : '' }}</td>
                        <td class="r">{{ $e->type === 'in' ? $m($e->amount) : '' }}</td>
                        <td class="r">{{ $e->type === 'out' ? $m($e->amount) : '' }}</td>
                        <td class="r">{{ $m($balance) }}</td>
                    </tr>
                @endforeach
                <tr class="day"><td colspan="3">Салдо на {{ \Carbon\Carbon::parse($day)->format('d.m.Y') }}</td><td class="r">{{ $m($rows->where('type', 'in')->sum('amount')) }}</td><td class="r">{{ $m($rows->where('type', 'out')->sum('amount')) }}</td><td class="r">{{ $m($balance) }}</td></tr>
            @endforeach
        </tbody>
    </table>
</div>
</body>
</html>

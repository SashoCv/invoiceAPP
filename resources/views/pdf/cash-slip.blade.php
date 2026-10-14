<!DOCTYPE html>
<html lang="mk">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ $entry->type === 'in' ? 'Уплатница' : 'Исплатница' }} {{ $entry->number }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #111827; }
        .slip { margin: 30px 40px; border: 2px solid #111827; padding: 18px 22px; }
        .top { display: table; width: 100%; }
        .top > div { display: table-cell; vertical-align: top; }
        h1 { font-size: 15pt; letter-spacing: 1px; }
        .row { margin-top: 10px; border-bottom: 1px dotted #6b7280; padding-bottom: 3px; }
        .label { color: #4b5563; font-size: 8.5pt; }
        .amount { font-size: 14pt; font-weight: bold; }
        .sign { margin-top: 34px; display: table; width: 100%; }
        .sign > div { display: table-cell; width: 33%; text-align: center; font-size: 8.5pt; }
        .line { border-top: 1px solid #111827; display: inline-block; min-width: 150px; padding-top: 3px; }
    </style>
</head>
<body>
<div class="slip">
    <div class="top">
        <div><strong>{{ $agency?->name }}</strong><br><span class="label">ЕДБ {{ $agency?->tax_number }}</span></div>
        <div style="text-align: right;"><h1>{{ $entry->type === 'in' ? 'УПЛАТНИЦА' : 'ИСПЛАТНИЦА' }}</h1>бр. {{ $entry->number }} · {{ $entry->date->format('d.m.Y') }}</div>
    </div>
    <div class="row"><span class="label">{{ $entry->type === 'in' ? 'Уплатил' : 'Примил' }}:</span> {{ $entry->client?->company ?: $entry->client?->name ?: $entry->person }}</div>
    <div class="row"><span class="label">Основ:</span> {{ $entry->description }}</div>
    <div class="row"><span class="label">Износ:</span> <span class="amount">{{ number_format($entry->amount, 2, ',', '.') }} ден.</span></div>
    <div class="sign">
        <div><span class="line">Благајник</span></div>
        <div><span class="line">{{ $entry->type === 'in' ? 'Уплатил' : 'Примил' }}</span></div>
        <div><span class="line">Одобрил</span></div>
    </div>
</div>
</body>
</html>

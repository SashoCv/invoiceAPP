{{-- Деловни книги за сметководителот: дневник, картица на конто, бруто-биланс (A4 положено) --}}
<!DOCTYPE html>
<html lang="mk">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 14mm 10mm 14mm 10mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 7.5pt; color: #111827; line-height: 1.3; }
        h1 { font-size: 12pt; margin: 0 0 2px; }
        .meta { color: #4b5563; margin-bottom: 8px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #f3f4f6; text-align: left; font-weight: bold; border-bottom: 1px solid #9ca3af; padding: 3px 4px; }
        td { border-bottom: 1px solid #e5e7eb; padding: 2px 4px; vertical-align: top; }
        td.n, th.n { text-align: right; white-space: nowrap; }
        tr.total td { font-weight: bold; border-top: 1px solid #6b7280; border-bottom: none; }
        .footer { position: fixed; bottom: -8mm; left: 0; right: 0; font-size: 6.5pt; color: #6b7280; }
    </style>
</head>
<body>
    <div class="footer">{{ $company }} · {{ $title }} · {{ $period }} · {{ now()->format('d.m.Y H:i') }}</div>
    <h1>{{ $title }}</h1>
    <div class="meta">{{ $company }} · {{ $period }}</div>
    @php $numeric = fn ($v) => is_int($v) || is_float($v); @endphp
    <table>
        <thead>
            <tr>
                @foreach ($head as $i => $h)
                    <th class="{{ $numeric($rows[0][$i] ?? ($totals[$i] ?? null)) ? 'n' : '' }}">{{ $h }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    @foreach ($row as $v)
                        <td class="{{ $numeric($v) ? 'n' : '' }}">{{ $numeric($v) ? number_format($v, 2, ',', '.') : $v }}</td>
                    @endforeach
                </tr>
            @endforeach
            <tr class="total">
                @foreach ($totals as $v)
                    <td class="{{ $numeric($v) ? 'n' : '' }}">{{ $numeric($v) ? number_format($v, 2, ',', '.') : $v }}</td>
                @endforeach
            </tr>
        </tbody>
    </table>
</body>
</html>

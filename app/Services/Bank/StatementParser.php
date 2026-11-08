<?php

namespace App\Services\Bank;

use Carbon\Carbon;
use RuntimeException;

/**
 * Чита извод од банка во стандарден формат и го враќа во ист облик за сите банки:
 *  - ISO 20022 camt.053 (XML) — стандардот што го нудат банките за корпоративни клиенти;
 *  - SWIFT MT940;
 *  - CSV од е-банкарство (колоните се препознаваат по заглавието).
 *
 * @return array{number: ?string, date: ?string, currency: ?string, account: ?string, opening: ?float, closing: ?float,
 *               transactions: array<int, array{date: string, type: string, amount: float, currency: ?string, name: ?string,
 *               account: ?string, tax_number: ?string, reference: ?string, purpose: ?string, external_id: ?string}>}
 */
class StatementParser
{
    /** Columns a CSV export can be mapped to (index into the row, or null) */
    public const CSV_FIELDS = ['date', 'amount', 'debit', 'credit', 'name', 'account', 'tax', 'reference', 'purpose', 'id'];

    /**
     * @param array<string, int|null>|null $mapping CSV only: column chosen per field, overriding the guess
     */
    public function parse(string $contents, string $fileName = '', ?array $mapping = null): array
    {
        $contents = $this->toUtf8($contents);
        $trimmed = ltrim($contents);

        if (str_starts_with($trimmed, '<') && str_contains($contents, 'BkToCstmrStmt')) {
            return ['format' => 'camt053'] + $this->camt053($contents);
        }
        if (preg_match('/^:20:|\n:20:|\{4:/', $contents) && str_contains($contents, ':61:')) {
            return ['format' => 'mt940'] + $this->mt940($contents);
        }
        if (preg_match('/\.(csv|xlsx?|ods)$/i', $fileName) || substr_count(strtok($contents, "\n") ?: '', ';') + substr_count(strtok($contents, "\n") ?: '', ',') >= 3) {
            return ['format' => 'csv'] + $this->csv($contents, $mapping);
        }

        throw new RuntimeException(__('bank.unknown_format'));
    }

    private function camt053(string $xml): array
    {
        $doc = new \DOMDocument();
        if (!@$doc->loadXML($xml)) {
            throw new RuntimeException(__('bank.unknown_format'));
        }
        $xp = new \DOMXPath($doc);
        $xp->registerNamespace('c', $doc->documentElement->namespaceURI ?: '');
        $ns = $doc->documentElement->namespaceURI ? 'c:' : '';
        $q = fn (string $path, $ctx = null) => (($n = $xp->query($this->nsPath($path, $ns), $ctx)) && $n->length) ? trim($n->item(0)->textContent) : null;

        $stmt = $xp->query($this->nsPath('//Stmt', $ns))->item(0);
        $balance = function (string $code) use ($xp, $ns, $stmt) {
            foreach ($xp->query($this->nsPath('Bal', $ns), $stmt) as $bal) {
                $cd = $xp->query($this->nsPath('Tp/CdOrPrtry/Cd', $ns), $bal)->item(0)?->textContent;
                if ($cd === $code) {
                    $amt = (float) $xp->query($this->nsPath('Amt', $ns), $bal)->item(0)?->textContent;
                    $sign = $xp->query($this->nsPath('CdtDbtInd', $ns), $bal)->item(0)?->textContent === 'DBIT' ? -1 : 1;
                    return $amt * $sign;
                }
            }
            return null;
        };

        $transactions = [];
        foreach ($xp->query($this->nsPath('Ntry', $ns), $stmt) as $ntry) {
            $credit = $q('CdtDbtInd', $ntry) === 'CRDT';
            $party = $credit ? 'Dbtr' : 'Cdtr';
            $tx = $xp->query($this->nsPath('NtryDtls/TxDtls', $ns), $ntry)->item(0) ?? $ntry;
            $amtNode = $xp->query($this->nsPath('Amt', $ns), $ntry)->item(0);
            $transactions[] = [
                'date' => Carbon::parse($q('BookgDt/Dt', $ntry) ?? $q('ValDt/Dt', $ntry))->toDateString(),
                'type' => $credit ? 'income' : 'expense',
                'amount' => (float) $amtNode?->textContent,
                'currency' => $amtNode?->getAttribute('Ccy') ?: null,
                'name' => $q("RltdPties/{$party}/Nm", $tx) ?? $q("RltdPties/{$party}/Pty/Nm", $tx),
                'account' => $q("RltdPties/{$party}Acct/Id/IBAN", $tx) ?? $q("RltdPties/{$party}Acct/Id/Othr/Id", $tx),
                'tax_number' => $q("RltdPties/{$party}/Id/OrgId/Othr/Id", $tx) ?? $q("RltdPties/{$party}/Pty/Id/OrgId/Othr/Id", $tx),
                'reference' => $q('RmtInf/Strd/CdtrRefInf/Ref', $tx) ?? $q('Refs/EndToEndId', $tx),
                'purpose' => $q('RmtInf/Ustrd', $tx) ?? $q('AddtlNtryInf', $ntry),
                'external_id' => $q('AcctSvcrRef', $ntry) ?? $q('NtryRef', $ntry) ?? $q('Refs/AcctSvcrRef', $tx),
            ];
        }

        return [
            'number' => $q('ElctrncSeqNb', $stmt) ?? $q('LglSeqNb', $stmt) ?? $q('Id', $stmt),
            'date' => ($d = $q('CreDtTm', $stmt) ?? $q('FrToDt/ToDtTm', $stmt)) ? Carbon::parse($d)->toDateString() : ($transactions[0]['date'] ?? null),
            'currency' => $q('Acct/Ccy', $stmt),
            'account' => $q('Acct/Id/IBAN', $stmt) ?? $q('Acct/Id/Othr/Id', $stmt),
            'opening' => $balance('OPBD') ?? $balance('PRCD'),
            'closing' => $balance('CLBD'),
            'transactions' => $transactions,
        ];
    }

    private function nsPath(string $path, string $ns): string
    {
        if ($ns === '') {
            return $path;
        }
        return preg_replace('/(^|\/)([A-Za-z])/', '$1' . $ns . '$2', $path);
    }

    private function mt940(string $text): array
    {
        $text = str_replace("\r", '', $text);
        $amount = fn (string $s) => (float) str_replace(',', '.', $s);
        $date = fn (string $yymmdd) => Carbon::createFromFormat('ymd', $yymmdd)->toDateString();
        $result = ['number' => null, 'date' => null, 'currency' => null, 'account' => null, 'opening' => null, 'closing' => null, 'transactions' => []];

        if (preg_match('/:25:([^\n]+)/', $text, $m)) {
            $result['account'] = trim($m[1]);
        }
        if (preg_match('/:28C?:([^\n]+)/', $text, $m)) {
            $result['number'] = trim($m[1]);
        }
        if (preg_match('/:60[FM]:([CD])(\d{6})([A-Z]{3})([\d,]+)/', $text, $m)) {
            $result['opening'] = ($m[1] === 'D' ? -1 : 1) * $amount($m[4]);
            $result['currency'] = $m[3];
        }
        if (preg_match('/:62[FM]:([CD])(\d{6})([A-Z]{3})([\d,]+)/', $text, $m)) {
            $result['closing'] = ($m[1] === 'D' ? -1 : 1) * $amount($m[4]);
            $result['date'] = $date($m[2]);
        }

        // :61:YYMMDD[MMDD]C|D|RC|RD[funds code]amount N…//bank ref, then :86: details
        preg_match_all('/:61:(\d{6})(\d{4})?(R?[CD])[A-Z]?([\d,]+)([^\n]*)(?:\n(?!:)[^\n]*)*(?:\n:86:((?:[^\n]*\n?)(?:(?!:\d{2}[A-Z]?:)[^\n]*\n?)*))?/', $text, $all, PREG_SET_ORDER);
        $seen = [];
        foreach ($all as $m) {
            $details = $this->joinMt940Lines($m[6] ?? '');
            $credit = in_array($m[3], ['C', 'RD'], true);
            $bankRef = str_contains($m[5], '//') ? trim(explode('//', $m[5], 2)[1]) : null;
            // Сопствената сметка по „//“ не е повикување на број
            // ни „0000000000000000“ (банката нема повикување)
            $refFromBank = $bankRef && !preg_match('/^0+$/', $bankRef)
                && !str_ends_with(preg_replace('/\D/', '', (string) $result['account']), preg_replace('/\D/', '', $bankRef)) ? $bankRef : null;

            // Structured :86: (?20…?32 subfields) used by many banks
            $sub = [];
            if (preg_match_all('/\?(\d{2})([^?]*)/', $details, $sm, PREG_SET_ORDER)) {
                foreach ($sm as $s) {
                    $sub[$s[1]] = trim(($sub[$s[1]] ?? '') . ' ' . $s[2]);
                }
            }
            // Ознаки со коси црти (НЛБ и други): /BENM/сметка/BNAME/назив/PRPD/цел/CODE/шифра
            $tags = $sub ? [] : $this->slashTags($details);
            $pick = fn (array $keys) => collect($keys)->map(fn ($k) => $tags[$k] ?? null)->first(fn ($v) => $v !== null && $v !== '');

            if ($tags) {
                $purpose = $pick(['PRPD', 'REMI', 'PURP', 'DESC']);
                $code = $pick(['CODE']);
                $name = $pick(['BNAME', 'ONAME', 'ORDN', 'NAME', 'BENN']);
                $account = $pick(['BENM', 'ORDP', 'ACCT', 'IBAN', 'BACC', 'OACC']);
                $reference = $pick(['EREF', 'RFB', 'REF', 'PREF']) ?? $this->referenceFrom($purpose) ?? $refFromBank;
                $taxNumber = $pick(['EDB', 'TAXN', 'TAX']);
            } elseif ($details === '') {
                // Без :86: (на пр. девизен извод на НЛБ): останува само референцата од :61:
                $purpose = trim(preg_replace('/^N[A-Z]{3}/', '', trim($m[5]))) ?: null;
                $code = null;
                $name = null;
                $account = null;
                $reference = $refFromBank;
                $taxNumber = null;
            } else {
                $purpose = $sub ? trim(implode(' ', array_intersect_key($sub, array_flip(['20', '22', '23', '24', '25'])))) : $details;
                $code = null;
                $name = $sub['32'] ?? null;
                $account = $sub['31'] ?? null;
                $reference = $sub['21'] ?? $this->referenceFrom($details);
                $taxNumber = null;
            }

            // Уникатен ID на ставката: отпечаток од целиот запис (сметка + :61: + :86:).
            // Ознаката по „//“ не е уникатна кај сите банки — кај НЛБ таму е повикувањето или
            // дури сопствената сметка, па две различни провизии добиваа ист ID и втората се губеше.
            $fingerprint = md5(implode('|', [$result['account'], $m[1], $m[3], $m[4], trim($m[5]), $details]));
            $seen[$fingerprint] = ($seen[$fingerprint] ?? 0) + 1;
            $externalId = 'mt940:' . $fingerprint . ($seen[$fingerprint] > 1 ? ':' . $seen[$fingerprint] : '');

            $result['transactions'][] = [
                'date' => $date($m[1]),
                'type' => $credit ? 'income' : 'expense',
                'amount' => $amount($m[4]),
                'currency' => $result['currency'],
                'name' => $name ?: null,
                'account' => $account ? preg_replace('/\s+/', '', $account) : null,
                'tax_number' => $taxNumber ?: null,
                'reference' => $reference ?: null,
                'purpose' => trim(($purpose ?: '') . ($code ? " (шифра {$code})" : '')) ?: null,
                'external_id' => $externalId,
                // Стари увози го користеа „//“ делот како ID — да не се увезат повторно
                'legacy_ids' => $bankRef ? [$bankRef] : [],
            ];
        }
        $result['date'] ??= $result['transactions'] ? end($result['transactions'])['date'] : null;

        return $result;
    }

    private function csv(string $text, ?array $mapping = null): array
    {
        $lines = array_values(array_filter(preg_split('/\r\n|\n|\r/', $text), fn ($l) => trim($l) !== ''));
        $delimiter = substr_count($lines[0] ?? '', ';') >= substr_count($lines[0] ?? '', ',') ? ';' : ',';
        $rows = array_map(fn ($l) => str_getcsv($l, $delimiter, "\"", "\\"), $lines);

        // Извод „за печатење“ (на пр. НЛБ Excel): без колона за датум, износ во одлив / прилив
        if (!$mapping && ($printed = $this->printedStatement($rows))) {
            return $printed;
        }

        // Header row: the first row with a date-like and an amount-like column name
        $headerIndex = null;
        foreach ($rows as $i => $r) {
            $joined = mb_strtolower(implode('|', $r));
            if (preg_match('/датум|date/u', $joined) && preg_match('/износ|amount|должи|побарува|debit|credit|прилив|одлив|задолж|одобр|исплат|уплат/u', $joined)) {
                $headerIndex = $i;
                break;
            }
        }
        // Not recognised: the first row is taken as the header — guessed columns are offered for correcting
        $recognised = $headerIndex !== null;
        $headerIndex ??= 0;

        $find = function (array $patterns) use ($rows, $headerIndex) {
            foreach ($rows[$headerIndex] as $i => $h) {
                foreach ($patterns as $p) {
                    if (preg_match($p, mb_strtolower(trim($h)))) {
                        return $i;
                    }
                }
            }
            return null;
        };
        $col = [
            'date' => $find(['/датум на (валута|книжење)/u', '/^датум/u', '/date/']),
            'amount' => $find(['/^износ/u', '/amount/']),
            'debit' => $find(['/должи|одлив|debit|исплата|задолж/u']),
            'credit' => $find(['/побарува|прилив|credit|уплата|одобр/u']),
            'name' => $find(['/назив|налогодав|примач|корисник|партнер|комитент|name|partner/u']),
            'account' => $find(['/сметка|account|iban/u']),
            'tax' => $find(['/едб|даночен|tax/u']),
            'reference' => $find(['/повикување|референ|reference/u']),
            'purpose' => $find(['/цел|опис|намена|purpose|description/u']),
            'id' => $find(['/^ид|број на трансакција|transaction id|reference no/u']),
        ];
        $guessed = $col;
        if (!$recognised && !$mapping) {
            throw new CsvNeedsMappingException(__('bank.csv_pick_columns'), $this->csvTable($rows, $headerIndex, $col));
        }
        foreach ($mapping ?? [] as $field => $index) {
            if (in_array($field, self::CSV_FIELDS, true)) {
                $col[$field] = $index === null || $index === '' ? null : (int) $index;
            }
        }
        if ($col['date'] === null || ($col['amount'] === null && $col['debit'] === null && $col['credit'] === null)) {
            throw new CsvNeedsMappingException(__('bank.csv_pick_columns'), $this->csvTable($rows, $headerIndex, $col));
        }
        $num = function ($v) {
            $v = trim((string) $v);
            if ($v === '') {
                return 0.0;
            }
            // 1.234,56 or 1,234.56 or 1234.56
            if (preg_match('/,\d{1,2}$/', $v)) {
                $v = str_replace(['.', ' ', ','], ['', '', '.'], $v);
            } else {
                $v = str_replace([',', ' '], '', $v);
            }
            return (float) $v;
        };
        $parseDate = function ($v) {
            $v = trim((string) $v);
            foreach (['d.m.Y', 'd.m.y', 'Y-m-d', 'd/m/Y', 'd-m-Y'] as $f) {
                try {
                    return Carbon::createFromFormat($f, substr($v, 0, strlen(date($f))))->toDateString();
                } catch (\Throwable) {
                }
            }
            return Carbon::parse($v)->toDateString();
        };

        $transactions = [];
        foreach (array_slice($rows, $headerIndex + 1) as $r) {
            if ($col['date'] === null || empty($r[$col['date']])) {
                continue;
            }
            if ($col['amount'] !== null) {
                $signed = $num($r[$col['amount']] ?? 0);
            } else {
                $signed = $num($r[$col['credit']] ?? 0) - $num($r[$col['debit']] ?? 0);
            }
            if (abs($signed) < 0.005) {
                continue;
            }
            try {
                $date = $parseDate($r[$col['date']]);
            } catch (\Throwable) {
                continue;
            }
            $purpose = $col['purpose'] !== null ? trim($r[$col['purpose']] ?? '') : null;
            $transactions[] = [
                'date' => $date,
                'type' => $signed > 0 ? 'income' : 'expense',
                'amount' => abs($signed),
                'currency' => null,
                'name' => $col['name'] !== null ? trim($r[$col['name']] ?? '') ?: null : null,
                'account' => $col['account'] !== null ? trim($r[$col['account']] ?? '') ?: null : null,
                'tax_number' => $col['tax'] !== null ? trim($r[$col['tax']] ?? '') ?: null : null,
                'reference' => $col['reference'] !== null ? trim($r[$col['reference']] ?? '') ?: $this->referenceFrom($purpose) : $this->referenceFrom($purpose),
                'purpose' => $purpose ?: null,
                'external_id' => $col['id'] !== null ? trim($r[$col['id']] ?? '') ?: null : null,
            ];
        }

        return [
            // What the user sees and can correct in the preview
            'csv' => $this->csvTable($rows, $headerIndex, $col) + ['guessed' => $guessed],
            'number' => null,
            'date' => $transactions ? max(array_column($transactions, 'date')) : null,
            'currency' => null,
            'account' => null,
            'opening' => null,
            'closing' => null,
            'transactions' => $transactions,
        ];
    }

    /**
     * Извод во изглед за печатење (НЛБ „Denarski Izvod“ во Excel): заглавие „Р.бр | Примач-Налогодавач |
     * Банка | Сметка | Износ (одлив / прилив) | Шифра | Опис | Податоци за рекламација“, датумот и
     * салдата се над / под табелата. „Податоци за рекламација“ е уникатниот број на ставката.
     */
    private function printedStatement(array $rows): ?array
    {
        $low = fn ($v) => mb_strtolower(trim((string) $v));
        $h = null;
        foreach ($rows as $i => $r) {
            $joined = implode('|', array_map($low, $r));
            if (preg_match('/примач.{0,3}налогодавач|налогодавач.{0,3}примач/u', $joined) && str_contains($joined, 'износ')) {
                $h = $i;
                break;
            }
        }
        if ($h === null) {
            return null;
        }
        $head = array_map($low, $rows[$h]);
        $sub = array_map($low, $rows[$h + 1] ?? []);
        $find = function (array $cells, string $re) {
            foreach ($cells as $i => $v) {
                if (preg_match($re, $v)) {
                    return $i;
                }
            }
            return null;
        };
        $out = $find($sub, '/^одлив/u');
        $in = $find($sub, '/^прилив/u');
        if ($out === null || $in === null) {
            return null;
        }
        $col = ['rb' => $find($head, '/^р\.?\s*бр/u') ?? 0, 'name' => $find($head, '/примач|налогодавач/u'), 'account' => $find($head, '/^сметка/u'), 'code' => $find($head, '/шифра/u'),
            'purpose' => $find($head, '/^опис|цел/u'), 'id' => $find($head, '/рекламац/u')];

        $num = function ($v) {
            $v = trim((string) $v);
            if ($v === '') {
                return 0.0;
            }
            $v = preg_match('/,\d{1,2}$/', $v) ? str_replace(['.', ' ', ','], ['', '', '.'], $v) : str_replace([',', ' '], '', $v);

            return (float) $v;
        };

        // Над табелата: број на извод, датум, сметка, стара / нова состојба
        $meta = ['number' => null, 'date' => null, 'account' => null, 'opening' => null, 'closing' => null];
        foreach ($rows as $i => $r) {
            $cells = array_values(array_filter(array_map(fn ($v) => trim((string) $v), $r), fn ($v) => $v !== ''));
            $first = mb_strtolower($cells[0] ?? '');
            if (!$meta['number'] && str_contains($first, 'извод') && isset($cells[1])) {
                $meta['number'] = $cells[1];
            }
            if (!$meta['date']) {
                foreach ($cells as $c) {
                    if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $c, $d)) {
                        $meta['date'] = "{$d[3]}-{$d[2]}-{$d[1]}";
                        break;
                    }
                }
            }
            if (!$meta['account'] && $first === 'сметка' && isset($cells[1])) {
                $meta['account'] = preg_replace('/[^0-9A-Z]/', '', strtoupper($cells[1]));
            }
            if (preg_match('/стара состојба/u', $first) && $i > $h && isset($cells[1])) {
                $meta['opening'] = $num($cells[1]);
            }
            if (preg_match('/нова состојба/u', $first) && $i > $h && isset($cells[1])) {
                $meta['closing'] = $num($cells[1]);
            }
        }

        $transactions = [];
        foreach (array_slice($rows, $h + 2) as $r) {
            $rb = trim((string) ($r[$col['rb']] ?? ''));
            $name = $col['name'] !== null ? trim((string) ($r[$col['name']] ?? '')) : '';
            // Ред со податоци: редниот број е број, а називот не е број (го прескокнува редот „1 2 3 4…“)
            if (!preg_match('/^\d+$/', $rb) || $name === '' || preg_match('/^\d+$/', $name)) {
                continue;
            }
            $signed = $num($r[$in] ?? 0) - $num($r[$out] ?? 0);
            if (abs($signed) < 0.005) {
                continue;
            }
            $purpose = $col['purpose'] !== null ? trim((string) ($r[$col['purpose']] ?? '')) : '';
            // „…/з/16030170/о/16030170“ = повикување на број за задолжување / одобрување
            $reference = null;
            if (preg_match('~/з/([^/]*)/о/([^/\s]*)\s*$~u', $purpose, $ref)) {
                $reference = ($signed > 0 ? $ref[2] : $ref[1]) ?: ($ref[1] ?: $ref[2]);
                $purpose = trim(preg_replace('~/з/[^/]*/о/[^/\s]*\s*$~u', '', $purpose));
            } elseif (preg_match('~/з/([^/\s]+)\s*$~u', $purpose, $ref)) {
                $reference = $ref[1];
                $purpose = trim(preg_replace('~/з/[^/\s]+\s*$~u', '', $purpose));
            }
            // сопствената сметка (без „MK07“ префиксот) не е повикување
            if ($reference && $meta['account'] && str_ends_with(preg_replace('/\D/', '', $meta['account']), preg_replace('/\D/', '', $reference))) {
                $reference = null;
            }
            $code = $col['code'] !== null ? trim((string) ($r[$col['code']] ?? '')) : '';
            $transactions[] = [
                'date' => $meta['date'] ?? now()->toDateString(),
                'type' => $signed > 0 ? 'income' : 'expense',
                'amount' => abs($signed),
                'currency' => null,
                'name' => $name,
                'account' => $col['account'] !== null ? (preg_replace('/[^0-9A-Z]/', '', strtoupper((string) ($r[$col['account']] ?? ''))) ?: null) : null,
                'tax_number' => null,
                'reference' => $reference ?: $this->referenceFrom($purpose),
                'purpose' => trim($purpose . ($code !== '' ? " (шифра {$code})" : '')) ?: null,
                'external_id' => $col['id'] !== null ? (trim((string) ($r[$col['id']] ?? '')) ?: null) : null,
            ];
        }

        return [
            'csv' => null,
            'number' => $meta['number'],
            'date' => $meta['date'],
            'currency' => null,
            'account' => $meta['account'],
            'opening' => $meta['opening'],
            'closing' => $meta['closing'],
            'transactions' => $transactions,
        ];
    }

    private function csvTable(array $rows, int $headerIndex, array $mapping): array
    {
        $headers = array_map(fn ($h) => trim((string) $h), $rows[$headerIndex] ?? []);

        return [
            'headers' => $headers,
            'sample' => array_slice($rows, $headerIndex + 1, 5),
            'mapping' => $mapping,
            'signature' => self::csvSignature($headers),
        ];
    }

    /** Same bank export → same header row → same saved column choice */
    public static function csvSignature(array $headers): string
    {
        return sha1(implode('|', array_map(fn ($h) => mb_strtolower(trim((string) $h)), $headers)));
    }

    /** Excel / OpenDocument sheet → semicolon CSV, so it goes through the CSV reader */
    public static function spreadsheetToCsv(string $path): string
    {
        // Банките често оставаат празен активен лист („Sheet2“) — се зема листот со најмногу податоци
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
        $sheet = collect($book->getAllSheets())
            ->sortByDesc(fn ($ws) => count(array_filter($ws->toArray(null, true, true, false), fn ($r) => array_filter($r, fn ($v) => $v !== null && $v !== '') !== [])))
            ->first() ?? $book->getActiveSheet();
        $out = fopen('php://temp', 'r+');
        foreach ($sheet->toArray(null, true, true, false) as $row) {
            if (array_filter($row, fn ($v) => $v !== null && $v !== '') === []) {
                continue;
            }
            fputcsv($out, array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('d.m.Y') : (string) $v, $row), ';', '"', '\\');
        }
        rewind($out);

        return stream_get_contents($out);
    }

    /** „Повикување на број“ written inside the purpose text */
    private function referenceFrom(?string $text): ?string
    {
        if ($text && preg_match('/(?:повик\w*\s*(?:на\s*)?(?:бр(?:ој)?\.?)?|ref\w*)[:\s]*([A-Za-zА-Яа-я0-9\-\/]+)/iu', $text, $m)) {
            return $m[1];
        }
        return null;
    }

    /**
     * :86: редовите се кршат на фиксна ширина (65 знаци) и среде збор. Полн ред се спојува
     * без празно место („Дн“ + „евна“ = „Дневна“), пократок ред со празно место.
     */
    private function joinMt940Lines(string $block): string
    {
        $lines = array_values(array_filter(explode("\n", str_replace("\r", '', $block)), fn ($l) => $l !== ''));
        $out = '';
        foreach ($lines as $i => $line) {
            if ($i > 0) {
                $out .= mb_strlen($lines[$i - 1]) >= 65 ? '' : ' ';
            }
            $out .= $line;
        }

        return trim(preg_replace('/[ \t]+/', ' ', $out));
    }

    /** /TAG/вредност/TAG/вредност… → ['TAG' => 'вредност'] (само ознаки со големи латинични букви) */
    private function slashTags(string $details): array
    {
        if (!preg_match('~^/[A-Z]{3,5}/~', $details)) {
            return [];
        }
        $parts = preg_split('~/([A-Z]{3,5})/~', $details, -1, PREG_SPLIT_DELIM_CAPTURE);
        $tags = [];
        for ($i = 1; $i < count($parts) - 1; $i += 2) {
            $tags[$parts[$i]] = trim(($tags[$parts[$i]] ?? '') . ' ' . trim($parts[$i + 1], " /"));
        }

        return $tags;
    }

    private function toUtf8(string $s): string
    {
        if (str_starts_with($s, "\xEF\xBB\xBF")) {
            $s = substr($s, 3);
        }
        if (!mb_check_encoding($s, 'UTF-8')) {
            $s = mb_convert_encoding($s, 'UTF-8', 'Windows-1251');
        }
        return $s;
    }
}

<?php

namespace App\Services\Bank;

use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Reads a bank statement in any layout (PDF, scan, Excel, an unknown text export) with Claude
 * and returns it in the same shape as StatementParser. Only used when the user asks for it,
 * since the statement's contents are sent to the AI service.
 */
class AiStatementReader
{
    private const MAX_TEXT = 200_000;

    private const TOOL = [
        'name' => 'bank_statement',
        'description' => 'The bank statement read from the document.',
        'input_schema' => [
            'type' => 'object',
            'properties' => [
                'number' => ['type' => ['string', 'null'], 'description' => 'Statement number (Извод бр.)'],
                'date' => ['type' => ['string', 'null'], 'description' => 'Statement date, YYYY-MM-DD'],
                'currency' => ['type' => ['string', 'null'], 'description' => 'ISO currency code of the account, e.g. MKD, EUR'],
                'account' => ['type' => ['string', 'null'], 'description' => 'Account number or IBAN the statement is for (the holder, not a counterparty)'],
                'opening' => ['type' => ['number', 'null'], 'description' => 'Opening balance (Почетна состојба / претходно салдо)'],
                'closing' => ['type' => ['number', 'null'], 'description' => 'Closing balance (Нова состојба / крајно салдо)'],
                'transactions' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'date' => ['type' => 'string', 'description' => 'Booking or value date, YYYY-MM-DD'],
                            'direction' => ['type' => 'string', 'enum' => ['in', 'out'], 'description' => 'in = money received (прилив, побарува), out = money paid (одлив, должи)'],
                            'amount' => ['type' => 'number', 'description' => 'Positive amount'],
                            'name' => ['type' => ['string', 'null'], 'description' => 'Counterparty name (налогодавач / примач)'],
                            'account' => ['type' => ['string', 'null'], 'description' => 'Counterparty account or IBAN'],
                            'tax_number' => ['type' => ['string', 'null'], 'description' => 'Counterparty tax number (ЕДБ) if shown'],
                            'reference' => ['type' => ['string', 'null'], 'description' => 'Payment reference (повикување на број)'],
                            'purpose' => ['type' => ['string', 'null'], 'description' => 'Purpose / description (цел на дознака)'],
                            'id' => ['type' => ['string', 'null'], 'description' => "Bank's transaction id if shown"],
                        ],
                        'required' => ['date', 'direction', 'amount'],
                    ],
                ],
            ],
            'required' => ['transactions'],
        ],
    ];

    public function enabled(): bool
    {
        return (bool) config('services.anthropic.key');
    }

    /** @param string $path stored upload; $fileName the user's original name (for the type) */
    public function read(string $path, string $fileName): array
    {
        if (!$this->enabled()) {
            throw new RuntimeException(__('bank.ai_not_configured'));
        }

        $response = Http::withHeaders([
            'x-api-key' => config('services.anthropic.key'),
            'anthropic-version' => '2023-06-01',
        ])->timeout(180)->post('https://api.anthropic.com/v1/messages', [
            'model' => config('services.anthropic.model'),
            'max_tokens' => 32000,
            'tools' => [self::TOOL],
            'tool_choice' => ['type' => 'tool', 'name' => 'bank_statement'],
            'messages' => [[
                'role' => 'user',
                'content' => [...$this->contentBlocks($path, $fileName), [
                    'type' => 'text',
                    'text' => "This is a bank statement (извод) from a Macedonian bank, usually in Macedonian Cyrillic. "
                        . "Read every transaction line in order. Use amounts as numbers (1.234,56 means 1234.56). "
                        . "Do not invent lines; skip subtotal and balance rows. Leave a field null when the document does not show it.",
                ]],
            ]],
        ]);

        if ($response->failed()) {
            throw new RuntimeException(__('bank.ai_failed', ['error' => $response->json('error.message') ?? $response->status()]));
        }
        if ($response->json('stop_reason') === 'max_tokens') {
            throw new RuntimeException(__('bank.ai_too_long'));
        }
        $input = collect($response->json('content', []))->firstWhere('type', 'tool_use')['input'] ?? null;
        if (!is_array($input)) {
            throw new RuntimeException(__('bank.ai_failed', ['error' => 'no result']));
        }

        return $this->normalise($input);
    }

    /** The AI's answer in StatementParser's shape, dropping lines that are not usable */
    public function normalise(array $input): array
    {
        $date = function ($v) {
            try {
                return $v ? Carbon::parse($v)->toDateString() : null;
            } catch (\Throwable) {
                return null;
            }
        };
        $transactions = [];
        foreach ($input['transactions'] ?? [] as $t) {
            $d = $date($t['date'] ?? null);
            $amount = round(abs((float) ($t['amount'] ?? 0)), 2);
            if (!$d || $amount < 0.005) {
                continue;
            }
            $transactions[] = [
                'date' => $d,
                'type' => ($t['direction'] ?? '') === 'in' ? 'income' : 'expense',
                'amount' => $amount,
                'currency' => null,
                'name' => $t['name'] ?? null,
                'account' => $t['account'] ?? null,
                'tax_number' => $t['tax_number'] ?? null,
                'reference' => $t['reference'] ?? null,
                'purpose' => $t['purpose'] ?? null,
                'external_id' => isset($t['id']) && $t['id'] !== '' ? (string) $t['id'] : null,
            ];
        }
        $currency = strtoupper((string) ($input['currency'] ?? ''));

        return [
            'format' => 'ai',
            'number' => $input['number'] ?? null,
            'date' => $date($input['date'] ?? null) ?? ($transactions ? max(array_column($transactions, 'date')) : null),
            'currency' => preg_match('/^[A-Z]{3}$/', $currency) ? $currency : null,
            'account' => $input['account'] ?? null,
            'opening' => isset($input['opening']) ? (float) $input['opening'] : null,
            'closing' => isset($input['closing']) ? (float) $input['closing'] : null,
            'transactions' => $transactions,
        ];
    }

    private function contentBlocks(string $path, string $fileName): array
    {
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $data = fn () => base64_encode(file_get_contents($path));

        return match (true) {
            $ext === 'pdf' => [['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $data()]]],
            in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'gif'], true) => [[
                'type' => 'image',
                'source' => ['type' => 'base64', 'media_type' => $ext === 'jpg' ? 'image/jpeg' : 'image/' . $ext, 'data' => $data()],
            ]],
            in_array($ext, ['xlsx', 'xls', 'ods'], true) => [['type' => 'text', 'text' => mb_substr(StatementParser::spreadsheetToCsv($path), 0, self::MAX_TEXT)]],
            default => [['type' => 'text', 'text' => mb_substr($this->text($path), 0, self::MAX_TEXT)]],
        };
    }

    private function text(string $path): string
    {
        $s = file_get_contents($path);
        return mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'Windows-1251');
    }
}

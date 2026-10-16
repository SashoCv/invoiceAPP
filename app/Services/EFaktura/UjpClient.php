<?php

namespace App\Services\EFaktura;

use App\Models\EfakturaSetting;
use App\Models\Invoice;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * API на системот е-Фактура (УЈП), според „API Спецификација“ на efakturawiki.ujp.gov.mk:
 *  - шифрарници и регистар:  {base}/einvoice_api/api/v1/…   (заглавија X-EUJP-ID, X-EDB)
 *  - праќање на документ:     {base}/JSONReceiver/api/v1/sales-invoices/send  (+ X-SERIAL-NUMBER, X-DOC-TYPE-CODE, тело {jws})
 *  - статуси, PDF, JSON:      потпишани барања (JWS) со requestTimestamp (време на Скопје, ±5 минути)
 * Ограничување: 1 барање во секунда по корисник.
 */
class UjpClient
{
    private ?JwsSigner $signer = null;

    /** Последна грешка од УЈП (за приказ при тест на врската) */
    public ?string $lastError = null;

    public function __construct(private EfakturaSetting $settings, private string $edb)
    {
    }

    public static function for(\App\Models\User $user): self
    {
        $settings = EfakturaSetting::firstWhere('user_id', $user->id);
        if (!$settings || !$settings->isReady()) {
            throw new RuntimeException(__('efaktura.not_configured'));
        }

        return new self($settings, EFakturaDocument::tin($user->agency?->tax_number) ?? '');
    }

    /** Серверско време на УЈП во формат за requestTimestamp (за да не зависиме од часовникот на серверот) */
    public function timestamp(): string
    {
        try {
            $r = Http::timeout(10)->get($this->settings->baseUrl() . '/einvoice_api/api/v1/server-time');
            if ($r->ok() && $r->json('timestamp')) {
                return $r->json('timestamp');
            }
        } catch (\Throwable) {
        }

        return now('Europe/Skopje')->format('Y-m-d\TH:i:s');
    }

    /** Податоци за даночен обврзник од регистарот на УЈП (назив и адреса мора да се исти во документот) */
    public function company(string $tin): ?array
    {
        if ($cached = Cache::get("ujp-company-{$this->settings->environment}-{$tin}")) {
            return $cached;
        }
        $result = (function () use ($tin) {
            $r = $this->get("/einvoice_api/api/v1/companies/{$tin}");
            $c = $r->json('company');
            if (!$r->ok() || !$c) {
                $this->lastError = $this->error($r);
                return null;
            }

            return [
                'name' => $c['name'] ?? null,
                'vat_number' => $c['vatNumber'] ?? null,
                'address' => [
                    'streetAddress' => $c['address']['street'] ?? null,
                    'streetNumber' => $c['address']['number'] ?? null,
                    'postalCode' => $c['address']['zip'] ?? null,
                    'city' => $c['address']['city'] ?? null,
                ],
            ];
        })();
        if ($result) {
            Cache::put("ujp-company-{$this->settings->environment}-{$tin}", $result, now()->addDay());
        }

        return $result;
    }

    /** Испрати фактура: враќа EUID, QR линк и време на прием, или фрла исклучок со грешката од УЈП */
    public function send(Invoice $invoice): array
    {
        $doc = new EFakturaDocument();
        $invoice->loadMissing(['client', 'related', 'advances.advanceInvoice']);
        [$docType] = EFakturaDocument::docType($invoice);
        $buyer = EFakturaDocument::domesticCompanyBuyer($invoice) ? $this->company(EFakturaDocument::tin($invoice->client->tax_number)) : null;
        $document = $doc->build($invoice, $this->company($this->edb), $buyer);

        $timestamp = $this->timestamp();
        $jws = $this->signer()->sign(['requestTimestamp' => $timestamp, 'document' => $document]);

        $r = Http::timeout(60)->withHeaders($this->headers(true) + ['X-DOC-TYPE-CODE' => $docType])
            ->post($this->settings->baseUrl() . '/JSONReceiver/api/v1/sales-invoices/send', ['requestTimestamp' => $timestamp, 'jws' => $jws]);

        if (!$r->successful() || !$r->json('euid')) {
            throw new RuntimeException($this->error($r));
        }

        return ['euid' => $r->json('euid'), 'qr_link' => $r->json('qr_link'), 'timestamp' => $r->json('timestamp'), 'message' => $r->json('message')];
    }

    /** Тековен статус на излезна фактура по EUID */
    public function currentStatus(string $euid): array
    {
        $r = $this->signedPost('/einvoice_api/api/v1/documents/sales-invoice/current-status', ['euid' => $euid]);

        return $r->json('docStatus') ?? throw new RuntimeException($this->error($r));
    }

    /** Промени на статуси на излезни фактури на датум */
    public function changes(string $date): array
    {
        $r = $this->signedPost('/einvoice_api/api/v1/documents/sales-invoice/changes', ['date' => $date . 'T00:00:00']);

        return $r->json('statusHistory') ?? [];
    }

    /** PDF од УЈП (Base64) за излезна фактура */
    public function pdf(string $euid): string
    {
        $r = $this->signedPost('/einvoice_api/api/v1/documents/sales-invoice/pdf', ['euid' => $euid]);

        return base64_decode((string) $r->json('pdfBase64')) ?: throw new RuntimeException($this->error($r));
    }

    /** EUID на влезни фактури во период */
    public function purchaseIds(string $from, string $to): array
    {
        return $this->signedPost('/einvoice_api/api/v1/documents/purchase-invoice/ids', ['dateFrom' => $from, 'dateTo' => $to])->json('euids') ?? [];
    }

    /** JSON (payload) на влезни фактури по EUID */
    public function purchasePayloads(array $euids): array
    {
        return $this->signedPost('/einvoice_api/api/v1/documents/purchase-invoice/payload/list', ['euids' => array_values($euids)])->json('invoices') ?? [];
    }

    /** Прифати или одбиј влезна фактура */
    public function acceptReject(string $euid, bool $accept, ?string $reasonCode = null, ?string $comment = null): void
    {
        $r = $this->signedPost('/einvoice_api/api/v1/documents/purchase-invoice/accept-reject',
            ['euid' => $euid, 'isAccepted' => $accept, 'rejectReasonCode' => $accept ? null : $reasonCode, 'comment' => $comment]);
        if (!$r->json('success')) {
            throw new RuntimeException($this->error($r));
        }
    }

    // ---------------------------------------------------------------- helpers

    private function get(string $path): Response
    {
        return Http::timeout(30)->withHeaders($this->headers(false))->get($this->settings->baseUrl() . $path);
    }

    private function signedPost(string $path, array $body): Response
    {
        $body = ['requestTimestamp' => $this->timestamp()] + $body;

        return Http::timeout(60)->withHeaders($this->headers(true))
            ->post($this->settings->baseUrl() . $path, ['jws' => $this->signer()->sign($body)]);
    }

    private function headers(bool $signed): array
    {
        $h = ['X-EUJP-ID' => $this->settings->eujp_id, 'X-EDB' => $this->edb, 'Accept' => 'application/json'];
        if ($signed) {
            $h['X-SERIAL-NUMBER'] = $this->settings->certificate_serial;
        }

        return $h;
    }

    private function signer(): JwsSigner
    {
        return $this->signer ??= new JwsSigner(Storage::disk('local')->get($this->settings->certificate_path), (string) $this->settings->certificate_password);
    }

    /** Порака за грешка од УЈП: код, опис и полиња со проблем */
    private function error(Response $r): string
    {
        $e = $r->json('errorStatus') ?? $r->json();
        $code = $e['errorCode'] ?? ('HTTP ' . $r->status());
        $msg = $e['errorMessage'] ?? $r->json('message') ?? mb_substr($r->body(), 0, 300);
        $props = $e['errorPropertyMap'] ?? null;

        return trim("{$code}: {$msg}" . ($props ? ' — ' . json_encode($props, JSON_UNESCAPED_UNICODE) : ''));
    }
}

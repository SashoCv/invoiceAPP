<?php

namespace App\Services\EFaktura;

use RuntimeException;

/**
 * JWS (JSON Web Signature, компактен облик) со RS256 и квалификуваниот сертификат на фирмата,
 * како што бара УЈП: BASE64URL(header).BASE64URL(payload).BASE64URL(RSA-SHA256(...)).
 */
class JwsSigner
{
    private $key;

    public function __construct(string $pkcs12, string $password)
    {
        $certs = self::read($pkcs12, $password);
        $this->key = openssl_pkey_get_private($certs['pkey']);
        if (!$this->key) {
            throw new RuntimeException(__('efaktura.cert_unreadable'));
        }
    }

    /** Сериски број, субјект и важност на сертификатот (за X-SERIAL-NUMBER и проверка) */
    public static function inspect(string $pkcs12, string $password): array
    {
        $certs = self::read($pkcs12, $password);
        $info = openssl_x509_parse($certs['cert']);

        return [
            'serial' => $info['serialNumberHex'] ?? $info['serialNumber'] ?? null,
            'serial_dec' => $info['serialNumber'] ?? null,
            'subject' => $info['subject']['CN'] ?? json_encode($info['subject'] ?? [], JSON_UNESCAPED_UNICODE),
            'valid_to' => isset($info['validTo_time_t']) ? date('Y-m-d', $info['validTo_time_t']) : null,
            'tax_number' => preg_replace('/\D/', '', (string) ($info['subject']['serialNumber'] ?? $info['subject']['organizationIdentifier'] ?? '')) ?: null,
        ];
    }

    /**
     * Read a .p12 / .pfx. Files exported from Windows often use legacy encryption (RC2 / 3DES)
     * that OpenSSL 3 refuses by default — then convert through the openssl CLI with -legacy.
     */
    private static function read(string $pkcs12, string $password): array
    {
        $certs = [];
        if (openssl_pkcs12_read($pkcs12, $certs, $password)) {
            return $certs;
        }
        $in = tempnam(sys_get_temp_dir(), 'p12');
        file_put_contents($in, $pkcs12);
        try {
            foreach (['-legacy', ''] as $flag) {
                $cmd = sprintf('openssl pkcs12 %s -in %s -nodes -passin env:P12PASS 2>/dev/null', $flag, escapeshellarg($in));
                $pem = shell_exec('P12PASS=' . escapeshellarg($password) . ' ' . $cmd);
                if ($pem && preg_match('/-----BEGIN (?:RSA |ENCRYPTED )?PRIVATE KEY-----.*?-----END (?:RSA |ENCRYPTED )?PRIVATE KEY-----/s', $pem, $k)
                    && preg_match('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', $pem, $c)) {
                    return ['pkey' => $k[0], 'cert' => $c[0]];
                }
            }
        } finally {
            @unlink($in);
        }

        throw new RuntimeException(__('efaktura.cert_unreadable'));
    }

    public function sign(array $payload): string
    {
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $input = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $b64(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
        if (!openssl_sign($input, $signature, $this->key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('JWS signing failed');
        }

        return $input . '.' . $b64($signature);
    }
}

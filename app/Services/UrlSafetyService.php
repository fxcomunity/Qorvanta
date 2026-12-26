<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Guards outbound HTTP, SMTP, and IMAP connections against Server-Side Request Forgery (SSRF).
 */
class UrlSafetyService
{
    /**
     * Validate that an external HTTP/HTTPS URL does not target loopback, link-local, or private network ranges.
     */
    public function assertSafeExternalUrl(string $url, string $label = 'URL'): void
    {
        $parsed = parse_url(trim($url));
        if (! is_array($parsed) || empty($parsed['scheme']) || empty($parsed['host'])) {
            throw new InvalidArgumentException("{$label} tidak valid.");
        }

        $scheme = strtolower($parsed['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException("{$label} hanya boleh menggunakan protokol HTTP atau HTTPS.");
        }

        $this->assertSafeHost($parsed['host'], $label);
    }

    /**
     * Validate that a hostname or IP does not point to internal metadata, loopback, or private networks.
     */
    public function assertSafeHost(string $host, string $label = 'Host'): void
    {
        $normalized = strtolower(trim($host, "[] \t\n\r\0\x0B"));
        if ($normalized === '') {
            throw new InvalidArgumentException("{$label} tidak boleh kosong.");
        }

        $blockedHosts = [
            'localhost',
            '127.0.0.1',
            '0.0.0.0',
            '::1',
            'metadata.google.internal',
            '169.254.169.254',
            '100.100.100.200',
        ];

        if (in_array($normalized, $blockedHosts, true) || str_ends_with($normalized, '.local') || str_ends_with($normalized, '.internal')) {
            throw new InvalidArgumentException("{$label} [{$host}] diblokir demi keamanan (alamat internal/metadata).");
        }

        if (filter_var($normalized, FILTER_VALIDATE_IP)) {
            $isPublic = filter_var(
                $normalized,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            );

            if ($isPublic === false) {
                throw new InvalidArgumentException("{$label} [{$host}] tidak boleh mengarah ke IP privat atau loopback.");
            }

            return;
        }

        // Resolve DNS records when not in unit test environment to prevent DNS rebinding / internal IP aliases.
        if (! app()->runningUnitTests()) {
            $ips = @gethostbynamel($normalized);
            if (is_array($ips)) {
                foreach ($ips as $ip) {
                    $isPublic = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
                    if ($isPublic === false) {
                        throw new InvalidArgumentException("{$label} [{$host}] mengarah ke IP internal yang diblokir.");
                    }
                }
            }
        }
    }
}

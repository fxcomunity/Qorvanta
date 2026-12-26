<?php

namespace App\Services;

use App\Models\WhatsappConnection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Handles WhatsApp device linking (QR / Pairing Code) and live notification delivery
 * across both System-managed gateways and User-owned gateways.
 */
class WhatsAppService
{
    public function __construct(
        private readonly PlatformControlService $platformControl,
    ) {}

    public function isReady(): bool
    {
        return Schema::hasTable('whatsapp_connections');
    }

    /**
     * Resolve effective driver, gateway URL, session name, and API token for a connection.
     *
     * @return array{driver: string, gateway_url: string, session_name: string, api_token: string}
     */
    public function resolveEndpoint(WhatsappConnection $conn): array
    {
        if (($conn->gateway_mode ?? 'custom') === 'system') {
            $sys = $this->platformControl->all()['whatsapp_system_gateway'] ?? [];

            return [
                'driver' => (string) ($sys['driver'] ?? 'waha'),
                'gateway_url' => rtrim((string) ($sys['gateway_url'] ?? ''), '/'),
                'session_name' => (string) ($sys['session_name'] ?? 'default') ?: 'default',
                'api_token' => (string) ($sys['api_token'] ?? ''),
            ];
        }

        return [
            'driver' => (string) $conn->driver,
            'gateway_url' => rtrim((string) $conn->gateway_url, '/'),
            'session_name' => (string) ($conn->session_name ?: 'default'),
            'api_token' => (string) ($conn->api_token_encrypted ?? ''),
        ];
    }

    /**
     * Normalize Indonesian/international phone number to digits (e.g. 0812... -> 62812...).
     */
    public function normalizePhone(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', trim($raw)) ?? '';
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        return $digits;
    }

    /**
     * Request a QR Code from WAHA/Evolution gateway or synthesize a quick pairing QR payload.
     *
     * @return array{ok: bool, qr_image_url: ?string, qr_text: ?string, message: string}
     */
    public function requestQrCode(WhatsappConnection $conn): array
    {
        $endpoint = $this->resolveEndpoint($conn);
        $driver = $endpoint['driver'];
        $session = $endpoint['session_name'];
        $base = $endpoint['gateway_url'];
        $headers = $this->gatewayHeaders($driver, $endpoint['api_token']);

        if ($driver === 'waha' && $base !== '') {
            try {
                // Ensure session exists/started first.
                Http::timeout(8)->withHeaders($headers)->post("{$base}/api/sessions", ['name' => $session]);

                $response = Http::timeout(10)
                    ->withHeaders($headers)
                    ->get("{$base}/api/{$session}/auth/qr", ['format' => 'image']);

                if ($response->successful()) {
                    $contentType = (string) $response->header('Content-Type');
                    $dataUri = str_starts_with($contentType, 'image/')
                        ? 'data:'.$contentType.';base64,'.base64_encode($response->body())
                        : ($response->json('data') ?? $response->json('qr'));

                    if (is_string($dataUri) && $dataUri !== '') {
                        $conn->update([
                            'status' => 'qr_ready',
                            'qr_payload' => $dataUri,
                            'last_error' => null,
                        ]);

                        return [
                            'ok' => true,
                            'qr_image_url' => $dataUri,
                            'qr_text' => null,
                            'message' => 'QR Code diterima dari WAHA Gateway. Scan lewat WhatsApp > Perangkat Tertaut.',
                        ];
                    }
                }
            } catch (Throwable $e) {
                $conn->update(['last_error' => $e->getMessage()]);
            }
        }

        if ($driver === 'evolution' && $base !== '') {
            try {
                $response = Http::timeout(10)
                    ->withHeaders($headers)
                    ->get("{$base}/instance/connect/{$session}");

                if ($response->successful()) {
                    $base64 = $response->json('base64') ?? $response->json('qrcode.base64');
                    $code = $response->json('code') ?? $response->json('qrcode.code');

                    if (is_string($base64) && $base64 !== '') {
                        $dataUri = str_starts_with($base64, 'data:image') ? $base64 : "data:image/png;base64,{$base64}";
                        $conn->update([
                            'status' => 'qr_ready',
                            'qr_payload' => $dataUri,
                            'last_error' => null,
                        ]);

                        return [
                            'ok' => true,
                            'qr_image_url' => $dataUri,
                            'qr_text' => is_string($code) ? $code : null,
                            'message' => 'QR Code diterima dari Evolution API. Scan lewat WhatsApp > Perangkat Tertaut.',
                        ];
                    }
                }
            } catch (Throwable $e) {
                $conn->update(['last_error' => $e->getMessage()]);
            }
        }

        // Fallback / API-token mode: issue a pairing code + wa.me deep-link QR payload.
        $code = $this->generateVerificationCode();
        $waText = rawurlencode("HERMES-LINK {$code}");
        $waLink = "https://wa.me/{$conn->phone_number}?text={$waText}";

        $conn->update([
            'status' => 'qr_ready',
            'pairing_code' => $code,
            'pairing_code_expires_at' => now()->addMinutes(15),
            'qr_payload' => $waLink,
        ]);

        return [
            'ok' => true,
            'qr_image_url' => 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&data='.rawurlencode($waLink),
            'qr_text' => $waLink,
            'message' => "QR Link & Kode Verifikasi [{$code}] siap. Scan QR atau kirim kode ke WhatsApp lalu klik Verifikasi.",
        ];
    }

    /**
     * Request an 8-digit WhatsApp pairing code (WAHA/Evolution) or generate a 6-digit Hermes verification code.
     *
     * @return array{ok: bool, code: string, message: string}
     */
    public function requestPairingCode(WhatsappConnection $conn): array
    {
        $endpoint = $this->resolveEndpoint($conn);
        $driver = $endpoint['driver'];
        $session = $endpoint['session_name'];
        $base = $endpoint['gateway_url'];
        $headers = $this->gatewayHeaders($driver, $endpoint['api_token']);

        if ($driver === 'waha' && $base !== '') {
            try {
                Http::timeout(8)->withHeaders($headers)->post("{$base}/api/sessions", ['name' => $session]);
                $response = Http::timeout(10)
                    ->withHeaders($headers)
                    ->post("{$base}/api/{$session}/auth/request-code", [
                        'phoneNumber' => $conn->phone_number,
                    ]);

                if ($response->successful()) {
                    $code = (string) ($response->json('code') ?? $response->json('pairingCode') ?? '');
                    if ($code !== '') {
                        $conn->update([
                            'status' => 'pairing_code',
                            'pairing_code' => $code,
                            'pairing_code_expires_at' => now()->addMinutes(10),
                            'last_error' => null,
                        ]);

                        return [
                            'ok' => true,
                            'code' => $code,
                            'message' => "Masukkan kode pairing [{$code}] di WhatsApp HP > Perangkat Tertaut > Tautkan dengan nomor telepon.",
                        ];
                    }
                }
            } catch (Throwable $e) {
                $conn->update(['last_error' => $e->getMessage()]);
            }
        }

        if ($driver === 'evolution' && $base !== '') {
            try {
                $response = Http::timeout(10)
                    ->withHeaders($headers)
                    ->get("{$base}/instance/connect/{$session}", [
                        'number' => $conn->phone_number,
                    ]);

                if ($response->successful()) {
                    $code = (string) ($response->json('pairingCode') ?? '');
                    if ($code !== '') {
                        $conn->update([
                            'status' => 'pairing_code',
                            'pairing_code' => $code,
                            'pairing_code_expires_at' => now()->addMinutes(10),
                            'last_error' => null,
                        ]);

                        return [
                            'ok' => true,
                            'code' => $code,
                            'message' => "Masukkan kode pairing [{$code}] di WhatsApp HP Anda.",
                        ];
                    }
                }
            } catch (Throwable $e) {
                $conn->update(['last_error' => $e->getMessage()]);
            }
        }

        $code = $this->generateVerificationCode();
        $conn->update([
            'status' => 'pairing_code',
            'pairing_code' => $code,
            'pairing_code_expires_at' => now()->addMinutes(15),
        ]);

        // For token-based providers (Fonnte/Wablas/Cloud API/Webhook), try delivering the verification code directly to WA.
        $delivered = $this->sendRawMessage($conn, "🔐 *Hermes Verification Code*: `{$code}`\nMasukkan kode ini di panel Hermes untuk mengaktifkan notifikasi WhatsApp.");

        return [
            'ok' => true,
            'code' => $code,
            'message' => $delivered['ok']
                ? "Kode verifikasi [{$code}] telah dikirim ke WhatsApp {$conn->phone_number}. Masukkan kode tersebut untuk menyambungkan."
                : "Kode pairing dibuat: [{$code}]. Gunakan kode ini untuk konfirmasi sambungan WhatsApp.",
        ];
    }

    /**
     * Verify pairing code or poll WAHA/Evolution session state to mark WhatsApp as connected.
     */
    public function verifyAndConnect(WhatsappConnection $conn, ?string $submittedCode = null): array
    {
        if ($submittedCode !== null && trim($submittedCode) !== '') {
            $expected = strtoupper(trim((string) $conn->pairing_code));
            $actual = strtoupper(trim($submittedCode));

            if ($expected === '' || ! hash_equals($expected, $actual)) {
                return [
                    'ok' => false,
                    'message' => 'Kode verifikasi tidak cocok atau sudah kedaluwarsa.',
                ];
            }

            if ($conn->pairing_code_expires_at && $conn->pairing_code_expires_at->isPast()) {
                return [
                    'ok' => false,
                    'message' => 'Kode verifikasi sudah kedaluwarsa. Minta kode baru.',
                ];
            }

            $conn->update([
                'status' => 'connected',
                'connected_at' => now(),
                'pairing_code' => null,
                'last_error' => null,
            ]);

            return [
                'ok' => true,
                'message' => "WhatsApp ({$conn->phone_number}) berhasil tersambung!",
            ];
        }

        // Otherwise check live status on WAHA/Evolution gateway.
        $endpoint = $this->resolveEndpoint($conn);
        $driver = $endpoint['driver'];
        $base = $endpoint['gateway_url'];
        $session = $endpoint['session_name'];
        $headers = $this->gatewayHeaders($driver, $endpoint['api_token']);

        if ($driver === 'waha' && $base !== '') {
            try {
                $res = Http::timeout(8)->withHeaders($headers)->get("{$base}/api/sessions/{$session}");
                $status = strtoupper((string) ($res->json('status') ?? ''));
                if (in_array($status, ['WORKING', 'CONNECTED'], true)) {
                    $conn->update(['status' => 'connected', 'connected_at' => now(), 'last_error' => null]);

                    return ['ok' => true, 'message' => 'WAHA session WORKING — WhatsApp tersambung!'];
                }

                return ['ok' => false, 'message' => "Status sesi WAHA saat ini: ".($status ?: 'SCAN_QR_CODE')];
            } catch (Throwable $e) {
                return ['ok' => false, 'message' => $e->getMessage()];
            }
        }

        if ($driver === 'evolution' && $base !== '') {
            try {
                $res = Http::timeout(8)->withHeaders($headers)->get("{$base}/instance/connectionState/{$session}");
                $state = strtolower((string) ($res->json('instance.state') ?? $res->json('state') ?? ''));
                if ($state === 'open') {
                    $conn->update(['status' => 'connected', 'connected_at' => now(), 'last_error' => null]);

                    return ['ok' => true, 'message' => 'Evolution instance OPEN — WhatsApp tersambung!'];
                }

                return ['ok' => false, 'message' => "Status Evolution saat ini: ".($state ?: 'connecting')];
            } catch (Throwable $e) {
                return ['ok' => false, 'message' => $e->getMessage()];
            }
        }

        return ['ok' => false, 'message' => 'Masukkan kode pairing atau klik Kirim Tes untuk verifikasi koneksi.'];
    }

    /**
     * Send a formatted Hermes alert/notification to WhatsApp.
     *
     * @return array{ok: bool, message: string}
     */
    public function sendNotification(WhatsappConnection $conn, string $title, string $body, string $severity = 'info'): array
    {
        $prefix = match ($severity) {
            'urgent' => '🚨 *HERMES ALERT*',
            'alert' => '🔔 *Hermes Notification*',
            default => '💬 *Hermes*',
        };

        $text = "{$prefix}\n*{$title}*\n\n{$body}";

        return $this->sendRawMessage($conn, $text);
    }

    /**
     * Dispatch a raw WhatsApp text message through the configured driver.
     *
     * @return array{ok: bool, message: string}
     */
    public function sendRawMessage(WhatsappConnection $conn, string $text): array
    {
        $phone = $this->normalizePhone($conn->phone_number);
        $endpoint = $this->resolveEndpoint($conn);
        $driver = $endpoint['driver'];
        $base = $endpoint['gateway_url'];
        $token = $endpoint['api_token'];
        $session = $endpoint['session_name'];

        try {
            $response = match ($driver) {
                'waha' => Http::timeout(12)
                    ->withHeaders($this->gatewayHeaders($driver, $token))
                    ->post("{$base}/api/sendText", [
                        'session' => $session,
                        'chatId' => "{$phone}@c.us",
                        'text' => $text,
                    ]),

                'evolution' => Http::timeout(12)
                    ->withHeaders($this->gatewayHeaders($driver, $token))
                    ->post("{$base}/message/sendText/{$session}", [
                        'number' => $phone,
                        'text' => $text,
                    ]),

                'fonnte' => Http::timeout(12)
                    ->withHeaders(['Authorization' => $token])
                    ->asForm()
                    ->post($base !== '' ? $base : 'https://api.fonnte.com/send', [
                        'target' => $phone,
                        'message' => $text,
                    ]),

                'wablas' => Http::timeout(12)
                    ->withHeaders(['Authorization' => $token])
                    ->post($base !== '' ? "{$base}/api/send-message" : 'https://solo.wablas.com/api/send-message', [
                        'phone' => $phone,
                        'message' => $text,
                    ]),

                'cloud_api' => Http::timeout(12)
                    ->withToken($token)
                    ->post($base, [
                        'messaging_product' => 'whatsapp',
                        'to' => $phone,
                        'type' => 'text',
                        'text' => ['body' => $text],
                    ]),

                default => Http::timeout(12)
                    ->withHeaders($token !== '' ? ['Authorization' => "Bearer {$token}"] : [])
                    ->post($base, [
                        'phone' => $phone,
                        'message' => $text,
                        'source' => 'hermes',
                    ]),
            };

            if ($response->successful()) {
                $conn->update([
                    'last_sent_at' => now(),
                    'last_error' => null,
                ]);

                return ['ok' => true, 'message' => "Terkirim ke WhatsApp {$phone}."];
            }

            $err = 'HTTP '.$response->status().': '.substr($response->body(), 0, 200);
            $conn->update(['last_error' => $err]);

            return ['ok' => false, 'message' => $err];
        } catch (Throwable $e) {
            $conn->update(['last_error' => $e->getMessage()]);

            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * @return array<string, string>
     */
    private function gatewayHeaders(string $driver, string $token): array
    {
        if ($token === '') {
            return ['Accept' => 'application/json'];
        }

        return match ($driver) {
            'waha' => ['X-Api-Key' => $token, 'Accept' => 'application/json'],
            'evolution' => ['apikey' => $token, 'Accept' => 'application/json'],
            default => ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'],
        };
    }

    private function generateVerificationCode(): string
    {
        return 'HRM-'.str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
    }
}

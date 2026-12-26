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
            $sysSession = trim((string) ($sys['session_name'] ?? 'auto'));

            $resolvedSession = trim((string) $conn->session_name);
            if ($resolvedSession === '' || $resolvedSession === 'default') {
                $resolvedSession = $sysSession === 'auto'
                    ? "hermes_u{$conn->user_id}_{$conn->id}"
                    : ($sysSession !== '' ? $sysSession : 'default');
            }

            return [
                'driver' => (string) ($sys['driver'] ?? 'waha'),
                'gateway_url' => rtrim((string) ($sys['gateway_url'] ?? ''), '/'),
                'session_name' => $resolvedSession,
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
     * Check whether a configured WhatsApp gateway URL is reachable and responding.
     *
     * @return array{reachable: bool, status_code: ?int, message: string}
     */
    public function checkGatewayHealth(?string $gatewayUrl, string $driver = 'waha', string $apiToken = ''): array
    {
        $base = rtrim((string) $gatewayUrl, '/');
        if ($base === '') {
            return ['reachable' => false, 'status_code' => null, 'message' => 'Gateway URL belum diatur.'];
        }

        if (in_array($driver, ['fonnte', 'wablas', 'cloud_api', 'webhook'], true)) {
            return ['reachable' => true, 'status_code' => 200, 'message' => 'API Gateway siap digunakan.'];
        }

        $probePaths = $driver === 'evolution'
            ? ['/instance/fetchInstances', '/']
            : ['/health', '/api/sessions'];

        $headers = $this->gatewayHeaders($driver, $apiToken);

        foreach ($probePaths as $path) {
            try {
                $res = Http::timeout(2)->withHeaders($headers)->get($base.$path);
                if ($res->successful() || $res->status() === 401) {
                    return [
                        'reachable' => true,
                        'status_code' => $res->status(),
                        'message' => $res->status() === 401
                            ? 'Gateway online (API Key diperlukan).'
                            : 'Gateway online & siap scan QR.',
                    ];
                }
            } catch (Throwable) {
            }
        }

        return [
            'reachable' => false,
            'status_code' => null,
            'message' => "Gateway [{$base}] tidak merespons. Pastikan server wa-gateway / WAHA aktif.",
        ];
    }

    /**
     * Inspect local container Node.js availability, wa-gateway dependencies, and startup log.
     *
     * @return array{node_available: bool, node_version: ?string, deps_installed: bool, log_tail: string}
     */
    public function environmentDiagnostics(): array
    {
        $nodeVersion = $this->detectNodeVersion();
        $depsInstalled = is_dir(base_path('wa-gateway/node_modules/@whiskeysockets/baileys'));
        $logPath = storage_path('logs/wa-gateway.log');
        $logTail = '';

        if (is_file($logPath) && is_readable($logPath)) {
            $lines = @file($logPath, FILE_IGNORE_NEW_LINES) ?: [];
            $logTail = implode("\n", array_slice($lines, -12));
        }

        return [
            'node_available' => $nodeVersion !== null,
            'node_version' => $nodeVersion,
            'deps_installed' => $depsInstalled,
            'log_tail' => $logTail,
        ];
    }

    /**
     * Attempt to launch the local wa-gateway Node.js process on loopback 127.0.0.1:3001.
     *
     * @return array{ok: bool, message: string}
     */
    public function startLocalGateway(): array
    {
        $diag = $this->environmentDiagnostics();

        if (! $diag['node_available']) {
            return [
                'ok' => false,
                'message' => 'Runtime Node.js tidak tersedia di container PHP KiosPanel ini. Jalankan folder wa-gateway/ di panel Node.js terpisah atau pakai gateway eksternal (WAHA / Evolution / Fonnte / Wablas).',
            ];
        }

        if (! $diag['deps_installed']) {
            return [
                'ok' => false,
                'message' => 'Dependency wa-gateway/node_modules belum terpasang. Jalankan startup command atau `cd wa-gateway && npm install --omit=dev`.',
            ];
        }

        $health = $this->checkGatewayHealth('http://127.0.0.1:3001', 'waha');
        if ($health['reachable']) {
            return [
                'ok' => true,
                'message' => 'wa-gateway lokal sudah berjalan di http://127.0.0.1:3001.',
            ];
        }

        $gatewayDir = base_path('wa-gateway');
        $logPath = storage_path('logs/wa-gateway.log');
        @mkdir(dirname($logPath), 0775, true);

        try {
            if (DIRECTORY_SEPARATOR === '\\') {
                $cmd = 'start /B cmd /c "cd /d '.escapeshellarg($gatewayDir).' && set WA_GATEWAY_HOST=127.0.0.1 && set WA_GATEWAY_PORT=3001 && node server.js > '.escapeshellarg($logPath).' 2>&1"';
                @pclose(@popen($cmd, 'r'));
            } else {
                $cmd = 'cd '.escapeshellarg($gatewayDir).' && WA_GATEWAY_HOST=127.0.0.1 WA_GATEWAY_PORT=3001 nohup node server.js > '.escapeshellarg($logPath).' 2>&1 < /dev/null &';
                @exec($cmd);
            }

            usleep(1200000);
            $after = $this->checkGatewayHealth('http://127.0.0.1:3001', 'waha');

            return [
                'ok' => $after['reachable'],
                'message' => $after['reachable']
                    ? 'wa-gateway lokal berhasil dijalankan di http://127.0.0.1:3001 (loopback 1 port).'
                    : 'Proses wa-gateway dimulai, tunggu beberapa detik lalu refresh atau cek storage/logs/wa-gateway.log.',
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'Gagal memulai wa-gateway: '.$e->getMessage()];
        }
    }

    private function detectNodeVersion(): ?string
    {
        if (! function_exists('exec')) {
            return null;
        }

        $output = [];
        $code = 1;
        @exec('node -v 2>&1', $output, $code);
        if ($code === 0 && ! empty($output[0]) && str_starts_with(trim($output[0]), 'v')) {
            return trim($output[0]);
        }

        return null;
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
     * Request a QR Code from WAHA/Evolution/Hermes wa-gateway, or issue a verification code for token APIs.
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

        if ($driver === 'waha') {
            if ($base === '') {
                $err = 'URL WhatsApp Gateway belum diisi. Isi URL gateway di Admin Panel (atau jalankan wa-gateway).';
                $conn->update(['status' => 'pending', 'qr_payload' => null, 'last_error' => $err]);

                return ['ok' => false, 'qr_image_url' => null, 'qr_text' => null, 'message' => $err];
            }

            try {
                // Ensure session exists & is started.
                $createRes = Http::timeout(8)->withHeaders($headers)->post("{$base}/api/sessions", [
                    'name' => $session,
                    'start' => true,
                ]);
                if ($createRes->status() === 409 || $createRes->status() === 422) {
                    Http::timeout(8)->withHeaders($headers)->post("{$base}/api/sessions/{$session}/start");
                }

                // Check if session is already connected.
                $stateRes = Http::timeout(6)->withHeaders($headers)->get("{$base}/api/sessions/{$session}");
                if ($stateRes->successful()) {
                    $state = strtoupper((string) ($stateRes->json('status') ?? ''));
                    if (in_array($state, ['WORKING', 'CONNECTED'], true)) {
                        $conn->update([
                            'status' => 'connected',
                            'connected_at' => now(),
                            'qr_payload' => null,
                            'pairing_code' => null,
                            'last_error' => null,
                        ]);

                        return [
                            'ok' => true,
                            'qr_image_url' => null,
                            'qr_text' => null,
                            'message' => 'WhatsApp sudah terhubung ke gateway!',
                        ];
                    }
                }

                $response = Http::timeout(14)
                    ->withHeaders(array_merge($headers, ['Accept' => 'application/json, image/png;q=0.9']))
                    ->get("{$base}/api/{$session}/auth/qr", ['format' => 'image']);

                if ($response->successful()) {
                    $contentType = (string) $response->header('Content-Type');
                    $statusFromJson = strtoupper((string) ($response->json('status') ?? ''));

                    if (in_array($statusFromJson, ['WORKING', 'CONNECTED'], true)) {
                        $conn->update([
                            'status' => 'connected',
                            'connected_at' => now(),
                            'qr_payload' => null,
                            'pairing_code' => null,
                            'last_error' => null,
                        ]);

                        return [
                            'ok' => true,
                            'qr_image_url' => null,
                            'qr_text' => null,
                            'message' => 'WhatsApp tersambung!',
                        ];
                    }

                    $dataUri = null;
                    if (str_starts_with($contentType, 'image/')) {
                        $dataUri = 'data:'.$contentType.';base64,'.base64_encode($response->body());
                    } else {
                        $rawData = $response->json('data') ?? $response->json('base64') ?? $response->json('qr');
                        $dataUri = $this->normalizeQrPayload($rawData);
                    }

                    if ($dataUri !== null && $dataUri !== '') {
                        $conn->update([
                            'status' => 'qr_ready',
                            'qr_payload' => $dataUri,
                            'pairing_code' => null,
                            'last_error' => null,
                        ]);

                        return [
                            'ok' => true,
                            'qr_image_url' => $dataUri,
                            'qr_text' => $response->json('qr'),
                            'message' => 'QR Code siap! Scan lewat WhatsApp > Perangkat Tertaut > Tautkan Perangkat.',
                        ];
                    }
                }

                $err = $response->json('error')
                    ?: ('Gateway HTTP '.$response->status().': '.mb_substr($response->body(), 0, 180));
                $conn->update(['status' => 'pending', 'qr_payload' => null, 'last_error' => $err]);

                return ['ok' => false, 'qr_image_url' => null, 'qr_text' => null, 'message' => $err];
            } catch (Throwable $e) {
                $err = "Gagal terhubung ke gateway [{$base}]: ".$e->getMessage();
                $conn->update(['status' => 'pending', 'qr_payload' => null, 'last_error' => $err]);

                return ['ok' => false, 'qr_image_url' => null, 'qr_text' => null, 'message' => $err];
            }
        }

        if ($driver === 'evolution') {
            if ($base === '') {
                $err = 'URL Evolution API belum diisi.';
                $conn->update(['status' => 'pending', 'qr_payload' => null, 'last_error' => $err]);

                return ['ok' => false, 'qr_image_url' => null, 'qr_text' => null, 'message' => $err];
            }

            try {
                $response = Http::timeout(12)
                    ->withHeaders($headers)
                    ->get("{$base}/instance/connect/{$session}");

                if ($response->successful()) {
                    $base64 = $response->json('base64') ?? $response->json('qrcode.base64');
                    $code = $response->json('code') ?? $response->json('qrcode.code');
                    $dataUri = $this->normalizeQrPayload($base64 ?: $code);

                    if ($dataUri !== null && $dataUri !== '') {
                        $conn->update([
                            'status' => 'qr_ready',
                            'qr_payload' => $dataUri,
                            'pairing_code' => null,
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

                $err = 'Evolution API HTTP '.$response->status().': '.mb_substr($response->body(), 0, 180);
                $conn->update(['status' => 'pending', 'qr_payload' => null, 'last_error' => $err]);

                return ['ok' => false, 'qr_image_url' => null, 'qr_text' => null, 'message' => $err];
            } catch (Throwable $e) {
                $err = "Gagal terhubung ke Evolution API [{$base}]: ".$e->getMessage();
                $conn->update(['status' => 'pending', 'qr_payload' => null, 'last_error' => $err]);

                return ['ok' => false, 'qr_image_url' => null, 'qr_text' => null, 'message' => $err];
            }
        }

        // Token-based API drivers (Fonnte / Wablas / Cloud API / Webhook) use OTP code verification.
        $code = $this->generateVerificationCode();
        $waText = rawurlencode("HERMES-LINK {$code}");
        $waLink = "https://wa.me/{$conn->phone_number}?text={$waText}";

        $conn->update([
            'status' => 'qr_ready',
            'pairing_code' => $code,
            'pairing_code_expires_at' => now()->addMinutes(15),
            'qr_payload' => $waLink,
            'last_error' => null,
        ]);

        return [
            'ok' => true,
            'qr_image_url' => 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&data='.rawurlencode($waLink),
            'qr_text' => $waLink,
            'message' => "Kode verifikasi [{$code}] siap untuk driver API {$driver}.",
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

        if ($driver === 'waha') {
            if ($base === '') {
                return ['ok' => false, 'code' => '', 'message' => 'URL WhatsApp Gateway belum diisi.'];
            }

            try {
                Http::timeout(8)->withHeaders($headers)->post("{$base}/api/sessions", ['name' => $session, 'start' => true]);
                $response = Http::timeout(14)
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
                            'qr_payload' => null,
                            'last_error' => null,
                        ]);

                        return [
                            'ok' => true,
                            'code' => $code,
                            'message' => "Masukkan kode pairing [{$code}] di WhatsApp HP > Perangkat Tertaut > Tautkan dengan nomor telepon.",
                        ];
                    }
                }

                $err = $response->json('error')
                    ?: ('Gateway gagal membuat pairing code (HTTP '.$response->status().')');
                $conn->update(['last_error' => $err]);

                return ['ok' => false, 'code' => '', 'message' => $err];
            } catch (Throwable $e) {
                $conn->update(['last_error' => $e->getMessage()]);

                return ['ok' => false, 'code' => '', 'message' => "Gagal meminta pairing code ke [{$base}]: ".$e->getMessage()];
            }
        }

        if ($driver === 'evolution') {
            if ($base === '') {
                return ['ok' => false, 'code' => '', 'message' => 'URL Evolution API belum diisi.'];
            }

            try {
                $response = Http::timeout(12)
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
                            'qr_payload' => null,
                            'last_error' => null,
                        ]);

                        return [
                            'ok' => true,
                            'code' => $code,
                            'message' => "Masukkan kode pairing [{$code}] di WhatsApp HP Anda.",
                        ];
                    }
                }

                $err = 'Evolution API gagal membuat pairing code (HTTP '.$response->status().')';
                $conn->update(['last_error' => $err]);

                return ['ok' => false, 'code' => '', 'message' => $err];
            } catch (Throwable $e) {
                $conn->update(['last_error' => $e->getMessage()]);

                return ['ok' => false, 'code' => '', 'message' => $e->getMessage()];
            }
        }

        $code = $this->generateVerificationCode();
        $conn->update([
            'status' => 'pairing_code',
            'pairing_code' => $code,
            'pairing_code_expires_at' => now()->addMinutes(15),
        ]);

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
     * Poll live gateway state for WAHA / Evolution connections (used for real-time auto-connect after QR scan).
     *
     * @return array{ok: bool, connected: bool, status: string, message: string}
     */
    public function checkLiveConnectionStatus(WhatsappConnection $conn): array
    {
        if ($conn->status === 'connected') {
            return ['ok' => true, 'connected' => true, 'status' => 'connected', 'message' => 'WhatsApp tersambung.'];
        }

        $endpoint = $this->resolveEndpoint($conn);
        $driver = $endpoint['driver'];
        $base = $endpoint['gateway_url'];
        $session = $endpoint['session_name'];
        $headers = $this->gatewayHeaders($driver, $endpoint['api_token']);

        if ($driver === 'waha' && $base !== '') {
            try {
                $res = Http::timeout(6)->withHeaders($headers)->get("{$base}/api/sessions/{$session}");
                if (! $res->successful()) {
                    return ['ok' => false, 'connected' => false, 'status' => $conn->status, 'message' => 'Gateway HTTP '.$res->status()];
                }

                $state = strtoupper((string) ($res->json('status') ?? ''));
                if (in_array($state, ['WORKING', 'CONNECTED'], true)) {
                    $conn->update([
                        'status' => 'connected',
                        'connected_at' => now(),
                        'qr_payload' => null,
                        'pairing_code' => null,
                        'last_error' => null,
                    ]);

                    return ['ok' => true, 'connected' => true, 'status' => 'connected', 'message' => 'WhatsApp berhasil tersambung via Scan QR!'];
                }

                return ['ok' => true, 'connected' => false, 'status' => $conn->status, 'message' => 'Menunggu scan QR / pairing: '.($state ?: 'SCAN_QR_CODE')];
            } catch (Throwable $e) {
                return ['ok' => false, 'connected' => false, 'status' => $conn->status, 'message' => $e->getMessage()];
            }
        }

        if ($driver === 'evolution' && $base !== '') {
            try {
                $res = Http::timeout(6)->withHeaders($headers)->get("{$base}/instance/connectionState/{$session}");
                if (! $res->successful()) {
                    return ['ok' => false, 'connected' => false, 'status' => $conn->status, 'message' => 'Evolution HTTP '.$res->status()];
                }

                $state = strtolower((string) ($res->json('instance.state') ?? $res->json('state') ?? ''));
                if ($state === 'open') {
                    $conn->update([
                        'status' => 'connected',
                        'connected_at' => now(),
                        'qr_payload' => null,
                        'pairing_code' => null,
                        'last_error' => null,
                    ]);

                    return ['ok' => true, 'connected' => true, 'status' => 'connected', 'message' => 'Evolution instance OPEN — WhatsApp tersambung!'];
                }

                return ['ok' => true, 'connected' => false, 'status' => $conn->status, 'message' => 'Status Evolution: '.($state ?: 'connecting')];
            } catch (Throwable $e) {
                return ['ok' => false, 'connected' => false, 'status' => $conn->status, 'message' => $e->getMessage()];
            }
        }

        return ['ok' => true, 'connected' => false, 'status' => $conn->status, 'message' => 'Menunggu verifikasi kode.'];
    }

    /**
     * Verify pairing code or poll WAHA/Evolution session state to mark WhatsApp as connected.
     */
    public function verifyAndConnect(WhatsappConnection $conn, ?string $submittedCode = null): array
    {
        $endpoint = $this->resolveEndpoint($conn);
        $driver = $endpoint['driver'];

        // For WAHA/Evolution gateways, verify directly with the live gateway session first.
        if (in_array($driver, ['waha', 'evolution'], true)) {
            $live = $this->checkLiveConnectionStatus($conn);
            if ($live['connected']) {
                return ['ok' => true, 'message' => $live['message']];
            }

            if ($submittedCode === null || trim($submittedCode) === '') {
                return ['ok' => false, 'message' => $live['message']];
            }
        }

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
                'qr_payload' => null,
                'last_error' => null,
            ]);

            return [
                'ok' => true,
                'message' => "WhatsApp ({$conn->phone_number}) berhasil tersambung!",
            ];
        }

        return ['ok' => false, 'message' => 'Masukkan kode verifikasi atau scan QR terlebih dahulu.'];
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

    private function normalizeQrPayload(mixed $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, 'data:image/') || str_starts_with($trimmed, 'https://') || str_starts_with($trimmed, 'http://')) {
            return $trimmed;
        }

        // Detect raw base64 PNG/JPEG payloads returned without data URI prefix
        if (strlen($trimmed) > 120 && preg_match('/^[A-Za-z0-9+\/=]+$/', $trimmed)) {
            return 'data:image/png;base64,'.$trimmed;
        }

        return $trimmed;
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

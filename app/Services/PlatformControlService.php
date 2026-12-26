<?php

namespace App\Services;

use App\Models\PlatformSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Manages global platform maintenance, announcements, system WA gateway, and workspace billing contact.
 */
class PlatformControlService
{
    private const CACHE_KEY = 'hermes_platform_controls_v3';
    private const FALLBACK_FILE = 'hermes_platform_controls.json';

    /**
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        return Cache::remember(self::CACHE_KEY, 60, function (): array {
            $defaults = [
                'maintenance' => [
                    'enabled' => false,
                    'message' => 'Sistem Hermes sedang dalam pemeliharaan berkala. Silakan coba beberapa saat lagi.',
                    'updated_at' => null,
                ],
                'announcement' => [
                    'enabled' => false,
                    'title' => '',
                    'message' => '',
                    'level' => 'info',
                    'updated_at' => null,
                ],
                'whatsapp_system_gateway' => [
                    'enabled' => (bool) env('HERMES_WA_SYSTEM_ENABLED', true),
                    'driver' => env('HERMES_WA_SYSTEM_DRIVER', 'waha'),
                    'gateway_url' => env('HERMES_WA_SYSTEM_URL', 'http://127.0.0.1:3001'),
                    'session_name' => env('HERMES_WA_SYSTEM_SESSION', 'auto'),
                    'api_token' => env('HERMES_WA_SYSTEM_TOKEN', ''),
                    'bearer_token' => env('HERMES_WA_SYSTEM_TOKEN', ''),
                ],
                'billing' => [
                    'default_workspace_limit' => 2,
                    'whatsapp' => '6281234567890',
                    'email' => '19250779@bsi.ac.id',
                    'price_label' => 'Rp 25.000 / tambahan workspace',
                    'note' => 'Hubungi Admin via WhatsApp atau Email untuk aktivasi tambahan slot workspace berbayar.',
                ],
            ];

            $loaded = $defaults;

            if (Schema::hasTable('platform_settings')) {
                $rows = PlatformSetting::query()
                    ->whereIn('key', array_keys($defaults))
                    ->pluck('value', 'key')
                    ->all();

                foreach ($defaults as $key => $def) {
                    $loaded[$key] = array_merge($def, is_array($rows[$key] ?? null) ? $rows[$key] : []);
                }
            } elseif (Storage::disk('local')->exists(self::FALLBACK_FILE)) {
                $decoded = json_decode((string) Storage::disk('local')->get(self::FALLBACK_FILE), true);
                if (is_array($decoded)) {
                    foreach ($defaults as $key => $def) {
                        $loaded[$key] = array_merge($def, is_array($decoded[$key] ?? null) ? $decoded[$key] : []);
                    }
                }
            }

            // Keep backward-compatible token alias synced.
            $token = (string) ($loaded['whatsapp_system_gateway']['bearer_token'] ?: $loaded['whatsapp_system_gateway']['api_token'] ?: '');
            $loaded['whatsapp_system_gateway']['bearer_token'] = $token;
            $loaded['whatsapp_system_gateway']['api_token'] = $token;

            return $loaded;
        });
    }

    /**
     * @return array{whatsapp: string, email: string, price_label: string, note: string, default_workspace_limit: int}
     */
    public function billingContact(): array
    {
        $b = $this->all()['billing'];

        return [
            'default_workspace_limit' => (int) ($b['default_workspace_limit'] ?? 2),
            'whatsapp' => (string) ($b['whatsapp'] ?? $b['admin_whatsapp'] ?? '6281234567890'),
            'email' => (string) ($b['email'] ?? $b['admin_email'] ?? '19250779@bsi.ac.id'),
            'price_label' => (string) ($b['price_label'] ?? $b['extra_workspace_price'] ?? 'Rp 25.000 / tambahan workspace'),
            'note' => (string) ($b['note'] ?? 'Hubungi Admin via WhatsApp atau Email untuk penambahan kuota workspace.'),
        ];
    }

    public function updateMaintenance(bool $enabled, string $message, ?User $actor = null): void
    {
        $this->persist('maintenance', [
            'enabled' => $enabled,
            'message' => trim($message) ?: 'Sistem Hermes sedang dalam pemeliharaan berkala.',
            'updated_at' => now()->toIso8601String(),
        ], $actor);
    }

    public function updateAnnouncement(bool $enabled, string $title, string $message, string $level, ?User $actor = null): void
    {
        $safeLevel = in_array($level, ['info', 'warning', 'urgent'], true) ? $level : 'info';

        $this->persist('announcement', [
            'enabled' => $enabled,
            'title' => trim($title),
            'message' => trim($message),
            'level' => $safeLevel,
            'updated_at' => now()->toIso8601String(),
        ], $actor);
    }

    public function updateSystemWhatsAppGateway(
        string $gatewayUrl,
        string $bearerToken,
        bool $enabled,
        ?User $actor = null,
        string $driver = 'waha',
        string $sessionName = 'default',
    ): void {
        $current = $this->all()['whatsapp_system_gateway'];
        $cleanToken = trim($bearerToken) !== '' ? trim($bearerToken) : (string) ($current['bearer_token'] ?? '');

        $this->persist('whatsapp_system_gateway', [
            'enabled' => $enabled,
            'driver' => trim($driver) ?: ($current['driver'] ?? 'waha'),
            'gateway_url' => trim($gatewayUrl),
            'session_name' => trim($sessionName) ?: ($current['session_name'] ?? 'default'),
            'api_token' => $cleanToken,
            'bearer_token' => $cleanToken,
        ], $actor);
    }

    public function updateBillingContact(
        string $whatsapp,
        string $email,
        string $priceLabel,
        string $note,
        ?User $actor = null,
    ): void {
        $this->persist('billing', [
            'default_workspace_limit' => 2,
            'whatsapp' => preg_replace('/\D+/', '', $whatsapp) ?: '6281234567890',
            'email' => trim($email) ?: '19250779@bsi.ac.id',
            'price_label' => trim($priceLabel) ?: 'Rp 25.000 / tambahan workspace',
            'note' => trim($note),
        ], $actor);
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function persist(string $key, array $value, ?User $actor = null): void
    {
        if (Schema::hasTable('platform_settings')) {
            PlatformSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => $value, 'updated_by' => $actor?->id]
            );
        }

        $current = $this->all();
        $current[$key] = $value;
        Storage::disk('local')->put(self::FALLBACK_FILE, (string) json_encode($current, JSON_PRETTY_PRINT));

        Cache::forget(self::CACHE_KEY);
    }
}

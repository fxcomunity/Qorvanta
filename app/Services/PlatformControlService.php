<?php

namespace App\Services;

use App\Models\PlatformSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Manages global platform maintenance mode and announcement state with file/cache fallback.
 */
class PlatformControlService
{
    private const CACHE_KEY = 'hermes_platform_controls_v1';
    private const FALLBACK_FILE = 'hermes_platform_controls.json';

    /**
     * @return array{maintenance: array{enabled: bool, message: string, updated_at: ?string}, announcement: array{enabled: bool, title: string, message: string, level: string, updated_at: ?string}}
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
            ];

            if (Schema::hasTable('platform_settings')) {
                $rows = PlatformSetting::query()
                    ->whereIn('key', ['maintenance', 'announcement'])
                    ->pluck('value', 'key')
                    ->all();

                return [
                    'maintenance' => array_merge($defaults['maintenance'], is_array($rows['maintenance'] ?? null) ? $rows['maintenance'] : []),
                    'announcement' => array_merge($defaults['announcement'], is_array($rows['announcement'] ?? null) ? $rows['announcement'] : []),
                ];
            }

            if (Storage::disk('local')->exists(self::FALLBACK_FILE)) {
                $decoded = json_decode((string) Storage::disk('local')->get(self::FALLBACK_FILE), true);
                if (is_array($decoded)) {
                    return [
                        'maintenance' => array_merge($defaults['maintenance'], is_array($decoded['maintenance'] ?? null) ? $decoded['maintenance'] : []),
                        'announcement' => array_merge($defaults['announcement'], is_array($decoded['announcement'] ?? null) ? $decoded['announcement'] : []),
                    ];
                }
            }

            return $defaults;
        });
    }

    public function updateMaintenance(bool $enabled, string $message, ?User $actor = null): void
    {
        $payload = [
            'enabled' => $enabled,
            'message' => trim($message) ?: 'Sistem Hermes sedang dalam pemeliharaan berkala.',
            'updated_at' => now()->toIso8601String(),
        ];

        $this->persist('maintenance', $payload, $actor);
    }

    public function updateAnnouncement(bool $enabled, string $title, string $message, string $level, ?User $actor = null): void
    {
        $safeLevel = in_array($level, ['info', 'warning', 'urgent'], true) ? $level : 'info';

        $payload = [
            'enabled' => $enabled,
            'title' => trim($title),
            'message' => trim($message),
            'level' => $safeLevel,
            'updated_at' => now()->toIso8601String(),
        ];

        $this->persist('announcement', $payload, $actor);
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

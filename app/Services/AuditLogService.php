<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Records security and workspace audit events without leaking sensitive fields.
 */
class AuditLogService
{
    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'api_key',
        'api_key_encrypted',
        'token',
        'secret',
        'authorization',
    ];

    /**
     * Persist an audit log entry.
     *
     * @param  array<string, mixed>  $context
     */
    public function record(
        string $action,
        ?User $user = null,
        ?Workspace $workspace = null,
        ?Model $auditable = null,
        array $context = [],
        ?Request $request = null,
    ): AuditLog {
        $req = $request ?? (app()->bound('request') ? request() : null);

        return AuditLog::create([
            'workspace_id' => $workspace?->id,
            'user_id' => $user?->id,
            'action' => $action,
            'auditable_type' => $auditable ? $auditable::class : null,
            'auditable_id' => $auditable?->getKey(),
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent(),
            'context' => $this->sanitizeContext($context),
        ]);
    }

    /**
     * Redact any sensitive keys before writing audit context to storage.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function sanitizeContext(array $context): array
    {
        $sanitized = [];

        foreach ($context as $key => $value) {
            $normalizedKey = strtolower((string) $key);

            if (in_array($normalizedKey, self::REDACTED_KEYS, true)) {
                $sanitized[$key] = '[REDACTED]';
                continue;
            }

            $sanitized[$key] = is_array($value) ? $this->sanitizeContext($value) : $value;
        }

        return $sanitized;
    }
}

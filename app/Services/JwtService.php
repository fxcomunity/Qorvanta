<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserKeyToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Issues and verifies HS256 JWT "House Keys" backed by revocable server records.
 */
class JwtService
{
    public function isTableReady(): bool
    {
        return Schema::hasTable('user_key_tokens');
    }

    /**
     * Issue a signed JWT for the given user and persist its revocable hash.
     *
     * @return array{jwt: ?string, record: ?UserKeyToken}
     */
    public function issueForUser(
        User $user,
        string $name = 'Browser House Key',
        int $ttlDays = 30,
        ?Request $request = null,
    ): array {
        if (! $this->isTableReady()) {
            return ['jwt' => null, 'record' => null];
        }

        $jti = (string) Str::uuid();
        $issuedAt = time();
        $expiresAt = $issuedAt + (max(1, $ttlDays) * 86400);

        $header = $this->base64UrlEncode((string) json_encode([
            'alg' => 'HS256',
            'typ' => 'JWT',
        ], JSON_THROW_ON_ERROR));

        $payload = $this->base64UrlEncode((string) json_encode([
            'iss' => config('app.url', 'hermes'),
            'sub' => (string) $user->id,
            'email' => $user->email,
            'role' => $user->role,
            'jti' => $jti,
            'iat' => $issuedAt,
            'exp' => $expiresAt,
        ], JSON_THROW_ON_ERROR));

        $signature = $this->base64UrlEncode(
            hash_hmac('sha256', "{$header}.{$payload}", $this->signingKey(), true)
        );

        $jwt = "{$header}.{$payload}.{$signature}";
        $req = $request ?? (app()->bound('request') ? request() : null);

        $record = UserKeyToken::create([
            'user_id' => $user->id,
            'jti' => $jti,
            'name' => Str::limit(trim($name) ?: 'Browser House Key', 120, ''),
            'token_hash' => hash('sha256', $jwt),
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent(),
            'last_used_at' => now(),
            'expires_at' => now()->setTimestamp($expiresAt),
        ]);

        return [
            'jwt' => $jwt,
            'record' => $record,
        ];
    }

    /**
     * Verify a client JWT signature, expiration, and non-revoked server record.
     *
     * @return array{user: User, token: UserKeyToken, claims: array<string, mixed>}|null
     */
    public function verify(string $jwt): ?array
    {
        if (! $this->isTableReady()) {
            return null;
        }

        $parts = explode('.', trim($jwt));
        if (count($parts) !== 3) {
            return null;
        }

        [$headerB64, $payloadB64, $signatureB64] = $parts;

        $header = json_decode($this->base64UrlDecode($headerB64), true);
        $claims = json_decode($this->base64UrlDecode($payloadB64), true);

        if (! is_array($header) || ! is_array($claims)) {
            return null;
        }

        if (($header['alg'] ?? null) !== 'HS256' || ($header['typ'] ?? null) !== 'JWT') {
            return null;
        }

        $expectedSig = $this->base64UrlEncode(
            hash_hmac('sha256', "{$headerB64}.{$payloadB64}", $this->signingKey(), true)
        );

        if (! hash_equals($expectedSig, $signatureB64)) {
            return null;
        }

        $exp = (int) ($claims['exp'] ?? 0);
        $sub = (int) ($claims['sub'] ?? 0);
        $jti = (string) ($claims['jti'] ?? '');

        if ($exp <= time() || $sub <= 0 || $jti === '') {
            return null;
        }

        $record = UserKeyToken::query()
            ->with('user')
            ->where('jti', $jti)
            ->where('user_id', $sub)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();

        if ($record === null || ! $record->user || ! $record->user->is_active) {
            return null;
        }

        if (! hash_equals($record->token_hash, hash('sha256', trim($jwt)))) {
            return null;
        }

        $record->forceFill(['last_used_at' => now()])->save();

        return [
            'user' => $record->user,
            'token' => $record,
            'claims' => $claims,
        ];
    }

    public function revoke(UserKeyToken $token): void
    {
        $token->forceFill(['revoked_at' => now()])->save();
    }

    private function signingKey(): string
    {
        $appKey = (string) config('app.key', '');

        if (str_starts_with($appKey, 'base64:')) {
            $decoded = base64_decode(substr($appKey, 7), true);
            if ($decoded !== false) {
                $appKey = $decoded;
            }
        }

        return hash('sha256', 'hermes-house-key-jwt:'.$appKey, true);
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string
    {
        $padding = strlen($data) % 4;
        if ($padding > 0) {
            $data .= str_repeat('=', 4 - $padding);
        }

        return base64_decode(strtr($data, '-_', '+/')) ?: '';
    }
}

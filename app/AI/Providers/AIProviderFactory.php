<?php

namespace App\AI\Providers;

use App\AI\Providers\Contracts\AIProviderInterface;
use App\Models\ModelProvider;
use InvalidArgumentException;

/**
 * Resolves AI provider adapters and generates privacy-preserving key fingerprints.
 */
class AIProviderFactory
{
    public const DEFAULT_BASE_URLS = [
        'openai' => 'https://api.openai.com/v1',
        'openrouter' => 'https://openrouter.ai/api/v1',
        'anthropic' => 'https://api.anthropic.com/v1',
        'compatible' => 'https://api.openai.com/v1',
    ];

    public const DEFAULT_MODELS = [
        'openai' => 'gpt-4o-mini',
        'openrouter' => 'openai/gpt-4o-mini',
        'anthropic' => 'claude-3-5-haiku-latest',
        'compatible' => 'gpt-4o-mini',
    ];

    public function make(
        string $driver,
        string $apiKey,
        ?string $baseUrl = null,
        ?string $defaultModel = null,
    ): AIProviderInterface {
        $resolvedBaseUrl = $baseUrl ?: (self::DEFAULT_BASE_URLS[$driver] ?? self::DEFAULT_BASE_URLS['compatible']);
        $resolvedModel = $defaultModel ?: (self::DEFAULT_MODELS[$driver] ?? null);

        return match ($driver) {
            'openai' => new OpenAIProvider($apiKey, $resolvedBaseUrl, $resolvedModel),
            'openrouter' => new OpenRouterProvider($apiKey, $resolvedBaseUrl, $resolvedModel),
            'anthropic' => new AnthropicProvider($apiKey, $resolvedBaseUrl, $resolvedModel),
            'compatible' => new CompatibleProvider($apiKey, $resolvedBaseUrl, $resolvedModel),
            default => throw new InvalidArgumentException("Unsupported AI provider driver [{$driver}]."),
        };
    }

    public function fromModelProvider(ModelProvider $provider, ?string $clientApiKey = null): AIProviderInterface
    {
        $apiKey = trim((string) ($clientApiKey ?: $provider->api_key_encrypted));

        if ($apiKey === '') {
            throw new InvalidArgumentException('API key is missing. Please add your client-side API key in Models or Chat.');
        }

        return $this->make(
            driver: $provider->driver,
            apiKey: $apiKey,
            baseUrl: $provider->base_url,
            defaultModel: $provider->default_model,
        );
    }

    /**
     * One-way SHA-256 fingerprint to correlate realtime token usage with a client API key without storing the key.
     */
    public static function fingerprint(string $apiKey): string
    {
        return hash('sha256', trim($apiKey));
    }

    /**
     * Safe masked hint (e.g. "sk-...a9b2") for display in UI and usage ledger.
     */
    public static function maskHint(string $apiKey): string
    {
        $trimmed = trim($apiKey);
        $len = strlen($trimmed);

        if ($len <= 8) {
            return str_repeat('*', max(4, $len));
        }

        return substr($trimmed, 0, 4).'...'.substr($trimmed, -4);
    }
}

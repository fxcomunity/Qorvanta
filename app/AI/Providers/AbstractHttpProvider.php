<?php

namespace App\AI\Providers;

use App\AI\Providers\Contracts\AIProviderInterface;
use Generator;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Shared HTTP client behavior and normalization helpers for AI provider adapters.
 */
abstract class AbstractHttpProvider implements AIProviderInterface
{
    public function __construct(
        protected readonly string $apiKey,
        protected readonly string $baseUrl,
        protected readonly ?string $defaultModel = null,
    ) {}

    protected function http(int $timeoutSeconds = 60): PendingRequest
    {
        return Http::timeout($timeoutSeconds)
            ->connectTimeout(15)
            ->retry(1, 250, throw: false)
            ->acceptJson();
    }

    /**
     * Perform a lightweight connection check against the provider.
     *
     * @return array{ok: bool, message: string, models: array<int, string>}
     */
    public function testConnection(): array
    {
        $models = $this->listModels();

        return [
            'ok' => true,
            'message' => 'Connected successfully.',
            'models' => $models,
        ];
    }

    /**
     * Fetch available model identifiers from the provider if supported.
     *
     * @return array<int, string>
     */
    public function listModels(): array
    {
        return $this->defaultModel ? [$this->defaultModel] : [];
    }

    /**
     * Default streaming fallback yielding the full chat response as a single delta.
     */
    public function stream(array $messages, array $options = []): Generator
    {
        $result = $this->chat($messages, $options);

        if (! empty($result['content'])) {
            yield [
                'type' => 'delta',
                'content' => $result['content'],
            ];
        }

        yield [
            'type' => 'done',
            'result' => $result,
        ];
    }

    /**
     * Extract a readable error message from an HTTP failure payload.
     *
     * @param  array<string, mixed>|null  $json
     */
    protected function throwApiError(int $status, ?array $json, string $body): never
    {
        $message = $json['error']['message']
            ?? $json['message']
            ?? (is_string($json['error'] ?? null) ? $json['error'] : null)
            ?? substr(trim($body), 0, 300);

        throw new RuntimeException("Provider [{$this->driver()}] HTTP {$status}: {$message}");
    }
}

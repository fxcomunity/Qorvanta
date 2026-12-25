<?php

namespace App\AI\Providers;

/**
 * Adapter for OpenRouter unified API.
 */
class OpenRouterProvider extends OpenAIProvider
{
    public function driver(): string
    {
        return 'openrouter';
    }

    /**
     * @return array<string, string>
     */
    protected function extraHeaders(): array
    {
        return [
            'HTTP-Referer' => (string) config('app.url', 'https://hermes.local'),
            'X-Title' => (string) config('app.name', 'Hermes'),
        ];
    }
}

<?php

namespace App\AI\Providers;

/**
 * Adapter for custom OpenAI-compatible endpoints (DeepSeek, Groq, Together, Ollama, etc.).
 */
class CompatibleProvider extends OpenAIProvider
{
    public function driver(): string
    {
        return 'compatible';
    }
}

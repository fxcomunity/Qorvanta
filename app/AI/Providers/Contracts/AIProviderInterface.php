<?php

namespace App\AI\Providers\Contracts;

use Generator;

/**
 * Standard contract for external AI provider adapters (implemented in Phase 2+).
 */
interface AIProviderInterface
{
    /**
     * Return the unique provider driver identifier (e.g., openai, openrouter, anthropic).
     */
    public function driver(): string;

    /**
     * List supported capabilities for this provider adapter.
     *
     * @return array{chat: bool, streaming: bool, tools: bool, usage: bool}
     */
    public function capabilities(): array;

    /**
     * Execute a synchronous chat completion request.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function chat(array $messages, array $options = []): array;

    /**
     * Execute a streaming chat completion request yielding normalized delta chunks.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<string, mixed>  $options
     * @return Generator<int, array<string, mixed>>
     */
    public function stream(array $messages, array $options = []): Generator;
}

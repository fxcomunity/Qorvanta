<?php

namespace App\AI\Planning;

use App\AI\Providers\Contracts\AIProviderInterface;

/**
 * Coordinates planner calls to the selected AI provider with tool schemas attached.
 */
class AgentPlanner
{
    /**
     * Request the next decision (final response or tool calls) from the AI provider.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>  $toolSchemas
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function decideNextStep(
        AIProviderInterface $provider,
        array $messages,
        array $toolSchemas = [],
        array $options = [],
    ): array {
        return $provider->chat($messages, [
            ...$options,
            'tools' => $toolSchemas,
        ]);
    }
}

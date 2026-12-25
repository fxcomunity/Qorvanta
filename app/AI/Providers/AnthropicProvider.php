<?php

namespace App\AI\Providers;

/**
 * Adapter for Anthropic Claude Messages API.
 */
class AnthropicProvider extends AbstractHttpProvider
{
    public function driver(): string
    {
        return 'anthropic';
    }

    public function capabilities(): array
    {
        return [
            'chat' => true,
            'streaming' => true,
            'tools' => true,
            'usage' => true,
        ];
    }

    /**
     * @return array<int, string>
     */
    public function listModels(): array
    {
        $response = $this->http(20)
            ->withHeaders([
                'x-api-key' => $this->apiKey,
                'anthropic-version' => '2023-06-01',
            ])
            ->get(rtrim($this->baseUrl, '/').'/models');

        if (! $response->successful()) {
            $this->throwApiError($response->status(), $response->json(), $response->body());
        }

        $models = collect($response->json('data', []))
            ->pluck('id')
            ->filter(fn ($id) => is_string($id) && $id !== '')
            ->values()
            ->all();

        return $models !== [] ? $models : [
            'claude-sonnet-4-20250514',
            'claude-3-7-sonnet-latest',
            'claude-3-5-haiku-latest',
        ];
    }

    public function chat(array $messages, array $options = []): array
    {
        $model = (string) ($options['model'] ?? $this->defaultModel ?? 'claude-3-5-haiku-latest');
        [$systemPrompt, $anthropicMessages] = $this->splitAndTranslateMessages($messages);

        $payload = [
            'model' => $model,
            'max_tokens' => (int) ($options['max_tokens'] ?? 2048),
            'messages' => $anthropicMessages,
        ];

        if ($systemPrompt !== '') {
            $payload['system'] = $systemPrompt;
        }

        if (! empty($options['tools']) && is_array($options['tools'])) {
            $payload['tools'] = array_map(fn (array $tool): array => [
                'name' => $tool['name'],
                'description' => $tool['description'],
                'input_schema' => $tool['input_schema'] ?? ['type' => 'object', 'properties' => (object) []],
            ], $options['tools']);
        }

        $response = $this->http((int) ($options['timeout'] ?? 90))
            ->withHeaders([
                'x-api-key' => $this->apiKey,
                'anthropic-version' => '2023-06-01',
            ])
            ->post(rtrim($this->baseUrl, '/').'/messages', $payload);

        if (! $response->successful()) {
            $this->throwApiError($response->status(), $response->json(), $response->body());
        }

        $json = $response->json() ?? [];
        $textParts = [];
        $toolCalls = [];

        foreach ($json['content'] ?? [] as $block) {
            if (($block['type'] ?? '') === 'text') {
                $textParts[] = (string) ($block['text'] ?? '');
            } elseif (($block['type'] ?? '') === 'tool_use') {
                $input = is_array($block['input'] ?? null) ? $block['input'] : [];
                $toolCalls[] = [
                    'id' => (string) ($block['id'] ?? uniqid('toolu_')),
                    'name' => (string) ($block['name'] ?? ''),
                    'arguments' => $input,
                    'raw_arguments' => (string) json_encode($input),
                ];
            }
        }

        $usage = $json['usage'] ?? [];
        $promptTokens = (int) ($usage['input_tokens'] ?? 0);
        $completionTokens = (int) ($usage['output_tokens'] ?? 0);

        return [
            'content' => implode("\n", $textParts),
            'tool_calls' => $toolCalls,
            'model' => (string) ($json['model'] ?? $model),
            'finish_reason' => (string) ($json['stop_reason'] ?? 'end_turn'),
            'usage' => [
                'prompt_tokens' => $promptTokens,
                'completion_tokens' => $completionTokens,
                'total_tokens' => $promptTokens + $completionTokens,
            ],
        ];
    }

    /**
     * Separate system instructions and translate tool messages to Anthropic blocks.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @return array{0: string, 1: array<int, array<string, mixed>>}
     */
    private function splitAndTranslateMessages(array $messages): array
    {
        $system = [];
        $translated = [];

        foreach ($messages as $msg) {
            $role = $msg['role'] ?? 'user';

            if ($role === 'system') {
                if (! empty($msg['content'])) {
                    $system[] = (string) $msg['content'];
                }
                continue;
            }

            if ($role === 'tool') {
                $translated[] = [
                    'role' => 'user',
                    'content' => [
                        [
                            'type' => 'tool_result',
                            'tool_use_id' => (string) ($msg['tool_call_id'] ?? ''),
                            'content' => (string) ($msg['content'] ?? ''),
                        ],
                    ],
                ];
                continue;
            }

            if ($role === 'assistant' && ! empty($msg['tool_calls'])) {
                $blocks = [];
                if (! empty($msg['content'])) {
                    $blocks[] = ['type' => 'text', 'text' => (string) $msg['content']];
                }
                foreach ($msg['tool_calls'] as $call) {
                    $args = $call['arguments'] ?? json_decode((string) ($call['function']['arguments'] ?? '{}'), true);
                    $blocks[] = [
                        'type' => 'tool_use',
                        'id' => (string) ($call['id'] ?? ''),
                        'name' => (string) ($call['name'] ?? $call['function']['name'] ?? ''),
                        'input' => is_array($args) ? $args : (object) [],
                    ];
                }
                $translated[] = ['role' => 'assistant', 'content' => $blocks];
                continue;
            }

            $translated[] = [
                'role' => $role === 'assistant' ? 'assistant' : 'user',
                'content' => (string) ($msg['content'] ?? ''),
            ];
        }

        return [implode("\n\n", $system), $translated];
    }
}

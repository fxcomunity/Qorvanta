<?php

namespace App\AI\Providers;

use Generator;

/**
 * Adapter for OpenAI and OpenAI-compatible Chat Completions APIs.
 */
class OpenAIProvider extends AbstractHttpProvider
{
    public function driver(): string
    {
        return 'openai';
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
            ->withToken($this->apiKey)
            ->get(rtrim($this->baseUrl, '/').'/models');

        if (! $response->successful()) {
            $this->throwApiError($response->status(), $response->json(), $response->body());
        }

        $models = collect($response->json('data', []))
            ->pluck('id')
            ->filter(fn ($id) => is_string($id) && $id !== '')
            ->values()
            ->take(40)
            ->all();

        return $models !== [] ? $models : parent::listModels();
    }

    public function chat(array $messages, array $options = []): array
    {
        $model = (string) ($options['model'] ?? $this->defaultModel ?? 'gpt-4o-mini');

        $payload = [
            'model' => $model,
            'messages' => $this->formatMessages($messages),
            'temperature' => (float) ($options['temperature'] ?? 0.4),
        ];

        if (! empty($options['tools']) && is_array($options['tools'])) {
            $payload['tools'] = $this->formatTools($options['tools']);
            $payload['tool_choice'] = 'auto';
        }

        if (! empty($options['max_tokens'])) {
            $payload['max_tokens'] = (int) $options['max_tokens'];
        }

        $response = $this->http((int) ($options['timeout'] ?? 90))
            ->withToken($this->apiKey)
            ->withHeaders($this->extraHeaders())
            ->post(rtrim($this->baseUrl, '/').'/chat/completions', $payload);

        if (! $response->successful()) {
            $this->throwApiError($response->status(), $response->json(), $response->body());
        }

        $json = $response->json() ?? [];
        $choice = $json['choices'][0] ?? [];
        $message = $choice['message'] ?? [];
        $usage = $json['usage'] ?? [];

        $promptTokens = (int) ($usage['prompt_tokens'] ?? 0);
        $completionTokens = (int) ($usage['completion_tokens'] ?? 0);
        $totalTokens = (int) ($usage['total_tokens'] ?? ($promptTokens + $completionTokens));

        return [
            'content' => is_string($message['content'] ?? null) ? $message['content'] : '',
            'tool_calls' => $this->normalizeToolCalls($message['tool_calls'] ?? []),
            'model' => (string) ($json['model'] ?? $model),
            'finish_reason' => (string) ($choice['finish_reason'] ?? 'stop'),
            'usage' => [
                'prompt_tokens' => $promptTokens,
                'completion_tokens' => $completionTokens,
                'total_tokens' => $totalTokens,
            ],
        ];
    }

    public function stream(array $messages, array $options = []): Generator
    {
        return parent::stream($messages, $options);
    }

    /**
     * @return array<string, string>
     */
    protected function extraHeaders(): array
    {
        return [];
    }

    /**
     * @param  array<int, array<string, mixed>>  $messages
     * @return array<int, array<string, mixed>>
     */
    protected function formatMessages(array $messages): array
    {
        return array_map(function (array $msg): array {
            $formatted = [
                'role' => $msg['role'],
                'content' => $msg['content'] ?? '',
            ];

            if (! empty($msg['tool_calls'])) {
                $formatted['tool_calls'] = $msg['tool_calls'];
                if ($formatted['content'] === '') {
                    $formatted['content'] = null;
                }
            }

            if (! empty($msg['tool_call_id'])) {
                $formatted['tool_call_id'] = $msg['tool_call_id'];
            }

            return $formatted;
        }, $messages);
    }

    /**
     * @param  array<int, array<string, mixed>>  $tools
     * @return array<int, array<string, mixed>>
     */
    protected function formatTools(array $tools): array
    {
        return array_map(fn (array $tool): array => [
            'type' => 'function',
            'function' => [
                'name' => $tool['name'],
                'description' => $tool['description'],
                'parameters' => $tool['input_schema'] ?? ['type' => 'object', 'properties' => (object) []],
            ],
        ], $tools);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawCalls
     * @return array<int, array{id: string, name: string, arguments: array<string, mixed>, raw_arguments: string}>
     */
    protected function normalizeToolCalls(array $rawCalls): array
    {
        $normalized = [];

        foreach ($rawCalls as $call) {
            $fn = $call['function'] ?? [];
            $rawArgs = (string) ($fn['arguments'] ?? '{}');
            $decoded = json_decode($rawArgs, true);

            $normalized[] = [
                'id' => (string) ($call['id'] ?? uniqid('call_')),
                'name' => (string) ($fn['name'] ?? ''),
                'arguments' => is_array($decoded) ? $decoded : [],
                'raw_arguments' => $rawArgs,
                'raw' => $call,
            ];
        }

        return $normalized;
    }
}

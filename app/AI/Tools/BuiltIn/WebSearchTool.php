<?php

namespace App\AI\Tools\BuiltIn;

use App\AI\Tools\Contracts\ToolInterface;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class WebSearchTool implements ToolInterface
{
    public function name(): string
    {
        return 'web_search';
    }

    public function description(): string
    {
        return 'Search public web knowledge snippets via DuckDuckGo Instant Answer API.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => [
                    'type' => 'string',
                    'description' => 'Search query phrase.',
                ],
                'limit' => [
                    'type' => 'integer',
                    'description' => 'Max related topics to return (1-8).',
                ],
            ],
            'required' => ['query'],
        ];
    }

    public function requiresApproval(): bool
    {
        return false;
    }

    public function execute(array $arguments, array $context = []): array
    {
        $query = trim((string) ($arguments['query'] ?? ''));
        $limit = min(8, max(1, (int) ($arguments['limit'] ?? 5)));

        if ($query === '') {
            throw new InvalidArgumentException('Search query is required.');
        }

        $response = Http::timeout(10)
            ->connectTimeout(5)
            ->acceptJson()
            ->get('https://api.duckduckgo.com/', [
                'q' => $query,
                'format' => 'json',
                'no_html' => 1,
                'skip_disambig' => 1,
            ]);

        if (! $response->successful()) {
            return [
                'query' => $query,
                'results' => [],
                'note' => 'Search endpoint returned HTTP '.$response->status(),
            ];
        }

        $data = $response->json() ?? [];
        $results = [];

        if (! empty($data['AbstractText'])) {
            $results[] = [
                'title' => (string) ($data['Heading'] ?? $query),
                'snippet' => (string) $data['AbstractText'],
                'url' => (string) ($data['AbstractURL'] ?? ''),
            ];
        }

        foreach ($data['RelatedTopics'] ?? [] as $topic) {
            if (count($results) >= $limit) {
                break;
            }
            if (! empty($topic['Text']) && ! empty($topic['FirstURL'])) {
                $results[] = [
                    'title' => strtok((string) $topic['Text'], ' -') ?: 'Result',
                    'snippet' => (string) $topic['Text'],
                    'url' => (string) $topic['FirstURL'],
                ];
            }
        }

        return [
            'query' => $query,
            'results' => $results,
        ];
    }
}

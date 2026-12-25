<?php

namespace App\AI\Tools\BuiltIn;

use App\AI\Tools\Contracts\ToolInterface;
use InvalidArgumentException;

class TextProcessingTool implements ToolInterface
{
    public function name(): string
    {
        return 'text_processing';
    }

    public function description(): string
    {
        return 'Analyze or transform text (stats, uppercase, lowercase, format_json, extract_urls).';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'operation' => [
                    'type' => 'string',
                    'enum' => ['stats', 'uppercase', 'lowercase', 'format_json', 'extract_urls'],
                ],
                'text' => [
                    'type' => 'string',
                ],
            ],
            'required' => ['operation', 'text'],
        ];
    }

    public function requiresApproval(): bool
    {
        return false;
    }

    public function execute(array $arguments, array $context = []): array
    {
        $operation = (string) ($arguments['operation'] ?? 'stats');
        $text = (string) ($arguments['text'] ?? '');

        if ($text === '') {
            throw new InvalidArgumentException('Text input cannot be empty.');
        }

        return match ($operation) {
            'stats' => [
                'characters' => mb_strlen($text),
                'words' => str_word_count($text),
                'lines' => substr_count($text, "\n") + 1,
            ],
            'uppercase' => ['result' => mb_strtoupper($text)],
            'lowercase' => ['result' => mb_strtolower($text)],
            'format_json' => [
                'result' => json_encode(
                    json_decode($text, true, 512, JSON_THROW_ON_ERROR),
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
                ),
            ],
            'extract_urls' => [
                'urls' => (function () use ($text): array {
                    preg_match_all('/https?:\/\/[^\s<>"\']+/', $text, $matches);

                    return array_values(array_unique($matches[0]));
                })(),
            ],
            default => throw new InvalidArgumentException("Unsupported text operation [{$operation}]."),
        };
    }
}

<?php

namespace App\AI\Tools\BuiltIn;

use App\AI\Tools\Contracts\ToolInterface;
use InvalidArgumentException;

class DocumentSummarizerTool implements ToolInterface
{
    public function name(): string
    {
        return 'document_summarizer';
    }

    public function description(): string
    {
        return 'Create a concise structured extractive summary from a long document or text.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'text' => [
                    'type' => 'string',
                    'description' => 'Document text to summarize.',
                ],
                'max_sentences' => [
                    'type' => 'integer',
                    'description' => 'Maximum key sentences to extract (1-10).',
                ],
            ],
            'required' => ['text'],
        ];
    }

    public function requiresApproval(): bool
    {
        return false;
    }

    public function execute(array $arguments, array $context = []): array
    {
        $text = trim((string) ($arguments['text'] ?? ''));
        $maxSentences = min(10, max(1, (int) ($arguments['max_sentences'] ?? 4)));

        if ($text === '') {
            throw new InvalidArgumentException('Document text cannot be empty.');
        }

        $sentences = preg_split('/(?<=[.!?])\s+/', preg_replace('/\s+/', ' ', $text) ?? $text) ?: [];
        $sentences = array_values(array_filter($sentences, fn ($s) => mb_strlen(trim($s)) > 12));

        $selected = array_slice($sentences, 0, $maxSentences);

        return [
            'total_words' => str_word_count($text),
            'total_sentences' => count($sentences),
            'highlights' => $selected,
            'summary' => implode(' ', $selected),
        ];
    }
}

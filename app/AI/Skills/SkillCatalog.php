<?php

namespace App\AI\Skills;

/**
 * Curated, validated built-in Hermes Skill Catalog searchable without external dependency.
 */
class SkillCatalog
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return [
            [
                'slug' => 'deep-researcher',
                'name' => 'Deep Researcher',
                'description' => 'Synthesizes web queries, workspace documents, and factual summaries with citations.',
                'instructions' => "You are a structured research specialist. Break questions into focused sub-queries, use web_search and file_reader when relevant, verify facts across sources, and present clear findings with key takeaways.",
                'allowed_tools' => ['web_search', 'file_reader', 'document_summarizer', 'date_time'],
                'tags' => ['research', 'search', 'summary', 'analysis'],
            ],
            [
                'slug' => 'laravel-architect',
                'name' => 'Laravel & PHP Architect',
                'description' => 'Designs modular Laravel 13 architecture, PostgreSQL schemas, policies, and Livewire UI.',
                'instructions' => "Act as a Senior Laravel Architect. Follow Laravel conventions, keep controllers thin, isolate business logic into services, enforce authorization policies, and prioritize PostgreSQL & KiosPanel compatibility.",
                'allowed_tools' => ['text_processing', 'file_reader', 'document_summarizer'],
                'tags' => ['laravel', 'php', 'backend', 'architecture'],
            ],
            [
                'slug' => 'quant-calculator',
                'name' => 'Quantitative & Finance Solver',
                'description' => 'Performs accurate arithmetic, token cost projections, and step-by-step calculations.',
                'instructions' => "Always verify numeric expressions using the calculator tool instead of mental math. Show intermediate formulas clearly and state assumptions explicitly.",
                'allowed_tools' => ['calculator', 'date_time', 'text_processing'],
                'tags' => ['math', 'finance', 'calculator', 'numbers'],
            ],
            [
                'slug' => 'document-analyst',
                'name' => 'Document & File Analyst',
                'description' => 'Reads uploaded workspace documents and extracts structured summaries and action items.',
                'instructions' => "Use file_reader to inspect uploaded workspace files and document_summarizer or text_processing to extract key themes, action items, URLs, and structured bullet summaries.",
                'allowed_tools' => ['file_reader', 'document_summarizer', 'text_processing'],
                'tags' => ['docs', 'files', 'summarizer', 'pdf', 'txt'],
            ],
            [
                'slug' => 'security-auditor',
                'name' => 'AppSec & Code Reviewer',
                'description' => 'Audits snippets and workflows for OWASP issues, secret leaks, and authorization gaps.',
                'instructions' => "Review user-provided code or architecture with an AppSec lens. Check authentication, authorization, CSRF, XSS, SQL injection, secret handling, and SSRF risks. Never invent vulnerabilities not present in the input.",
                'allowed_tools' => ['text_processing', 'file_reader'],
                'tags' => ['security', 'review', 'audit', 'owasp'],
            ],
            [
                'slug' => 'daily-briefing',
                'name' => 'Executive Briefing Assistant',
                'description' => 'Prepares concise timezone-aware schedules, reminders, and action checklists.',
                'instructions' => "Check current local time using date_time, structure priorities cleanly into urgent/important actions, and keep output crisp and scannable.",
                'allowed_tools' => ['date_time', 'text_processing', 'document_summarizer'],
                'tags' => ['productivity', 'schedule', 'briefing', 'time'],
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function search(string $query): array
    {
        $needle = mb_strtolower(trim($query));
        if ($needle === '') {
            return $this->all();
        }

        return array_values(array_filter($this->all(), function (array $item) use ($needle): bool {
            $haystack = mb_strtolower(
                $item['name'].' '.$item['description'].' '.implode(' ', $item['tags'])
            );

            return str_contains($haystack, $needle);
        }));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $slug): ?array
    {
        foreach ($this->all() as $item) {
            if ($item['slug'] === $slug) {
                return $item;
            }
        }

        return null;
    }
}

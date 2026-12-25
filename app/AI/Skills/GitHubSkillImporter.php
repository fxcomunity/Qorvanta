<?php

namespace App\AI\Skills;

use App\AI\Tools\ToolRegistry;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Safely fetches, parses, and validates Agent Skills from GitHub URLs without executing remote code.
 */
class GitHubSkillImporter
{
    private const ALLOWED_HOSTS = [
        'github.com',
        'www.github.com',
        'raw.githubusercontent.com',
    ];

    public function __construct(
        private readonly ToolRegistry $toolRegistry,
    ) {}

    /**
     * Fetch and parse a skill definition from a GitHub repository or SKILL.md URL.
     *
     * @return array{name: string, slug: string, description: string, instructions: string, allowed_tools: array<int, string>, tags: array<int, string>, source_url: string}
     */
    public function fetchFromUrl(string $url): array
    {
        $parsed = $this->validateUrl($url);
        $candidates = $this->buildRawUrlCandidates($parsed);

        $markdown = null;
        $resolvedUrl = $url;

        foreach ($candidates as $candidate) {
            $response = Http::timeout(12)
                ->connectTimeout(6)
                ->withHeaders(['User-Agent' => 'Hermes-Laravel-Skill-Importer/1.0'])
                ->get($candidate);

            if ($response->successful() && trim($response->body()) !== '') {
                $body = $response->body();
                if (strlen($body) > 150_000) {
                    $body = substr($body, 0, 150_000);
                }
                $markdown = $body;
                $resolvedUrl = $candidate;
                break;
            }
        }

        if ($markdown === null) {
            throw new RuntimeException('Could not fetch SKILL.md or README.md from the provided GitHub URL.');
        }

        return $this->parseMarkdownSkill($markdown, $url, $resolvedUrl);
    }

    /**
     * Search public GitHub repositories for AI agent skills (gracefully degrades on network/rate limit).
     *
     * @return array<int, array{name: string, full_name: string, description: string, html_url: string, stars: int}>
     */
    public function searchRepositories(string $query): array
    {
        $trimmed = trim($query);
        if ($trimmed === '') {
            return [];
        }

        try {
            $response = Http::timeout(8)
                ->connectTimeout(4)
                ->withHeaders([
                    'Accept' => 'application/vnd.github+json',
                    'User-Agent' => 'Hermes-Laravel-Skill-Importer/1.0',
                ])
                ->get('https://api.github.com/search/repositories', [
                    'q' => "{$trimmed} skill OR agent in:name,description",
                    'sort' => 'stars',
                    'per_page' => 6,
                ]);

            if (! $response->successful()) {
                return [];
            }

            return collect($response->json('items', []))
                ->map(fn (array $repo): array => [
                    'name' => (string) ($repo['name'] ?? ''),
                    'full_name' => (string) ($repo['full_name'] ?? ''),
                    'description' => Str::limit((string) ($repo['description'] ?? 'GitHub skill repository'), 180),
                    'html_url' => (string) ($repo['html_url'] ?? ''),
                    'stars' => (int) ($repo['stargazers_count'] ?? 0),
                ])
                ->filter(fn (array $repo) => $repo['html_url'] !== '')
                ->values()
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Parse YAML frontmatter and sanitize markdown instructions safely.
     *
     * @return array{name: string, slug: string, description: string, instructions: string, allowed_tools: array<int, string>, tags: array<int, string>, source_url: string}
     */
    public function parseMarkdownSkill(string $markdown, string $originalUrl, string $resolvedUrl): array
    {
        // Strip script tags or dangerous HTML blocks without executing anything.
        $clean = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $markdown) ?? $markdown;
        $meta = [];
        $body = trim($clean);

        if (preg_match('/\A---\s*\R(.*?)\R---\s*\R?(.*)\z/s', $clean, $matches)) {
            $meta = $this->parseSimpleYaml($matches[1]);
            $body = trim($matches[2]);
        }

        $fallbackName = $this->inferNameFromUrl($originalUrl);
        $name = trim((string) ($meta['name'] ?? ''));

        if ($name === '' && preg_match('/^#\s+(.+)$/m', $body, $h1)) {
            $name = trim($h1[1]);
        }
        if ($name === '') {
            $name = $fallbackName;
        }

        $description = trim((string) ($meta['description'] ?? ''));
        if ($description === '') {
            $plain = preg_replace('/\[!\[[^\]]*\]\([^)]*\)\]\([^)]*\)/', '', $body) ?? $body;
            $plain = preg_replace('/!\[[^\]]*\]\([^)]*\)/', '', $plain) ?? $plain;
            $plain = strip_tags($plain);
            $plain = preg_replace('/^#+\s.*$/m', '', $plain) ?? $plain;
            $plain = preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $plain) ?? $plain;
            $plain = trim(preg_replace('/\s+/', ' ', $plain) ?? '');
            $description = Str::limit($plain !== '' ? $plain : 'Imported GitHub skill.', 240);
        }

        $availableTools = array_keys($this->toolRegistry->all());
        $requestedTools = $this->normalizeList($meta['allowed_tools'] ?? $meta['tools'] ?? []);
        $allowedTools = array_values(array_intersect($requestedTools, $availableTools));

        $tags = $this->normalizeList($meta['tags'] ?? ['github']);
        if ($tags === []) {
            $tags = ['github'];
        }

        return [
            'name' => Str::limit($name, 120, ''),
            'slug' => Str::slug($name) ?: 'github-skill',
            'description' => Str::limit($description, 450, ''),
            'instructions' => Str::limit($body !== '' ? $body : $description, 12000, ''),
            'allowed_tools' => $allowedTools,
            'tags' => array_slice($tags, 0, 8),
            'source_url' => $resolvedUrl,
        ];
    }

    /**
     * @return array{host: string, path: string}
     */
    private function validateUrl(string $url): array
    {
        $parts = parse_url(trim($url));

        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https') {
            throw new InvalidArgumentException('GitHub skill URL must start with https://.');
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        if (! in_array($host, self::ALLOWED_HOSTS, true)) {
            throw new InvalidArgumentException('Only github.com and raw.githubusercontent.com URLs are allowed.');
        }

        $path = trim((string) ($parts['path'] ?? ''), '/');
        if ($path === '') {
            throw new InvalidArgumentException('GitHub URL path is incomplete.');
        }

        return ['host' => $host, 'path' => $path];
    }

    /**
     * @param  array{host: string, path: string}  $parsed
     * @return array<int, string>
     */
    private function buildRawUrlCandidates(array $parsed): array
    {
        if ($parsed['host'] === 'raw.githubusercontent.com') {
            return ["https://raw.githubusercontent.com/{$parsed['path']}"];
        }

        $segments = explode('/', $parsed['path']);
        if (count($segments) < 2) {
            throw new InvalidArgumentException('GitHub repository URL must include owner and repository name.');
        }

        [$owner, $repo] = $segments;
        $repo = preg_replace('/\.git$/', '', $repo) ?? $repo;

        // Handle https://github.com/owner/repo/blob/branch/path/to/SKILL.md
        if (($segments[2] ?? null) === 'blob' && count($segments) >= 5) {
            $branch = $segments[3];
            $filePath = implode('/', array_slice($segments, 4));

            return ["https://raw.githubusercontent.com/{$owner}/{$repo}/{$branch}/{$filePath}"];
        }

        // Handle https://github.com/owner/repo/tree/branch/subdir
        if (($segments[2] ?? null) === 'tree' && count($segments) >= 4) {
            $branch = $segments[3];
            $sub = implode('/', array_slice($segments, 4));
            $prefix = $sub !== '' ? "{$sub}/" : '';

            return [
                "https://raw.githubusercontent.com/{$owner}/{$repo}/{$branch}/{$prefix}SKILL.md",
                "https://raw.githubusercontent.com/{$owner}/{$repo}/{$branch}/{$prefix}README.md",
            ];
        }

        return [
            "https://raw.githubusercontent.com/{$owner}/{$repo}/main/SKILL.md",
            "https://raw.githubusercontent.com/{$owner}/{$repo}/master/SKILL.md",
            "https://raw.githubusercontent.com/{$owner}/{$repo}/main/README.md",
            "https://raw.githubusercontent.com/{$owner}/{$repo}/master/README.md",
        ];
    }

    /**
     * Lightweight safe YAML frontmatter key/value parser (no eval or arbitrary object deserialization).
     *
     * @return array<string, string|array<int, string>>
     */
    private function parseSimpleYaml(string $yaml): array
    {
        $result = [];
        $currentListKey = null;

        foreach (preg_split('/\R/', $yaml) ?: [] as $line) {
            if (preg_match('/^\s*-\s+(.+)$/', $line, $listMatch) && $currentListKey !== null) {
                $val = trim($listMatch[1], " \t\"'");
                if (! is_array($result[$currentListKey] ?? null)) {
                    $result[$currentListKey] = [];
                }
                $result[$currentListKey][] = $val;
                continue;
            }

            if (preg_match('/^([a-zA-Z0-9_\-]+)\s*:\s*(.*)$/', trim($line), $kv)) {
                $key = strtolower($kv[1]);
                $value = trim($kv[2]);
                $currentListKey = $value === '' ? $key : null;

                if ($value !== '') {
                    if (str_starts_with($value, '[') && str_ends_with($value, ']')) {
                        $items = array_map(
                            fn ($s) => trim($s, " \t\"'"),
                            explode(',', substr($value, 1, -1))
                        );
                        $result[$key] = array_values(array_filter($items));
                    } else {
                        $result[$key] = trim($value, " \t\"'");
                    }
                }
            }
        }

        return $result;
    }

    /**
     * @param  string|array<int, string>  $value
     * @return array<int, string>
     */
    private function normalizeList(string|array $value): array
    {
        if (is_string($value)) {
            $value = explode(',', $value);
        }

        return array_values(array_filter(array_map(
            fn ($item) => trim((string) $item),
            $value
        )));
    }

    private function inferNameFromUrl(string $url): string
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        $segments = explode('/', $path);
        $candidate = $segments[1] ?? $segments[0] ?? 'GitHub Skill';

        return Str::title(str_replace(['-', '_', '.md'], [' ', ' ', ''], $candidate));
    }
}

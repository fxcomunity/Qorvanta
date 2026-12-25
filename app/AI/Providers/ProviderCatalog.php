<?php

namespace App\AI\Providers;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Searchable catalog of AI provider presets, gateways, and OpenAI-compatible endpoints.
 */
class ProviderCatalog
{
    /**
     * @return array<int, array{id: string, name: string, driver: string, base_url: string, default_model: string, description: string, keywords: array<int, string>}>
     */
    public function all(): array
    {
        return [
            [
                'id' => 'openrouter',
                'name' => 'OpenRouter',
                'driver' => 'openrouter',
                'base_url' => 'https://openrouter.ai/api/v1',
                'default_model' => 'openai/gpt-4o-mini',
                'description' => 'Unified gateway to 200+ models (OpenAI, Claude, Gemini, DeepSeek, Llama).',
                'keywords' => ['openrouter', 'gateway', 'aggregator', 'multi-model'],
            ],
            [
                'id' => 'openai',
                'name' => 'OpenAI',
                'driver' => 'openai',
                'base_url' => 'https://api.openai.com/v1',
                'default_model' => 'gpt-4o-mini',
                'description' => 'Official OpenAI API (GPT-4o, GPT-4.1, o3-mini).',
                'keywords' => ['openai', 'gpt', 'chatgpt', 'gpt-4o'],
            ],
            [
                'id' => 'anthropic',
                'name' => 'Anthropic Claude',
                'driver' => 'anthropic',
                'base_url' => 'https://api.anthropic.com/v1',
                'default_model' => 'claude-3-5-haiku-latest',
                'description' => 'Official Anthropic Messages API (Claude Sonnet, Haiku, Opus).',
                'keywords' => ['anthropic', 'claude', 'sonnet', 'haiku'],
            ],
            [
                'id' => '100milionseek',
                'name' => '100MilionSeek',
                'driver' => 'compatible',
                'base_url' => 'https://100milionseek.top/v1',
                'default_model' => 'deepseek-chat',
                'description' => '100milionseek.top OpenAI-compatible AI endpoint.',
                'keywords' => ['100milion', '100milionseek', '100milionseek.top', '100million', 'seek'],
            ],
            [
                'id' => 'google-gemini',
                'name' => 'Google Gemini (OpenAI Compat)',
                'driver' => 'compatible',
                'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
                'default_model' => 'gemini-2.5-flash',
                'description' => 'Google AI Studio Gemini models via OpenAI-compatible endpoint.',
                'keywords' => ['google', 'gemini', 'ai studio', 'flash', 'pro'],
            ],
            [
                'id' => 'deepseek',
                'name' => 'DeepSeek',
                'driver' => 'compatible',
                'base_url' => 'https://api.deepseek.com/v1',
                'default_model' => 'deepseek-chat',
                'description' => 'DeepSeek V3 / R1 reasoning and coding models.',
                'keywords' => ['deepseek', 'r1', 'deepseek-chat', 'deepseek-reasoner'],
            ],
            [
                'id' => 'groq',
                'name' => 'Groq',
                'driver' => 'compatible',
                'base_url' => 'https://api.groq.com/openai/v1',
                'default_model' => 'llama-3.3-70b-versatile',
                'description' => 'Ultra-fast LPU inference for Llama, Mixtral, and Gemma.',
                'keywords' => ['groq', 'lpu', 'llama', 'fast'],
            ],
            [
                'id' => 'xai-grok',
                'name' => 'xAI (Grok)',
                'driver' => 'compatible',
                'base_url' => 'https://api.x.ai/v1',
                'default_model' => 'grok-2-latest',
                'description' => 'xAI Grok models via OpenAI-compatible API.',
                'keywords' => ['xai', 'grok', 'elon'],
            ],
            [
                'id' => 'mistral',
                'name' => 'Mistral AI',
                'driver' => 'compatible',
                'base_url' => 'https://api.mistral.ai/v1',
                'default_model' => 'mistral-small-latest',
                'description' => 'Mistral Large, Small, and Codestral endpoints.',
                'keywords' => ['mistral', 'codestral', 'mixtral'],
            ],
            [
                'id' => 'together',
                'name' => 'Together AI',
                'driver' => 'compatible',
                'base_url' => 'https://api.together.xyz/v1',
                'default_model' => 'meta-llama/Llama-3.3-70B-Instruct-Turbo',
                'description' => 'Open-weight models hosted on Together AI.',
                'keywords' => ['together', 'llama', 'qwen', 'open-source'],
            ],
            [
                'id' => 'fireworks',
                'name' => 'Fireworks AI',
                'driver' => 'compatible',
                'base_url' => 'https://api.fireworks.ai/inference/v1',
                'default_model' => 'accounts/fireworks/models/llama-v3p3-70b-instruct',
                'description' => 'Low-latency serverless and fine-tuned models.',
                'keywords' => ['fireworks', 'fireworks.ai', 'inference'],
            ],
            [
                'id' => 'perplexity',
                'name' => 'Perplexity Sonar',
                'driver' => 'compatible',
                'base_url' => 'https://api.perplexity.ai',
                'default_model' => 'sonar',
                'description' => 'Search-augmented reasoning via Perplexity Sonar API.',
                'keywords' => ['perplexity', 'sonar', 'search'],
            ],
            [
                'id' => 'qwen-dashscope',
                'name' => 'Alibaba Qwen (DashScope)',
                'driver' => 'compatible',
                'base_url' => 'https://dashscope-intl.aliyuncs.com/compatible-mode/v1',
                'default_model' => 'qwen-plus',
                'description' => 'Alibaba Cloud Qwen models (Qwen-Plus, Qwen-Max, Qwen-Coder).',
                'keywords' => ['qwen', 'alibaba', 'dashscope', 'tongyi'],
            ],
            [
                'id' => 'nvidia-nim',
                'name' => 'NVIDIA NIM',
                'driver' => 'compatible',
                'base_url' => 'https://integrate.api.nvidia.com/v1',
                'default_model' => 'meta/llama-3.1-70b-instruct',
                'description' => 'NVIDIA hosted enterprise AI model endpoints.',
                'keywords' => ['nvidia', 'nim', 'cuda'],
            ],
            [
                'id' => 'cerebras',
                'name' => 'Cerebras Inference',
                'driver' => 'compatible',
                'base_url' => 'https://api.cerebras.ai/v1',
                'default_model' => 'llama-3.3-70b',
                'description' => 'High-speed wafer-scale inference API.',
                'keywords' => ['cerebras', 'fast', 'llama'],
            ],
            [
                'id' => 'sambanova',
                'name' => 'SambaNova Cloud',
                'driver' => 'compatible',
                'base_url' => 'https://api.sambanova.ai/v1',
                'default_model' => 'Meta-Llama-3.3-70B-Instruct',
                'description' => 'SambaNova fast open-model inference.',
                'keywords' => ['sambanova', 'llama'],
            ],
            [
                'id' => 'huggingface',
                'name' => 'Hugging Face Router',
                'driver' => 'compatible',
                'base_url' => 'https://router.huggingface.co/v1',
                'default_model' => 'Qwen/Qwen2.5-72B-Instruct',
                'description' => 'Hugging Face unified inference router.',
                'keywords' => ['huggingface', 'hf', 'router'],
            ],
            [
                'id' => 'siliconflow',
                'name' => 'SiliconFlow',
                'driver' => 'compatible',
                'base_url' => 'https://api.siliconflow.cn/v1',
                'default_model' => 'deepseek-ai/DeepSeek-V3',
                'description' => 'SiliconFlow multi-model OpenAI-compatible API.',
                'keywords' => ['siliconflow', 'deepseek', 'qwen'],
            ],
            [
                'id' => 'ollama-local',
                'name' => 'Ollama (Local / Tunnel)',
                'driver' => 'compatible',
                'base_url' => 'http://127.0.0.1:11434/v1',
                'default_model' => 'llama3.2',
                'description' => 'Local or tunneled Ollama OpenAI-compatible endpoint.',
                'keywords' => ['ollama', 'local', 'self-hosted'],
            ],
            [
                'id' => 'custom-compatible',
                'name' => 'Custom OpenAI-Compatible Provider',
                'driver' => 'compatible',
                'base_url' => 'https://api.openai.com/v1',
                'default_model' => 'gpt-4o-mini',
                'description' => 'Any third-party / reverse-proxy / self-hosted OpenAI-compatible API.',
                'keywords' => ['custom', 'proxy', 'compatible', 'openai-compatible'],
            ],
        ];
    }

    /**
     * Search preset providers and optionally synthesize a custom endpoint from a URL/domain query.
     *
     * @return array<int, array<string, mixed>>
     */
    public function search(string $query, bool $allowWebLookup = false): array
    {
        $trimmed = trim($query);
        if ($trimmed === '') {
            return $this->all();
        }

        $needle = mb_strtolower($trimmed);

        $matches = array_values(array_filter($this->all(), function (array $item) use ($needle): bool {
            $haystack = mb_strtolower(
                $item['id'].' '.$item['name'].' '.$item['base_url'].' '.$item['driver'].' '.$item['description'].' '.implode(' ', $item['keywords'])
            );

            return str_contains($haystack, $needle);
        }));

        if ($allowWebLookup && $matches === [] && ! str_contains($trimmed, '.')) {
            $matches = array_merge($matches, $this->lookupExternalDirectory($trimmed));
        }

        // Always append a direct custom endpoint builder if the user typed a domain/URL or got no preset matches.
        if (str_contains($trimmed, '.') || str_starts_with($needle, 'http') || $matches === []) {
            $customUrl = $this->normalizeCandidateUrl($trimmed);
            if ($customUrl !== null) {
                $host = parse_url($customUrl, PHP_URL_HOST) ?: $trimmed;
                $matches[] = [
                    'id' => 'custom-'.md5($customUrl),
                    'name' => ucfirst((string) preg_replace('/^www\./', '', (string) $host)),
                    'driver' => 'compatible',
                    'base_url' => $customUrl,
                    'default_model' => 'gpt-4o-mini',
                    'description' => "Custom OpenAI-compatible endpoint ({$customUrl})",
                    'keywords' => [$trimmed, (string) $host],
                    'is_custom' => true,
                ];
            }
        }

        return $matches;
    }

    private function normalizeCandidateUrl(string $raw): ?string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        if (! preg_match('#^https?://#i', $trimmed)) {
            if (! str_contains($trimmed, '.')) {
                $slug = preg_replace('/[^a-z0-9\-]/', '', strtolower($trimmed));

                return $slug !== '' ? "https://{$slug}.com/v1" : null;
            }
            $trimmed = 'https://'.$trimmed;
        }

        $parts = parse_url($trimmed);
        if (! is_array($parts) || empty($parts['host'])) {
            return null;
        }

        $scheme = $parts['scheme'] ?? 'https';
        $host = $parts['host'];
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = rtrim((string) ($parts['path'] ?? ''), '/');

        if ($path === '') {
            $path = '/v1';
        }

        return "{$scheme}://{$host}{$port}{$path}";
    }

    /**
     * Best-effort discovery from DuckDuckGo when searching an unlisted AI provider name.
     *
     * @return array<int, array<string, mixed>>
     */
    private function lookupExternalDirectory(string $query): array
    {
        try {
            $response = Http::timeout(5)
                ->connectTimeout(3)
                ->acceptJson()
                ->get('https://api.duckduckgo.com/', [
                    'q' => "{$query} ai api",
                    'format' => 'json',
                    'no_html' => 1,
                ]);

            if (! $response->successful()) {
                return [];
            }

            $data = $response->json() ?? [];
            $url = (string) ($data['AbstractURL'] ?? '');
            if ($url === '') {
                return [];
            }

            $normalized = $this->normalizeCandidateUrl($url);
            if ($normalized === null) {
                return [];
            }

            return [[
                'id' => 'discovered-'.md5($normalized),
                'name' => (string) ($data['Heading'] ?: ucfirst($query)),
                'driver' => 'compatible',
                'base_url' => $normalized,
                'default_model' => 'gpt-4o-mini',
                'description' => (string) ($data['AbstractText'] ?: "Discovered endpoint ({$normalized})"),
                'keywords' => [$query],
                'is_custom' => true,
            ]];
        } catch (Throwable) {
            return [];
        }
    }
}

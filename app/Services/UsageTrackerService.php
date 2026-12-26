<?php

namespace App\Services;

use App\AI\Providers\AIProviderFactory;
use App\Models\AgentRun;
use App\Models\Conversation;
use App\Models\ModelProvider;
use App\Models\UsageLedger;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Schema;

/**
 * Records and aggregates realtime token usage per provider, model, and API key fingerprint.
 */
class UsageTrackerService
{
    public function record(
        Workspace $workspace,
        User $user,
        ?ModelProvider $provider,
        string $driver,
        string $model,
        int $promptTokens,
        int $completionTokens,
        ?string $rawApiKey = null,
        ?Conversation $conversation = null,
        ?AgentRun $agentRun = null,
    ): UsageLedger {
        $totalTokens = max(0, $promptTokens) + max(0, $completionTokens);
        $estimatedCost = $this->estimateCostUsd($model, $promptTokens, $completionTokens);

        $attributes = [
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'model_provider_id' => $provider?->id,
            'conversation_id' => $conversation?->id,
            'agent_run_id' => $agentRun?->id,
            'provider_driver' => $driver,
            'model' => $model,
            'prompt_tokens' => max(0, $promptTokens),
            'completion_tokens' => max(0, $completionTokens),
            'total_tokens' => $totalTokens,
            'estimated_cost_usd' => $estimatedCost,
        ];

        if ($this->hasKeyTrackingColumns()) {
            $attributes['key_fingerprint'] = $rawApiKey
                ? AIProviderFactory::fingerprint($rawApiKey)
                : ($provider?->key_fingerprint);

            $attributes['key_hint'] = $rawApiKey
                ? AIProviderFactory::maskHint($rawApiKey)
                : ($provider?->key_hint);
        }

        return UsageLedger::create($attributes);
    }

    /**
     * Aggregate realtime metrics for the Usage dashboard.
     *
     * @return array<string, mixed>
     */
    public function summaryForWorkspace(Workspace $workspace): array
    {
        $base = UsageLedger::query()->where('workspace_id', $workspace->id);

        $totals = (clone $base)
            ->selectRaw('COUNT(*) as requests_count, COALESCE(SUM(prompt_tokens), 0) as prompt_tokens, COALESCE(SUM(completion_tokens), 0) as completion_tokens, COALESCE(SUM(total_tokens), 0) as total_tokens, COALESCE(SUM(estimated_cost_usd), 0) as estimated_cost_usd')
            ->first();

        $byApiKey = $this->hasKeyTrackingColumns()
            ? (clone $base)
                ->selectRaw('key_fingerprint, MAX(key_hint) as key_hint, provider_driver, COUNT(*) as requests_count, SUM(prompt_tokens) as prompt_tokens, SUM(completion_tokens) as completion_tokens, SUM(total_tokens) as total_tokens, SUM(estimated_cost_usd) as estimated_cost_usd, MAX(created_at) as last_used_at')
                ->groupBy('key_fingerprint', 'provider_driver')
                ->orderByDesc('total_tokens')
                ->get()
            : (clone $base)
                ->selectRaw('NULL as key_fingerprint, NULL as key_hint, provider_driver, COUNT(*) as requests_count, SUM(prompt_tokens) as prompt_tokens, SUM(completion_tokens) as completion_tokens, SUM(total_tokens) as total_tokens, SUM(estimated_cost_usd) as estimated_cost_usd, MAX(created_at) as last_used_at')
                ->groupBy('provider_driver')
                ->orderByDesc('total_tokens')
                ->get();

        $byModel = (clone $base)
            ->selectRaw('model, provider_driver, COUNT(*) as requests_count, SUM(total_tokens) as total_tokens, SUM(estimated_cost_usd) as estimated_cost_usd')
            ->groupBy('model', 'provider_driver')
            ->orderByDesc('total_tokens')
            ->limit(10)
            ->get();

        $recent = (clone $base)
            ->latest()
            ->limit(25)
            ->get();

        // 14-day daily token series (aggregated in PHP for PostgreSQL + SQLite portability)
        $startDate = now()->subDays(13)->startOfDay();
        $dailyBuckets = [];
        for ($i = 0; $i < 14; $i++) {
            $d = $startDate->copy()->addDays($i)->format('Y-m-d');
            $dailyBuckets[$d] = [
                'date' => $d,
                'label' => $startDate->copy()->addDays($i)->format('d M'),
                'prompt_tokens' => 0,
                'completion_tokens' => 0,
                'total_tokens' => 0,
                'requests_count' => 0,
                'estimated_cost_usd' => 0.0,
            ];
        }

        $windowEntries = (clone $base)
            ->where('created_at', '>=', $startDate)
            ->get(['prompt_tokens', 'completion_tokens', 'total_tokens', 'estimated_cost_usd', 'created_at']);

        foreach ($windowEntries as $entry) {
            $key = $entry->created_at?->format('Y-m-d');
            if ($key && isset($dailyBuckets[$key])) {
                $dailyBuckets[$key]['prompt_tokens'] += (int) $entry->prompt_tokens;
                $dailyBuckets[$key]['completion_tokens'] += (int) $entry->completion_tokens;
                $dailyBuckets[$key]['total_tokens'] += (int) $entry->total_tokens;
                $dailyBuckets[$key]['requests_count'] += 1;
                $dailyBuckets[$key]['estimated_cost_usd'] += (float) $entry->estimated_cost_usd;
            }
        }

        return [
            'totals' => [
                'requests_count' => (int) ($totals->requests_count ?? 0),
                'prompt_tokens' => (int) ($totals->prompt_tokens ?? 0),
                'completion_tokens' => (int) ($totals->completion_tokens ?? 0),
                'total_tokens' => (int) ($totals->total_tokens ?? 0),
                'estimated_cost_usd' => (float) ($totals->estimated_cost_usd ?? 0),
            ],
            'daily_series' => array_values($dailyBuckets),
            'by_api_key' => $byApiKey,
            'by_model' => $byModel,
            'recent' => $recent,
        ];
    }

    private function hasKeyTrackingColumns(): bool
    {
        return Schema::hasColumn('usage_ledgers', 'key_fingerprint')
            && Schema::hasColumn('usage_ledgers', 'key_hint');
    }

    private function estimateCostUsd(string $model, int $promptTokens, int $completionTokens): float
    {
        $m = strtolower($model);

        [$inPerMillion, $outPerMillion] = match (true) {
            str_contains($m, 'gpt-4o-mini') || str_contains($m, 'haiku') => [0.15, 0.60],
            str_contains($m, 'gpt-4o') => [2.50, 10.00],
            str_contains($m, 'sonnet') => [3.00, 15.00],
            str_contains($m, 'opus') => [15.00, 75.00],
            str_contains($m, 'deepseek') => [0.27, 1.10],
            default => [0.50, 1.50],
        };

        return round(($promptTokens / 1_000_000) * $inPerMillion + ($completionTokens / 1_000_000) * $outPerMillion, 6);
    }
}

<?php

namespace App\AI\Memory;

use App\Models\Conversation;
use App\Models\Memory;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/**
 * Manages short-term conversation summaries and long-term workspace memory safely.
 */
class MemoryService
{
    private const SECRET_PATTERNS = [
        '/sk-[a-zA-Z0-9_\-]{12,}/',
        '/eyJ[a-zA-Z0-9_\-]+\.eyJ[a-zA-Z0-9_\-]+\.[a-zA-Z0-9_\-]+/',
        '/Bearer\s+[a-zA-Z0-9_\-\.]{12,}/i',
        '/(?:password|api[_-]?key|secret[_-]?key)\s*[:=]\s*\S{6,}/i',
    ];

    /**
     * Store a new memory item after verifying it contains no credentials or secrets.
     *
     * @param  array{scope?: string, category?: string, key?: ?string, content: string, source?: string, importance?: int, conversation_id?: ?int, metadata?: ?array<string, mixed>}  $data
     */
    public function remember(Workspace $workspace, User $user, array $data): Memory
    {
        $content = trim((string) ($data['content'] ?? ''));
        $this->assertSafeContent($content);

        return Memory::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'conversation_id' => $data['conversation_id'] ?? null,
            'scope' => $data['scope'] ?? Memory::SCOPE_LONG_TERM,
            'category' => $data['category'] ?? 'knowledge',
            'key' => $data['key'] ?? null,
            'content' => $content,
            'source' => $data['source'] ?? 'manual',
            'importance' => min(10, max(1, (int) ($data['importance'] ?? 5))),
            'metadata' => $data['metadata'] ?? [],
        ]);
    }

    /**
     * Retrieve high-signal long-term memories relevant to the current prompt.
     *
     * @return Collection<int, Memory>
     */
    public function relevantForWorkspace(Workspace $workspace, string $query = '', int $limit = 6): Collection
    {
        $keywords = collect(preg_split('/\s+/', mb_strtolower(trim($query))) ?: [])
            ->filter(fn ($w) => mb_strlen($w) >= 3)
            ->take(5)
            ->values();

        $builder = Memory::query()
            ->where('workspace_id', $workspace->id)
            ->where('scope', Memory::SCOPE_LONG_TERM)
            ->where(function ($q): void {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });

        if ($keywords->isNotEmpty()) {
            $builder->orderByRaw(
                'CASE WHEN '.implode(' OR ', array_fill(0, $keywords->count(), 'LOWER(content) LIKE ?')).' THEN 0 ELSE 1 END',
                $keywords->map(fn ($w) => "%{$w}%")->all()
            );
        }

        return $builder
            ->orderByDesc('importance')
            ->latest('updated_at')
            ->limit($limit)
            ->get();
    }

    /**
     * Refresh short-term rolling summary on a conversation when messages grow long.
     */
    public function refreshConversationSummary(Conversation $conversation): void
    {
        $messages = $conversation->messages()
            ->whereIn('role', ['user', 'assistant'])
            ->latest('id')
            ->limit(8)
            ->get()
            ->reverse();

        if ($messages->count() < 4) {
            return;
        }

        $lines = $messages->map(function ($msg): string {
            $prefix = $msg->role === 'user' ? 'User' : 'Hermes';
            $snippet = mb_substr(preg_replace('/\s+/', ' ', (string) $msg->content) ?? '', 0, 140);

            return "{$prefix}: {$snippet}";
        })->implode(' | ');

        $conversation->forceFill([
            'summary' => mb_substr($lines, 0, 1000),
        ])->save();
    }

    public function updateMemory(Memory $memory, array $data): Memory
    {
        $content = trim((string) ($data['content'] ?? $memory->content));
        $this->assertSafeContent($content);

        $memory->update([
            'scope' => $data['scope'] ?? $memory->scope,
            'category' => $data['category'] ?? $memory->category,
            'key' => $data['key'] ?? $memory->key,
            'content' => $content,
            'importance' => min(10, max(1, (int) ($data['importance'] ?? $memory->importance))),
        ]);

        return $memory->fresh();
    }

    public function deleteMemory(Memory $memory): void
    {
        $memory->delete();
    }

    private function assertSafeContent(string $content): void
    {
        if ($content === '') {
            throw new InvalidArgumentException('Memory content cannot be empty.');
        }

        foreach (self::SECRET_PATTERNS as $pattern) {
            if (preg_match($pattern, $content)) {
                throw new InvalidArgumentException('Sensitive credentials, API keys, or tokens cannot be saved to memory.');
            }
        }
    }
}

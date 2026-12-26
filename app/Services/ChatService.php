<?php

namespace App\Services;

use App\AI\Providers\AIProviderFactory;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\ModelProvider;
use App\Models\UploadedFile;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Direct conversational AI service (ChatGPT-style) separate from autonomous AgentLoop.
 */
class ChatService
{
    public function __construct(
        private readonly AIProviderFactory $providerFactory,
        private readonly UsageTrackerService $usageTracker,
    ) {}

    /**
     * Send a direct conversational turn using AIProviderInterface without AgentLoop tool calling.
     *
     * @return array{user_message: Message, assistant_message: Message, usage: array<string, mixed>, model: string}
     */
    public function reply(
        Workspace $workspace,
        User $user,
        Conversation $conversation,
        ModelProvider $providerModel,
        string $userText,
        ?string $model = null,
        ?string $clientApiKey = null,
    ): array {
        $selectedModel = trim((string) ($model ?: $conversation->model ?: $providerModel->default_model));
        if ($selectedModel === '') {
            $selectedModel = 'gpt-4o-mini';
        }

        $userMessage = Message::create([
            'conversation_id' => $conversation->id,
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'role' => 'user',
            'content' => $userText,
        ]);

        $provider = $this->providerFactory->fromModelProvider($providerModel, $clientApiKey);
        $messages = $this->buildChatMessages($workspace, $conversation);

        $response = $provider->chat($messages, [
            'model' => $selectedModel,
        ]);

        $content = trim((string) ($response['content'] ?? ''));
        if ($content === '') {
            throw new RuntimeException('Model did not return a text response.');
        }

        $usage = is_array($response['usage'] ?? null) ? $response['usage'] : [];
        $promptTokens = (int) ($usage['prompt_tokens'] ?? 0);
        $completionTokens = (int) ($usage['completion_tokens'] ?? 0);
        $totalTokens = (int) ($usage['total_tokens'] ?? ($promptTokens + $completionTokens));
        $usedModel = (string) ($response['model'] ?? $selectedModel);

        $assistantMessage = Message::create([
            'conversation_id' => $conversation->id,
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'role' => 'assistant',
            'content' => $content,
            'model' => $usedModel,
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $totalTokens,
        ]);

        $this->usageTracker->record(
            workspace: $workspace,
            user: $user,
            provider: $providerModel,
            driver: $providerModel->driver,
            model: $usedModel,
            promptTokens: $promptTokens,
            completionTokens: $completionTokens,
            rawApiKey: $clientApiKey,
            conversation: $conversation,
            agentRun: null,
        );

        $conversation->forceFill([
            'model_provider_id' => $providerModel->id,
            'model' => $usedModel,
            'last_message_at' => now(),
        ])->save();

        $this->compactSummaryIfNeeded($conversation);

        return [
            'user_message' => $userMessage,
            'assistant_message' => $assistantMessage,
            'usage' => $usage,
            'model' => $usedModel,
        ];
    }

    /**
     * @return array<int, array{role: string, content: string}>
     */
    private function buildChatMessages(Workspace $workspace, Conversation $conversation): array
    {
        $systemLines = [
            "You are Qorvanta Hermes Chat, a helpful, clear, and concise conversational AI assistant inside workspace \"{$workspace->name}\".",
            'Answer naturally in the user\'s language, format code and structured lists cleanly in Markdown, and do not invent secrets or API keys.',
        ];

        if (! empty($conversation->system_prompt)) {
            $systemLines[] = "### Custom Instructions\n{$conversation->system_prompt}";
        }

        if (! empty($conversation->summary)) {
            $systemLines[] = "### Conversation Summary\n{$conversation->summary}";
        }

        $attachments = UploadedFile::query()
            ->where('workspace_id', $workspace->id)
            ->where('conversation_id', $conversation->id)
            ->latest('id')
            ->limit(3)
            ->get();

        if ($attachments->isNotEmpty()) {
            $snippets = [];
            foreach ($attachments as $file) {
                $snippet = $this->readAttachmentSnippet($file);
                if ($snippet !== '') {
                    $snippets[] = "--- File: {$file->original_name} ---\n{$snippet}";
                }
            }
            if ($snippets !== []) {
                $systemLines[] = "### Attached Conversation Context\n".implode("\n\n", $snippets);
            }
        }

        $recent = $conversation->messages()
            ->whereIn('role', ['user', 'assistant'])
            ->latest('id')
            ->limit(20)
            ->get()
            ->reverse()
            ->map(fn (Message $m): array => [
                'role' => $m->role,
                'content' => (string) $m->content,
            ])
            ->values()
            ->all();

        return array_merge(
            [['role' => 'system', 'content' => implode("\n\n", $systemLines)]],
            $recent,
        );
    }

    private function readAttachmentSnippet(UploadedFile $file): string
    {
        try {
            if (! Storage::disk($file->disk ?: 'local')->exists($file->path)) {
                return '';
            }
            $raw = (string) Storage::disk($file->disk ?: 'local')->get($file->path);

            return mb_substr(trim($raw), 0, 4000);
        } catch (\Throwable) {
            return '';
        }
    }

    private function compactSummaryIfNeeded(Conversation $conversation): void
    {
        $count = $conversation->messages()->count();
        if ($count < 24 || $count % 10 !== 0) {
            return;
        }

        $older = $conversation->messages()
            ->whereIn('role', ['user', 'assistant'])
            ->orderBy('id')
            ->limit(max(0, $count - 16))
            ->get();

        if ($older->isEmpty()) {
            return;
        }

        $summary = $older->map(function (Message $m): string {
            $label = $m->role === 'user' ? 'User' : 'Assistant';

            return $label.': '.mb_substr(preg_replace('/\s+/', ' ', (string) $m->content) ?? '', 0, 140);
        })->implode("\n");

        $conversation->forceFill([
            'summary' => mb_substr($summary, 0, 2000),
        ])->save();
    }
}

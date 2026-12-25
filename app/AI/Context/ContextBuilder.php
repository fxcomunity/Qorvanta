<?php

namespace App\AI\Context;

use App\AI\Memory\MemoryService;
use App\AI\Skills\SkillService;
use App\Models\Conversation;
use App\Models\UploadedFile;
use App\Models\Workspace;

/**
 * Assembles short-term history, long-term memory, active skills, and workspace file index for the Agent.
 */
class ContextBuilder
{
    public function __construct(
        private readonly MemoryService $memoryService,
        private readonly SkillService $skillService,
    ) {}

    /**
     * @return array{system_prompt: string, messages: array<int, array<string, mixed>>, allowed_tools: ?array<int, string>}
     */
    public function build(Workspace $workspace, Conversation $conversation, string $userPrompt): array
    {
        $memories = $this->memoryService->relevantForWorkspace($workspace, $userPrompt, 6);
        $skillPolicy = $this->skillService->activePromptPolicy($workspace);

        $files = UploadedFile::query()
            ->where('workspace_id', $workspace->id)
            ->where(function ($q) use ($conversation): void {
                $q->where('conversation_id', $conversation->id)->orWhereNull('conversation_id');
            })
            ->latest()
            ->limit(8)
            ->get();

        $systemSections = [
            "You are Hermes, an autonomous, security-conscious personal AI Agent operating inside workspace \"{$workspace->name}\".",
            'Reason carefully, use available tools when factual verification, calculation, file reading, or live lookup helps, and never fabricate tool results or credentials.',
        ];

        if (! empty($conversation->system_prompt)) {
            $systemSections[] = "### Workspace Conversation Instructions\n{$conversation->system_prompt}";
        }

        if ($skillPolicy['instructions'] !== '') {
            $systemSections[] = "## Active Skills\n{$skillPolicy['instructions']}";
        }

        if ($memories->isNotEmpty()) {
            $memoryLines = $memories->map(fn ($m) => "- [{$m->category}] {$m->content}")->implode("\n");
            $systemSections[] = "## Relevant Workspace Memory\n{$memoryLines}";
        }

        if ($files->isNotEmpty()) {
            $fileLines = $files->map(fn ($f) => "- file_id={$f->id}: {$f->original_name} ({$f->mime_type})")->implode("\n");
            $systemSections[] = "## Available Uploaded Files (use file_reader with file_id)\n{$fileLines}";
        }

        if (! empty($conversation->summary)) {
            $systemSections[] = "## Earlier Conversation Summary\n{$conversation->summary}";
        }

        $recentMessages = $conversation->messages()
            ->whereIn('role', ['user', 'assistant'])
            ->latest('id')
            ->limit(14)
            ->get()
            ->reverse()
            ->map(fn ($m): array => [
                'role' => $m->role,
                'content' => (string) $m->content,
            ])
            ->values()
            ->all();

        $systemPrompt = implode("\n\n", $systemSections);

        $messages = array_merge(
            [['role' => 'system', 'content' => $systemPrompt]],
            $recentMessages,
        );

        return [
            'system_prompt' => $systemPrompt,
            'messages' => $messages,
            'allowed_tools' => $skillPolicy['allowed_tools'],
        ];
    }
}

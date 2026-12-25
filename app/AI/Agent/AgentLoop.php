<?php

namespace App\AI\Agent;

use App\AI\Context\ContextBuilder;
use App\AI\Memory\MemoryService;
use App\AI\Planning\AgentPlanner;
use App\AI\Providers\AIProviderFactory;
use App\AI\Tools\ToolRegistry;
use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\ModelProvider;
use App\Models\User;
use App\Models\Workspace;
use App\Services\UsageTrackerService;
use RuntimeException;
use Throwable;

/**
 * Core Hermes AgentLoop executing multi-step planning, tool validation/execution, and token accounting.
 */
class AgentLoop
{
    public function __construct(
        private readonly ContextBuilder $contextBuilder,
        private readonly AgentPlanner $planner,
        private readonly ToolRegistry $toolRegistry,
        private readonly AIProviderFactory $providerFactory,
        private readonly UsageTrackerService $usageTracker,
        private readonly MemoryService $memoryService,
    ) {}

    /**
     * Run a full AgentLoop turn for a user instruction inside an isolated workspace.
     *
     * @param  array{model?: ?string, client_api_key?: ?string, max_iterations?: ?int, timeout_seconds?: ?int}  $options
     */
    public function execute(
        Workspace $workspace,
        User $user,
        Conversation $conversation,
        ModelProvider $providerModel,
        string $instruction,
        array $options = [],
    ): AgentRun {
        $maxIterations = max(1, min(20, (int) ($options['max_iterations'] ?? config('hermes.agent.max_iterations', 12))));
        $timeoutSeconds = max(15, (int) ($options['timeout_seconds'] ?? config('hermes.agent.timeout_seconds', 120)));
        $selectedModel = (string) ($options['model'] ?? $conversation->model ?? $providerModel->default_model);
        $clientApiKey = $options['client_api_key'] ?? null;

        // 1. Persist user message.
        Message::create([
            'conversation_id' => $conversation->id,
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'role' => 'user',
            'content' => $instruction,
        ]);

        // 2. Create AgentRun in running state.
        $agentRun = AgentRun::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'conversation_id' => $conversation->id,
            'status' => AgentRun::STATUS_RUNNING,
            'goal' => $instruction,
            'max_iterations' => $maxIterations,
            'started_at' => now(),
        ]);

        $stepCounter = 0;
        $startedAt = microtime(true);
        $seenToolSignatures = [];
        $totalPromptTokens = 0;
        $totalCompletionTokens = 0;

        try {
            $provider = $this->providerFactory->fromModelProvider($providerModel, $clientApiKey);
            $context = $this->contextBuilder->build($workspace, $conversation, $instruction);
            $messages = $context['messages'];
            $toolSchemas = $this->toolRegistry->schemasForAgent($context['allowed_tools']);

            $stepCounter++;
            AgentStep::create([
                'agent_run_id' => $agentRun->id,
                'workspace_id' => $workspace->id,
                'step_number' => $stepCounter,
                'type' => 'plan',
                'status' => AgentRun::STATUS_COMPLETED,
                'title' => 'Context, memory, and skills loaded',
                'output' => [
                    'tools_available' => collect($toolSchemas)->pluck('name')->all(),
                    'model' => $selectedModel,
                ],
            ]);

            $finalAnswer = '';

            for ($iteration = 1; $iteration <= $maxIterations; $iteration++) {
                if ((microtime(true) - $startedAt) > $timeoutSeconds) {
                    throw new RuntimeException("Agent execution timed out after {$timeoutSeconds} seconds.");
                }

                $agentRun->forceFill(['iteration_count' => $iteration])->save();

                $callStart = hrtime(true);
                $decision = $this->planner->decideNextStep($provider, $messages, $toolSchemas, [
                    'model' => $selectedModel,
                ]);
                $callDurationMs = (int) ((hrtime(true) - $callStart) / 1_000_000);

                $usage = $decision['usage'] ?? [];
                $promptTokens = (int) ($usage['prompt_tokens'] ?? 0);
                $completionTokens = (int) ($usage['completion_tokens'] ?? 0);
                $totalPromptTokens += $promptTokens;
                $totalCompletionTokens += $completionTokens;

                // Record realtime token usage immediately after each provider response.
                $this->usageTracker->record(
                    workspace: $workspace,
                    user: $user,
                    provider: $providerModel,
                    driver: $providerModel->driver,
                    model: (string) ($decision['model'] ?? $selectedModel),
                    promptTokens: $promptTokens,
                    completionTokens: $completionTokens,
                    rawApiKey: $clientApiKey,
                    conversation: $conversation,
                    agentRun: $agentRun,
                );

                $toolCalls = $decision['tool_calls'] ?? [];

                if ($toolCalls === []) {
                    $finalAnswer = trim((string) ($decision['content'] ?? ''));

                    $stepCounter++;
                    AgentStep::create([
                        'agent_run_id' => $agentRun->id,
                        'workspace_id' => $workspace->id,
                        'step_number' => $stepCounter,
                        'type' => 'response',
                        'status' => AgentRun::STATUS_COMPLETED,
                        'title' => 'Final response generated',
                        'output' => ['preview' => mb_substr($finalAnswer, 0, 240)],
                        'duration_ms' => $callDurationMs,
                        'tokens_used' => $promptTokens + $completionTokens,
                    ]);

                    break;
                }

                // Record assistant tool-call message into working context.
                $messages[] = [
                    'role' => 'assistant',
                    'content' => (string) ($decision['content'] ?? ''),
                    'tool_calls' => array_map(fn (array $call): array => $call['raw'] ?? [
                        'id' => $call['id'],
                        'type' => 'function',
                        'function' => [
                            'name' => $call['name'],
                            'arguments' => $call['raw_arguments'] ?? json_encode($call['arguments']),
                        ],
                    ], $toolCalls),
                ];

                foreach ($toolCalls as $call) {
                    $toolName = (string) ($call['name'] ?? '');
                    $arguments = is_array($call['arguments'] ?? null) ? $call['arguments'] : [];
                    $signature = $toolName.':'.json_encode($arguments);

                    if (($seenToolSignatures[$signature] ?? 0) >= 2) {
                        throw new RuntimeException("Infinite loop prevented: repeated identical tool call [{$toolName}].");
                    }
                    $seenToolSignatures[$signature] = ($seenToolSignatures[$signature] ?? 0) + 1;

                    $stepCounter++;
                    $toolStep = AgentStep::create([
                        'agent_run_id' => $agentRun->id,
                        'workspace_id' => $workspace->id,
                        'step_number' => $stepCounter,
                        'type' => 'tool_call',
                        'status' => AgentRun::STATUS_RUNNING,
                        'title' => "Tool: {$toolName}",
                        'input' => $arguments,
                    ]);

                    $execution = $this->toolRegistry->execute(
                        name: $toolName,
                        arguments: $arguments,
                        workspace: $workspace,
                        user: $user,
                        agentRun: $agentRun,
                        agentStep: $toolStep,
                        allowedNames: $context['allowed_tools'],
                    );

                    $toolStep->update([
                        'status' => $execution->status === 'completed' ? AgentRun::STATUS_COMPLETED : AgentRun::STATUS_FAILED,
                        'output' => $execution->output ?? ['error' => $execution->error_message],
                        'error_message' => $execution->error_message,
                        'duration_ms' => $execution->duration_ms,
                    ]);

                    $toolResultPayload = $execution->status === 'completed'
                        ? json_encode($execution->output, JSON_UNESCAPED_SLASHES)
                        : json_encode(['status' => $execution->status, 'error' => $execution->error_message]);

                    $messages[] = [
                        'role' => 'tool',
                        'tool_call_id' => $call['id'],
                        'content' => (string) $toolResultPayload,
                    ];
                }
            }

            if ($finalAnswer === '') {
                $finalAnswer = 'Agent reached the maximum iteration limit before producing a final summary.';
            }

            Message::create([
                'conversation_id' => $conversation->id,
                'workspace_id' => $workspace->id,
                'user_id' => null,
                'role' => 'assistant',
                'content' => $finalAnswer,
                'model' => $selectedModel,
                'prompt_tokens' => $totalPromptTokens,
                'completion_tokens' => $totalCompletionTokens,
                'total_tokens' => $totalPromptTokens + $totalCompletionTokens,
            ]);

            $conversation->forceFill([
                'last_message_at' => now(),
                'model' => $selectedModel,
                'model_provider_id' => $providerModel->id,
            ])->save();

            $this->memoryService->refreshConversationSummary($conversation);

            $agentRun->forceFill([
                'status' => AgentRun::STATUS_COMPLETED,
                'final_output' => $finalAnswer,
                'completed_at' => now(),
            ])->save();

            return $agentRun->fresh('steps');
        } catch (Throwable $e) {
            $stepCounter++;
            AgentStep::create([
                'agent_run_id' => $agentRun->id,
                'workspace_id' => $workspace->id,
                'step_number' => $stepCounter,
                'type' => 'error',
                'status' => AgentRun::STATUS_FAILED,
                'title' => 'Execution failed',
                'error_message' => $e->getMessage(),
            ]);

            $agentRun->forceFill([
                'status' => AgentRun::STATUS_FAILED,
                'error_message' => $e->getMessage(),
                'completed_at' => now(),
            ])->save();

            throw $e;
        }
    }
}

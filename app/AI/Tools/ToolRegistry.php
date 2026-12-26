<?php

namespace App\AI\Tools;

use App\AI\Tools\BuiltIn\BackupToDriveTool;
use App\AI\Tools\BuiltIn\CalculatorTool;
use App\AI\Tools\BuiltIn\DateTimeTool;
use App\AI\Tools\BuiltIn\DocumentSummarizerTool;
use App\AI\Tools\BuiltIn\FileReaderTool;
use App\AI\Tools\BuiltIn\ScheduleTaskTool;
use App\AI\Tools\BuiltIn\SendEmailTool;
use App\AI\Tools\BuiltIn\SendNotificationTool;
use App\AI\Tools\BuiltIn\TextProcessingTool;
use App\AI\Tools\BuiltIn\WebSearchTool;
use App\AI\Tools\Contracts\ToolInterface;
use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Models\Tool;
use App\Models\ToolExecution;
use App\Models\User;
use App\Models\Workspace;
use Throwable;

/**
 * Central Tool Registry enforcing permission checks and execution audit logs.
 */
class ToolRegistry
{
    /** @var array<string, ToolInterface> */
    private array $tools = [];

    public function __construct()
    {
        $this->registerDefaults();
    }

    private function registerDefaults(): void
    {
        foreach ([
            new CalculatorTool(),
            new DateTimeTool(),
            new TextProcessingTool(),
            new WebSearchTool(),
            new FileReaderTool(),
            new DocumentSummarizerTool(),
            new ScheduleTaskTool(),
            new SendNotificationTool(),
            new SendEmailTool(),
            new BackupToDriveTool(),
        ] as $tool) {
            $this->register($tool);
        }
    }

    public function register(ToolInterface $tool): void
    {
        $this->tools[$tool->name()] = $tool;
    }

    /**
     * @return array<string, ToolInterface>
     */
    public function all(): array
    {
        return $this->tools;
    }

    public function get(string $name): ?ToolInterface
    {
        return $this->tools[$name] ?? null;
    }

    /**
     * Sync built-in tool definitions into the database table for workspace visibility & toggles.
     */
    public function syncBuiltIns(): void
    {
        foreach ($this->tools as $tool) {
            Tool::query()->updateOrCreate(
                ['workspace_id' => null, 'name' => $tool->name()],
                [
                    'display_name' => str($tool->name())->replace('_', ' ')->title()->toString(),
                    'description' => $tool->description(),
                    'category' => 'built_in',
                    'input_schema' => $tool->inputSchema(),
                    'permission_level' => $tool->requiresApproval() ? 'requires_approval' : 'safe',
                    'requires_approval' => $tool->requiresApproval(),
                    'is_builtin' => true,
                ]
            );
        }
    }

    /**
     * Return tool schemas filtered by active state and optional skill allowlist.
     *
     * @param  array<int, string>|null  $allowedNames
     * @return array<int, array<string, mixed>>
     */
    public function schemasForAgent(?array $allowedNames = null): array
    {
        $this->syncBuiltIns();

        $activeNames = Tool::query()
            ->whereNull('workspace_id')
            ->where('is_active', true)
            ->pluck('name')
            ->all();

        $schemas = [];

        foreach ($this->tools as $name => $tool) {
            if (! in_array($name, $activeNames, true)) {
                continue;
            }
            if ($allowedNames !== null && $allowedNames !== [] && ! in_array($name, $allowedNames, true)) {
                continue;
            }
            $schemas[] = [
                'name' => $tool->name(),
                'description' => $tool->description(),
                'input_schema' => $tool->inputSchema(),
            ];
        }

        return $schemas;
    }

    /**
     * Validate permission, execute the tool, and record a ToolExecution log.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function execute(
        string $name,
        array $arguments,
        Workspace $workspace,
        User $user,
        ?AgentRun $agentRun = null,
        ?AgentStep $agentStep = null,
        ?array $allowedNames = null,
    ): ToolExecution {
        $tool = $this->get($name);
        $dbTool = Tool::query()->whereNull('workspace_id')->where('name', $name)->first();

        if ($tool === null || ($dbTool && ! $dbTool->is_active)) {
            return ToolExecution::create([
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'agent_run_id' => $agentRun?->id,
                'agent_step_id' => $agentStep?->id,
                'tool_id' => $dbTool?->id,
                'tool_name' => $name,
                'status' => 'failed',
                'input' => $arguments,
                'error_message' => "Tool [{$name}] is unavailable or disabled.",
            ]);
        }

        if ($allowedNames !== null && $allowedNames !== [] && ! in_array($name, $allowedNames, true)) {
            return ToolExecution::create([
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'agent_run_id' => $agentRun?->id,
                'agent_step_id' => $agentStep?->id,
                'tool_id' => $dbTool?->id,
                'tool_name' => $name,
                'status' => 'rejected',
                'input' => $arguments,
                'error_message' => "Tool [{$name}] is not permitted by active skill policy.",
            ]);
        }

        $requiresApproval = $dbTool ? $dbTool->requires_approval : $tool->requiresApproval();
        if ($requiresApproval) {
            return ToolExecution::create([
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'agent_run_id' => $agentRun?->id,
                'agent_step_id' => $agentStep?->id,
                'tool_id' => $dbTool?->id,
                'tool_name' => $name,
                'status' => 'pending_approval',
                'input' => $arguments,
                'error_message' => 'Execution requires explicit user approval.',
            ]);
        }

        $started = hrtime(true);

        try {
            $output = $tool->execute($arguments, [
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
            ]);
            $durationMs = (int) ((hrtime(true) - $started) / 1_000_000);

            return ToolExecution::create([
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'agent_run_id' => $agentRun?->id,
                'agent_step_id' => $agentStep?->id,
                'tool_id' => $dbTool?->id,
                'tool_name' => $name,
                'status' => 'completed',
                'input' => $arguments,
                'output' => $output,
                'duration_ms' => $durationMs,
            ]);
        } catch (Throwable $e) {
            $durationMs = (int) ((hrtime(true) - $started) / 1_000_000);

            return ToolExecution::create([
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'agent_run_id' => $agentRun?->id,
                'agent_step_id' => $agentStep?->id,
                'tool_id' => $dbTool?->id,
                'tool_name' => $name,
                'status' => 'failed',
                'input' => $arguments,
                'error_message' => $e->getMessage(),
                'duration_ms' => $durationMs,
            ]);
        }
    }
}

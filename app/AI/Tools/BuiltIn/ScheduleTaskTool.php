<?php

namespace App\AI\Tools\BuiltIn;

use App\AI\Tools\Contracts\ToolInterface;
use App\Models\ScheduledTask;
use Cron\CronExpression;
use InvalidArgumentException;
use Throwable;

/**
 * Allows the AI Agent to create scheduled reminders or recurring tasks in the active workspace.
 */
class ScheduleTaskTool implements ToolInterface
{
    public function name(): string
    {
        return 'schedule_task';
    }

    public function description(): string
    {
        return 'Schedule a reminder, notification, or recurring agent task using a 5-field cron expression and IANA timezone.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'name' => [
                    'type' => 'string',
                    'description' => 'Short title for the scheduled task or reminder.',
                ],
                'cron_expression' => [
                    'type' => 'string',
                    'description' => '5-field cron expression, e.g. "0 7 * * *" for 07:00 daily.',
                ],
                'timezone' => [
                    'type' => 'string',
                    'description' => 'IANA timezone, e.g. "Asia/Jakarta".',
                ],
                'prompt' => [
                    'type' => 'string',
                    'description' => 'Notification message or instruction to run at schedule time.',
                ],
            ],
            'required' => ['name', 'cron_expression', 'prompt'],
        ];
    }

    public function requiresApproval(): bool
    {
        return false;
    }

    public function execute(array $arguments, array $context = []): array
    {
        $workspaceId = (int) ($context['workspace_id'] ?? 0);
        $userId = (int) ($context['user_id'] ?? 0);

        $name = trim((string) ($arguments['name'] ?? ''));
        $cronExpr = trim((string) ($arguments['cron_expression'] ?? ''));
        $timezone = trim((string) ($arguments['timezone'] ?? 'Asia/Jakarta')) ?: 'Asia/Jakarta';
        $prompt = trim((string) ($arguments['prompt'] ?? ''));

        if ($workspaceId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException('Valid workspace_id and user_id context are required.');
        }

        if ($name === '' || $cronExpr === '' || $prompt === '') {
            throw new InvalidArgumentException('name, cron_expression, and prompt are required.');
        }

        try {
            $cron = new CronExpression($cronExpr);
            $nextRun = $cron->getNextRunDate('now', 0, false, $timezone);
        } catch (Throwable $e) {
            throw new InvalidArgumentException('Invalid cron_expression or timezone: '.$e->getMessage());
        }

        $task = ScheduledTask::create([
            'workspace_id' => $workspaceId,
            'user_id' => $userId,
            'name' => mb_substr($name, 0, 150),
            'description' => 'Created autonomously by Hermes Agent',
            'prompt' => mb_substr($prompt, 0, 4000),
            'cron_expression' => $cronExpr,
            'timezone' => $timezone,
            'status' => 'active',
            'next_run_at' => $nextRun,
        ]);

        return [
            'scheduled_task_id' => $task->id,
            'name' => $task->name,
            'cron_expression' => $task->cron_expression,
            'timezone' => $task->timezone,
            'next_run_at' => $nextRun->format('Y-m-d H:i:s P'),
            'status' => $task->status,
        ];
    }
}

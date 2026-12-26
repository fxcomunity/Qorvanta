<?php

namespace App\Services;

use App\Models\AgentNotification;
use App\Models\AgentRun;
use App\Models\ScheduledTask;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Persists and delivers realtime notifications for Web Push/Browser and Android APK.
 */
class NotificationDispatcherService
{
    public function isReady(): bool
    {
        return Schema::hasTable('agent_notifications');
    }

    public function send(
        Workspace $workspace,
        User $user,
        string $title,
        string $body,
        string $severity = 'info',
        ?ScheduledTask $task = null,
        ?AgentRun $agentRun = null,
        ?string $actionUrl = null,
    ): ?AgentNotification {
        if (! $this->isReady()) {
            return null;
        }

        $safeSeverity = in_array($severity, ['info', 'alert', 'urgent'], true) ? $severity : 'info';

        return AgentNotification::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'scheduled_task_id' => $task?->id,
            'agent_run_id' => $agentRun?->id,
            'title' => Str::limit(trim($title) ?: 'Hermes Notification', 160, ''),
            'body' => Str::limit(trim($body), 2000, ''),
            'severity' => $safeSeverity,
            'action_url' => $actionUrl ?: route('tasks.index'),
        ]);
    }

    public function broadcastToAllUsers(
        string $title,
        string $body,
        string $severity = 'alert',
        ?string $actionUrl = null,
    ): int {
        if (! $this->isReady()) {
            return 0;
        }

        $count = 0;
        $users = User::query()->where('is_active', true)->get();

        foreach ($users as $user) {
            $workspace = $user->workspaces()->first() ?? $user->ownedWorkspaces()->first();
            if ($workspace === null) {
                continue;
            }

            $this->send(
                workspace: $workspace,
                user: $user,
                title: $title,
                body: $body,
                severity: $severity,
                actionUrl: $actionUrl ?: route('dashboard'),
            );
            $count++;
        }

        return $count;
    }
}

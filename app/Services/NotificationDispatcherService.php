<?php

namespace App\Services;

use App\Models\AgentNotification;
use App\Models\AgentRun;
use App\Models\ScheduledTask;
use App\Models\User;
use App\Models\WhatsappConnection;
use App\Models\Workspace;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Persists and delivers realtime notifications for Web Push/Browser, Android APK, and WhatsApp.
 */
class NotificationDispatcherService
{
    public function __construct(
        private readonly WhatsAppService $whatsApp,
    ) {}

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
        $cleanTitle = Str::limit(trim($title) ?: 'Hermes Notification', 160, '');
        $cleanBody = Str::limit(trim($body), 2000, '');

        $notification = AgentNotification::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'scheduled_task_id' => $task?->id,
            'agent_run_id' => $agentRun?->id,
            'title' => $cleanTitle,
            'body' => $cleanBody,
            'severity' => $safeSeverity,
            'action_url' => $actionUrl ?: route('tasks.index'),
        ]);

        $this->forwardToWhatsApp($workspace, $user, $cleanTitle, $cleanBody, $safeSeverity);

        return $notification;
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
        $workspaceService = app(WorkspaceService::class);

        foreach ($users as $user) {
            $workspace = $user->ownedWorkspaces()->first()
                ?? $user->workspaces()->first()
                ?? $workspaceService->createWorkspace($user, [
                    'name' => "{$user->name}'s Workspace",
                    'description' => 'Personal AI Agent workspace.',
                ], isPersonal: true);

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

    private function forwardToWhatsApp(
        Workspace $workspace,
        User $user,
        string $title,
        string $body,
        string $severity,
    ): void {
        if (! $this->whatsApp->isReady()) {
            return;
        }

        $connections = WhatsappConnection::query()
            ->where('workspace_id', $workspace->id)
            ->where('user_id', $user->id)
            ->where('status', 'connected')
            ->where('notify_enabled', true)
            ->get();

        foreach ($connections as $conn) {
            try {
                $this->whatsApp->sendNotification($conn, $title, $body, $severity);
            } catch (Throwable $e) {
                Log::warning('WhatsApp notification forwarding failed.', [
                    'connection_id' => $conn->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}

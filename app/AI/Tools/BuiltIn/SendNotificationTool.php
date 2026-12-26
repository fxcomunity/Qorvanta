<?php

namespace App\AI\Tools\BuiltIn;

use App\AI\Tools\Contracts\ToolInterface;
use App\Models\User;
use App\Models\Workspace;
use App\Services\NotificationDispatcherService;
use InvalidArgumentException;

/**
 * Allows the AI Agent to send realtime notifications to the user's Browser & Android App.
 */
class SendNotificationTool implements ToolInterface
{
    public function name(): string
    {
        return 'send_notification';
    }

    public function description(): string
    {
        return 'Send a live push notification to the user browser and Android mobile app immediately (supports info, alert, or urgent severity).';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'title' => [
                    'type' => 'string',
                    'description' => 'Notification headline (e.g. "Pengingat Jam 7 Pagi" or "Peringatan Cuaca / Badai").',
                ],
                'message' => [
                    'type' => 'string',
                    'description' => 'Notification body text delivered to browser/phone.',
                ],
                'severity' => [
                    'type' => 'string',
                    'enum' => ['info', 'alert', 'urgent'],
                    'description' => 'Priority level: info, alert, or urgent (high-priority heads-up notification).',
                ],
            ],
            'required' => ['title', 'message'],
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

        $title = trim((string) ($arguments['title'] ?? ''));
        $message = trim((string) ($arguments['message'] ?? ''));
        $severity = (string) ($arguments['severity'] ?? 'alert');

        if ($workspaceId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException('Valid workspace_id and user_id context are required.');
        }

        if ($title === '' || $message === '') {
            throw new InvalidArgumentException('Both title and message are required.');
        }

        $workspace = Workspace::query()->findOrFail($workspaceId);
        $user = User::query()->findOrFail($userId);

        /** @var NotificationDispatcherService $dispatcher */
        $dispatcher = app(NotificationDispatcherService::class);
        $notification = $dispatcher->send(
            workspace: $workspace,
            user: $user,
            title: $title,
            body: $message,
            severity: $severity,
        );

        return [
            'sent' => $notification !== null,
            'notification_id' => $notification?->id,
            'title' => $title,
            'severity' => $severity,
            'timestamp' => now('Asia/Jakarta')->format('l, d F Y, H:i:s').' WIB',
        ];
    }
}

<?php

namespace App\AI\Tools\BuiltIn;

use App\AI\Tools\Contracts\ToolInterface;
use App\Models\User;
use App\Models\Workspace;
use App\Services\DriveBackupService;
use InvalidArgumentException;

/**
 * Allows Hermes Agent to snapshot the current workspace into a ZIP backup (and optional Drive destination).
 */
class BackupToDriveTool implements ToolInterface
{
    public function name(): string
    {
        return 'backup_to_drive';
    }

    public function description(): string
    {
        return 'Create a full sanitized workspace backup ZIP (conversations, memories, skills, schedules) and optionally upload to Google Drive or Drive Webhook.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'destination' => [
                    'type' => 'string',
                    'enum' => ['local', 'google_drive', 'webhook'],
                    'description' => 'Backup destination: local (downloadable ZIP), google_drive, or webhook.',
                ],
                'folder_id' => [
                    'type' => 'string',
                    'description' => 'Optional Google Drive Folder ID.',
                ],
            ],
            'required' => ['destination'],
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

        if ($workspaceId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException('Valid workspace_id and user_id context are required.');
        }

        $workspace = Workspace::query()->findOrFail($workspaceId);
        $user = User::query()->findOrFail($userId);
        $destination = (string) ($arguments['destination'] ?? 'local');

        /** @var DriveBackupService $service */
        $service = app(DriveBackupService::class);
        $backup = $service->createAndUpload($workspace, $user, [
            'destination' => $destination,
            'folder_id' => $arguments['folder_id'] ?? null,
        ]);

        return [
            'backup_id' => $backup->id,
            'file_name' => $backup->file_name,
            'size_bytes' => $backup->size_bytes,
            'status' => $backup->status,
            'external_url' => $backup->external_url,
            'error' => $backup->error_message,
        ];
    }
}

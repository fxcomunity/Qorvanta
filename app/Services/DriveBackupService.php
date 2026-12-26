<?php

namespace App\Services;

use App\Models\DriveBackup;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Generates sanitized workspace backup archives and uploads to the user's Google Drive or Webhook.
 */
class DriveBackupService
{
    /**
     * Build a workspace ZIP archive (excluding secrets/API keys) and optionally upload to Google Drive.
     *
     * @param  array{destination?: string, access_token?: ?string, folder_id?: ?string, webhook_url?: ?string}  $options
     */
    public function createAndUpload(Workspace $workspace, User $user, array $options = []): DriveBackup
    {
        $destination = (string) ($options['destination'] ?? 'local');
        $timestamp = now('Asia/Jakarta')->format('Ymd_His');
        $fileName = "hermes-ws{$workspace->id}-{$timestamp}.zip";
        $relativePath = "hermes/backups/ws_{$workspace->id}/{$fileName}";

        $directory = storage_path("app/private/hermes/backups/ws_{$workspace->id}");
        if (! is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        $payload = [
            'exported_at' => now()->toIso8601String(),
            'workspace' => [
                'id' => $workspace->id,
                'name' => $workspace->name,
                'slug' => $workspace->slug,
                'description' => $workspace->description,
            ],
            'conversations' => $workspace->conversations()->with('messages')->get()->map(fn ($c): array => [
                'title' => $c->title,
                'model' => $c->model,
                'summary' => $c->summary,
                'messages' => $c->messages->map(fn ($m): array => [
                    'role' => $m->role,
                    'content' => $m->content,
                    'created_at' => $m->created_at?->toIso8601String(),
                ])->all(),
            ])->all(),
            'memories' => $workspace->memories()->get(['category', 'title', 'content', 'source', 'created_at'])->toArray(),
            'skills' => $workspace->skills()->get(['name', 'slug', 'description', 'instructions', 'is_active'])->toArray(),
            'scheduled_tasks' => $workspace->scheduledTasks()->get(['name', 'cron_expression', 'prompt', 'is_active'])->toArray(),
            'providers_metadata' => $workspace->modelProviders()->get(['name', 'driver', 'base_url', 'default_model', 'key_storage_mode'])->toArray(),
        ];

        $jsonContent = (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $fullPath = Storage::disk('local')->path($relativePath);
        @mkdir(dirname($fullPath), 0775, true);

        if (class_exists(ZipArchive::class)) {
            $zip = new ZipArchive();
            if ($zip->open($fullPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Failed to create backup ZIP archive.');
            }
            $zip->addFromString('workspace-backup.json', $jsonContent);
            $zip->addFromString('README.txt', "Qorvanta Hermes Backup\nWorkspace: {$workspace->name}\nExported: ".now('Asia/Jakarta')->toDateTimeString()." WIB\nNote: API keys and passwords are excluded for security.\n");
            $zip->close();
        } else {
            $fileName = str_replace('.zip', '.json', $fileName);
            $relativePath = str_replace('.zip', '.json', $relativePath);
            Storage::disk('local')->put($relativePath, $jsonContent);
        }

        $sizeBytes = Storage::disk('local')->exists($relativePath)
            ? (int) Storage::disk('local')->size($relativePath)
            : strlen($jsonContent);

        $backup = DriveBackup::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'destination' => $destination,
            'file_name' => $fileName,
            'local_path' => $relativePath,
            'size_bytes' => $sizeBytes,
            'status' => 'created',
        ]);

        if ($destination === 'google_drive') {
            $token = trim((string) ($options['access_token'] ?? ''));
            if ($token === '') {
                $backup->forceFill([
                    'status' => 'local_only',
                    'error_message' => 'Google OAuth Access Token kosong; file backup tersimpan lokal dan siap diunduh.',
                ])->save();

                return $backup->fresh();
            }

            try {
                $result = $this->uploadToGoogleDrive(
                    fileBytes: (string) Storage::disk('local')->get($relativePath),
                    fileName: $fileName,
                    accessToken: $token,
                    folderId: $options['folder_id'] ?? null,
                );

                $backup->forceFill([
                    'status' => 'uploaded',
                    'external_file_id' => $result['id'] ?? null,
                    'external_url' => $result['webViewLink'] ?? ($result['id'] ? "https://drive.google.com/file/d/{$result['id']}/view" : null),
                    'error_message' => null,
                ])->save();
            } catch (Throwable $e) {
                $backup->forceFill([
                    'status' => 'failed',
                    'error_message' => mb_substr($e->getMessage(), 0, 500),
                ])->save();
            }
        } elseif ($destination === 'webhook') {
            $webhookUrl = trim((string) ($options['webhook_url'] ?? ''));
            if ($webhookUrl === '' || ! str_starts_with($webhookUrl, 'https://')) {
                $backup->forceFill([
                    'status' => 'failed',
                    'error_message' => 'Webhook Drive URL harus menggunakan HTTPS.',
                ])->save();

                return $backup->fresh();
            }

            try {
                $response = Http::timeout(20)->post($webhookUrl, [
                    'file_name' => $fileName,
                    'workspace' => $workspace->name,
                    'base64_zip' => base64_encode((string) Storage::disk('local')->get($relativePath)),
                ]);

                if ($response->failed()) {
                    throw new RuntimeException('Drive webhook HTTP '.$response->status());
                }

                $json = $response->json() ?? [];
                $backup->forceFill([
                    'status' => 'uploaded',
                    'external_file_id' => $json['fileId'] ?? $json['id'] ?? null,
                    'external_url' => $json['url'] ?? $json['webViewLink'] ?? null,
                ])->save();
            } catch (Throwable $e) {
                $backup->forceFill([
                    'status' => 'failed',
                    'error_message' => mb_substr($e->getMessage(), 0, 500),
                ])->save();
            }
        } else {
            $backup->forceFill(['status' => 'uploaded'])->save();
        }

        return $backup->fresh();
    }

    /**
     * @return array<string, mixed>
     */
    private function uploadToGoogleDrive(string $fileBytes, string $fileName, string $accessToken, ?string $folderId = null): array
    {
        $metadata = ['name' => $fileName];
        if (! empty($folderId)) {
            $metadata['parents'] = [trim($folderId)];
        }

        $boundary = 'hermes_drive_'.bin2hex(random_bytes(8));
        $multipartBody = "--{$boundary}\r\n"
            ."Content-Type: application/json; charset=UTF-8\r\n\r\n"
            .json_encode($metadata)."\r\n"
            ."--{$boundary}\r\n"
            ."Content-Type: application/zip\r\n\r\n"
            .$fileBytes."\r\n"
            ."--{$boundary}--";

        $response = Http::withToken($accessToken)
            ->timeout(25)
            ->withBody($multipartBody, "multipart/related; boundary={$boundary}")
            ->post('https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id,name,webViewLink');

        if ($response->failed()) {
            throw new RuntimeException('Google Drive API error (HTTP '.$response->status().'): '.mb_substr($response->body(), 0, 200));
        }

        return $response->json() ?? [];
    }
}

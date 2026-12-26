<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\DriveBackup;
use App\Models\Memory;
use App\Models\Message;
use App\Models\ModelProvider;
use App\Models\Skill;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Generates user-owned workspace backup archives (including optional API keys & chat sessions)
 * and supports upload to Google Drive / Webhook plus restore back into the workspace.
 */
class DriveBackupService
{
    /**
     * Build a workspace ZIP archive and optionally upload to Google Drive or Webhook.
     *
     * @param  array{
     *     destination?: string,
     *     access_token?: ?string,
     *     folder_id?: ?string,
     *     webhook_url?: ?string,
     *     include_api_keys?: bool,
     *     client_api_keys?: ?array<string, string>,
     * }  $options
     */
    public function createAndUpload(Workspace $workspace, User $user, array $options = []): DriveBackup
    {
        $destination = (string) ($options['destination'] ?? 'local');
        $includeApiKeys = (bool) ($options['include_api_keys'] ?? false);
        $clientApiKeys = is_array($options['client_api_keys'] ?? null) ? $options['client_api_keys'] : [];

        $timestamp = now('Asia/Jakarta')->format('Ymd_His');
        $fileName = "hermes-ws{$workspace->id}-{$timestamp}.zip";
        $relativePath = "hermes/backups/ws_{$workspace->id}/{$fileName}";

        $directory = storage_path("app/private/hermes/backups/ws_{$workspace->id}");
        if (! is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        $providers = $workspace->modelProviders()->get();
        $providerList = $providers->map(function (ModelProvider $p) use ($includeApiKeys): array {
            $item = [
                'id' => $p->id,
                'name' => $p->name,
                'driver' => $p->driver,
                'base_url' => $p->base_url,
                'default_model' => $p->default_model,
                'key_storage_mode' => $p->key_storage_mode,
                'is_active' => (bool) $p->is_active,
                'is_default' => (bool) $p->is_default,
            ];

            if ($includeApiKeys && $p->api_key_encrypted) {
                $item['api_key'] = $p->api_key_encrypted;
            }

            return $item;
        })->all();

        $payload = [
            'version' => '2.0',
            'exported_at' => now()->toIso8601String(),
            'includes_api_keys' => $includeApiKeys,
            'owner' => [
                'name' => $user->name,
                'email' => $user->email,
            ],
            'workspace' => [
                'id' => $workspace->id,
                'name' => $workspace->name,
                'slug' => $workspace->slug,
                'description' => $workspace->description,
            ],
            'conversations' => $workspace->conversations()->with('messages')->get()->map(fn ($c): array => [
                'title' => $c->title,
                'model' => $c->model,
                'system_prompt' => $c->system_prompt,
                'summary' => $c->summary,
                'messages' => $c->messages->map(fn ($m): array => [
                    'role' => $m->role,
                    'content' => $m->content,
                    'model' => $m->model,
                    'prompt_tokens' => (int) ($m->prompt_tokens ?? 0),
                    'completion_tokens' => (int) ($m->completion_tokens ?? 0),
                    'total_tokens' => (int) ($m->total_tokens ?? 0),
                    'created_at' => $m->created_at?->toIso8601String(),
                ])->all(),
            ])->all(),
            'memories' => $workspace->memories()->get(['category', 'title', 'content', 'source', 'created_at'])->toArray(),
            'skills' => $workspace->skills()->get(['name', 'slug', 'description', 'instructions', 'is_active'])->toArray(),
            'scheduled_tasks' => $workspace->scheduledTasks()->get(['name', 'cron_expression', 'prompt', 'is_active'])->toArray(),
            'providers' => $providerList,
        ];

        if ($includeApiKeys && $clientApiKeys !== []) {
            $sanitizedKeys = [];
            foreach ($clientApiKeys as $pid => $val) {
                if (is_string($val) && trim($val) !== '') {
                    $sanitizedKeys[(string) $pid] = trim($val);
                }
            }
            $payload['client_api_keys'] = $sanitizedKeys;
        }

        $jsonContent = (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $fullPath = Storage::disk('local')->path($relativePath);
        @mkdir(dirname($fullPath), 0775, true);

        $readmeNote = $includeApiKeys
            ? "Note: This personal backup INCLUDES your selected API keys. Keep this file private in your own Drive!"
            : "Note: API keys and passwords are excluded for security.";

        if (class_exists(ZipArchive::class)) {
            $zip = new ZipArchive();
            if ($zip->open($fullPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Failed to create backup ZIP archive.');
            }
            $zip->addFromString('workspace-backup.json', $jsonContent);
            $zip->addFromString('README.txt', "Qorvanta Hermes Backup\nWorkspace: {$workspace->name}\nOwner: {$user->email}\nExported: ".now('Asia/Jakarta')->toDateTimeString()." WIB\n{$readmeNote}\n");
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
     * Restore conversations, memories, skills, and optional API keys from a saved DriveBackup archive.
     *
     * @return array{conversations: int, messages: int, memories: int, skills: int, providers: int, client_api_keys: array<string, string>}
     */
    public function restore(DriveBackup $backup, Workspace $workspace, User $user): array
    {
        if (! $backup->local_path || ! Storage::disk('local')->exists($backup->local_path)) {
            throw new RuntimeException('File backup tidak ditemukan di server.');
        }

        $fullPath = Storage::disk('local')->path($backup->local_path);
        $rawJson = '';

        if (str_ends_with(strtolower($backup->file_name), '.zip') && class_exists(ZipArchive::class)) {
            $zip = new ZipArchive();
            if ($zip->open($fullPath) !== true) {
                throw new RuntimeException('Arsip ZIP backup tidak dapat dibuka.');
            }
            $content = $zip->getFromName('workspace-backup.json');
            $zip->close();
            if ($content === false) {
                throw new RuntimeException('workspace-backup.json tidak ditemukan di dalam ZIP.');
            }
            $rawJson = $content;
        } else {
            $rawJson = (string) Storage::disk('local')->get($backup->local_path);
        }

        $data = json_decode($rawJson, true);
        if (! is_array($data)) {
            throw new RuntimeException('Format JSON backup tidak valid.');
        }

        $restored = [
            'conversations' => 0,
            'messages' => 0,
            'memories' => 0,
            'skills' => 0,
            'providers' => 0,
            'client_api_keys' => is_array($data['client_api_keys'] ?? null) ? $data['client_api_keys'] : [],
        ];

        // Restore conversations & messages
        foreach ((array) ($data['conversations'] ?? []) as $convData) {
            if (! is_array($convData)) {
                continue;
            }
            $conv = Conversation::create([
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'title' => (string) ($convData['title'] ?? 'Restored Chat'),
                'model' => $convData['model'] ?? null,
                'system_prompt' => $convData['system_prompt'] ?? null,
                'summary' => $convData['summary'] ?? null,
                'last_message_at' => now(),
            ]);
            $restored['conversations']++;

            foreach ((array) ($convData['messages'] ?? []) as $msgData) {
                if (! is_array($msgData)) {
                    continue;
                }
                Message::create([
                    'conversation_id' => $conv->id,
                    'workspace_id' => $workspace->id,
                    'user_id' => $user->id,
                    'role' => in_array($msgData['role'] ?? 'user', ['user', 'assistant', 'system'], true) ? $msgData['role'] : 'user',
                    'content' => (string) ($msgData['content'] ?? ''),
                    'model' => $msgData['model'] ?? null,
                    'prompt_tokens' => (int) ($msgData['prompt_tokens'] ?? 0),
                    'completion_tokens' => (int) ($msgData['completion_tokens'] ?? 0),
                    'total_tokens' => (int) ($msgData['total_tokens'] ?? 0),
                ]);
                $restored['messages']++;
            }
        }

        // Restore memories
        foreach ((array) ($data['memories'] ?? []) as $mem) {
            if (! is_array($mem) || empty($mem['content'])) {
                continue;
            }
            Memory::create([
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'category' => (string) ($mem['category'] ?? 'general'),
                'title' => (string) ($mem['title'] ?? 'Restored Memory'),
                'content' => (string) $mem['content'],
                'source' => 'backup_restore',
            ]);
            $restored['memories']++;
        }

        // Restore skills (avoid slug collisions)
        foreach ((array) ($data['skills'] ?? []) as $sk) {
            if (! is_array($sk) || empty($sk['name'])) {
                continue;
            }
            $slug = Str::slug((string) ($sk['slug'] ?? $sk['name']));
            if (Skill::where('workspace_id', $workspace->id)->where('slug', $slug)->exists()) {
                continue;
            }
            Skill::create([
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'name' => (string) $sk['name'],
                'slug' => $slug,
                'description' => (string) ($sk['description'] ?? ''),
                'instructions' => (string) ($sk['instructions'] ?? ''),
                'is_active' => (bool) ($sk['is_active'] ?? true),
            ]);
            $restored['skills']++;
        }

        // Restore provider metadata (and server API key if included)
        foreach ((array) ($data['providers'] ?? []) as $prov) {
            if (! is_array($prov) || empty($prov['name']) || empty($prov['driver'])) {
                continue;
            }
            $existing = ModelProvider::where('workspace_id', $workspace->id)
                ->where('name', $prov['name'])
                ->where('driver', $prov['driver'])
                ->first();

            if ($existing) {
                continue;
            }

            $attrs = [
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'name' => (string) $prov['name'],
                'driver' => (string) $prov['driver'],
                'base_url' => $prov['base_url'] ?? null,
                'default_model' => $prov['default_model'] ?? null,
                'key_storage_mode' => (string) ($prov['key_storage_mode'] ?? 'client'),
                'is_active' => (bool) ($prov['is_active'] ?? true),
                'is_default' => false,
            ];

            if (! empty($prov['api_key'])) {
                $attrs['api_key_encrypted'] = (string) $prov['api_key'];
            }

            ModelProvider::create($attrs);
            $restored['providers']++;
        }

        return $restored;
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

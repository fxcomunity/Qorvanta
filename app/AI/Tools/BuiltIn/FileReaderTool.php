<?php

namespace App\AI\Tools\BuiltIn;

use App\AI\Tools\Contracts\ToolInterface;
use App\Models\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Safely reads text files belonging strictly to the active workspace.
 */
class FileReaderTool implements ToolInterface
{
    public function name(): string
    {
        return 'file_reader';
    }

    public function description(): string
    {
        return 'Read the text contents of an uploaded file inside the active workspace.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'file_id' => [
                    'type' => 'integer',
                    'description' => 'ID of the uploaded file in the current workspace.',
                ],
                'max_chars' => [
                    'type' => 'integer',
                    'description' => 'Maximum characters to return (default 8000).',
                ],
            ],
            'required' => ['file_id'],
        ];
    }

    public function requiresApproval(): bool
    {
        return false;
    }

    public function execute(array $arguments, array $context = []): array
    {
        $workspaceId = (int) ($context['workspace_id'] ?? 0);
        $fileId = (int) ($arguments['file_id'] ?? 0);
        $maxChars = min(20000, max(200, (int) ($arguments['max_chars'] ?? 8000)));

        if ($workspaceId <= 0 || $fileId <= 0) {
            throw new InvalidArgumentException('Valid workspace_id and file_id are required.');
        }

        $file = UploadedFile::query()
            ->where('workspace_id', $workspaceId)
            ->where('id', $fileId)
            ->firstOrFail();

        $disk = Storage::disk($file->disk ?: 'local');
        if (! $disk->exists($file->path)) {
            throw new InvalidArgumentException('Stored file could not be found.');
        }

        $contents = (string) $disk->get($file->path);

        return [
            'file_id' => $file->id,
            'name' => $file->original_name,
            'mime_type' => $file->mime_type,
            'truncated' => mb_strlen($contents) > $maxChars,
            'content' => mb_substr($contents, 0, $maxChars),
        ];
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\DriveBackup;
use App\Models\Workspace;
use App\Services\DriveBackupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class BackupController extends Controller
{
    public function __construct(
        private readonly DriveBackupService $backupService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $ready = Schema::hasTable('drive_backups');

        $backups = $ready
            ? DriveBackup::query()->where('workspace_id', $workspace->id)->latest('id')->limit(25)->get()
            : collect();

        return view('backups.index', [
            'ready' => $ready,
            'backups' => $backups,
            'workspace' => $workspace,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        if (! Schema::hasTable('drive_backups')) {
            return back()->withErrors(['backup' => 'Tabel drive_backups belum dimigrasi. Jalankan migrasi di Admin Panel.']);
        }

        $validated = $request->validate([
            'destination' => ['required', 'in:local,google_drive,webhook'],
            'access_token' => ['nullable', 'string', 'max:2000'],
            'folder_id' => ['nullable', 'string', 'max:180'],
            'webhook_url' => ['nullable', 'url', 'max:500'],
            'include_api_keys' => ['nullable', 'boolean'],
            'client_api_keys_json' => ['nullable', 'string', 'max:20000'],
        ]);

        $includeApiKeys = $request->boolean('include_api_keys');
        $clientKeys = [];
        if ($includeApiKeys && ! empty($validated['client_api_keys_json'])) {
            $decoded = json_decode((string) $validated['client_api_keys_json'], true);
            if (is_array($decoded)) {
                $clientKeys = $decoded;
            }
        }

        $backup = $this->backupService->createAndUpload($workspace, $request->user(), [
            'destination' => $validated['destination'],
            'access_token' => $validated['access_token'] ?? null,
            'folder_id' => $validated['folder_id'] ?? null,
            'webhook_url' => $validated['webhook_url'] ?? null,
            'include_api_keys' => $includeApiKeys,
            'client_api_keys' => $clientKeys,
        ]);

        if ($backup->status === 'failed') {
            return back()->withErrors(['backup' => 'Backup lokal terbuat, namun upload ke Drive gagal: '.$backup->error_message]);
        }

        $keyNote = $includeApiKeys ? ' (termasuk API Key & Session Chat)' : ' (tanpa API Key)';

        return back()->with('status', "Backup [{$backup->file_name}] siap{$keyNote} ({$backup->status}).");
    }

    public function restore(Request $request, DriveBackup $backup): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($backup->workspace_id === $workspace->id, 403);

        try {
            $summary = $this->backupService->restore($backup, $workspace, $request->user());

            $redirect = back()->with(
                'status',
                "Restore selesai: {$summary['conversations']} session chat ({$summary['messages']} pesan), {$summary['memories']} memory, {$summary['skills']} skill, {$summary['providers']} provider."
            );

            if (! empty($summary['client_api_keys'])) {
                $redirect->with('restored_client_api_keys', $summary['client_api_keys']);
            }

            return $redirect;
        } catch (Throwable $e) {
            return back()->withErrors(['backup' => 'Gagal restore backup: '.$e->getMessage()]);
        }
    }

    public function download(Request $request, DriveBackup $backup): StreamedResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($backup->workspace_id === $workspace->id, 403);
        abort_unless($backup->local_path && Storage::disk('local')->exists($backup->local_path), 404);

        return Storage::disk('local')->download($backup->local_path, $backup->file_name);
    }

    public function destroy(Request $request, DriveBackup $backup): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($backup->workspace_id === $workspace->id, 403);

        if ($backup->local_path && Storage::disk('local')->exists($backup->local_path)) {
            Storage::disk('local')->delete($backup->local_path);
        }

        $backup->delete();

        return back()->with('status', 'Riwayat backup dihapus.');
    }
}

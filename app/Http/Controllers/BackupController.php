<?php

namespace App\Http\Controllers;

use App\Models\DriveBackup;
use App\Models\Workspace;
use App\Services\DriveBackupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\View\View;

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
        ]);

        $backup = $this->backupService->createAndUpload($workspace, $request->user(), [
            'destination' => $validated['destination'],
            'access_token' => $validated['access_token'] ?? null,
            'folder_id' => $validated['folder_id'] ?? null,
            'webhook_url' => $validated['webhook_url'] ?? null,
        ]);

        if ($backup->status === 'failed') {
            return back()->withErrors(['backup' => 'Backup lokal terbuat, namun upload ke Drive gagal: '.$backup->error_message]);
        }

        return back()->with('status', "Backup [{$backup->file_name}] siap ({$backup->status}).");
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

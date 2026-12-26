<?php

namespace App\Http\Controllers;

use App\Models\AgentRun;
use App\Models\AuditLog;
use App\Models\Conversation;
use App\Models\RoleChangeRequest;
use App\Models\UsageLedger;
use App\Models\User;
use App\Models\Workspace;
use App\Services\AuditLogService;
use App\Services\DashboardStatsService;
use App\Services\JwtService;
use App\Services\NotificationDispatcherService;
use App\Services\PlatformControlService;
use App\Services\WhatsAppService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Throwable;

class AdminController extends Controller
{
    public function __construct(
        private readonly DashboardStatsService $statsService,
        private readonly AuditLogService $auditLogService,
        private readonly JwtService $jwtService,
        private readonly PlatformControlService $platformControl,
        private readonly NotificationDispatcherService $notificationDispatcher,
        private readonly WhatsAppService $whatsApp,
    ) {}

    public function index(Request $request): View
    {
        $actor = $request->user();

        $users = User::query()
            ->withCount(['ownedWorkspaces', 'workspaces'])
            ->orderBy('id')
            ->get();

        $workspaces = Workspace::query()
            ->with('owner:id,name,email,role')
            ->withCount(['conversations', 'agentRuns', 'memories', 'skills'])
            ->latest('id')
            ->limit(25)
            ->get();

        $recentAudits = AuditLog::query()
            ->with('user:id,name,email,role')
            ->latest('id')
            ->limit(20)
            ->get();

        $schemaChecks = [
            'user_key_tokens' => $this->jwtService->isTableReady(),
            'skills_extended' => Schema::hasColumn('skills', 'source_type'),
            'usage_key_tracking' => Schema::hasColumn('usage_ledgers', 'key_fingerprint'),
            'provider_client_mode' => Schema::hasColumn('model_providers', 'key_storage_mode'),
            'agent_notifications' => $this->notificationDispatcher->isReady(),
            'platform_settings' => Schema::hasTable('platform_settings'),
            'whatsapp_connections' => Schema::hasTable('whatsapp_connections'),
            'whatsapp_gateway_mode' => Schema::hasColumn('whatsapp_connections', 'gateway_mode'),
            'users_workspace_limit' => Schema::hasColumn('users', 'workspace_limit'),
            'email_accounts' => Schema::hasTable('email_accounts'),
            'drive_backups' => Schema::hasTable('drive_backups'),
            'role_change_requests' => Schema::hasTable('role_change_requests'),
        ];

        $roleRequests = $schemaChecks['role_change_requests']
            ? RoleChangeRequest::query()
                ->with(['requester:id,name,email,role', 'targetUser:id,name,email,role', 'reviewer:id,name,email'])
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
                ->latest('id')
                ->limit(25)
                ->get()
            : collect();

        $controls = $this->platformControl->all();
        $sysWa = $controls['whatsapp_system_gateway'] ?? [];
        $waGatewayHealth = $this->whatsApp->checkGatewayHealth(
            $sysWa['gateway_url'] ?? null,
            (string) ($sysWa['driver'] ?? 'waha'),
            (string) ($sysWa['api_token'] ?? ''),
        );
        $waDiagnostics = $this->whatsApp->environmentDiagnostics();

        return view('admin.index', [
            'actor' => $actor,
            'users' => $users,
            'workspaces' => $workspaces,
            'recentAudits' => $recentAudits,
            'roleRequests' => $roleRequests,
            'schemaChecks' => $schemaChecks,
            'hasPendingSchema' => in_array(false, $schemaChecks, true),
            'controls' => $controls,
            'waGatewayHealth' => $waGatewayHealth,
            'waDiagnostics' => $waDiagnostics,
            'system' => $this->statsService->systemStatus(),
            'platformStats' => [
                'users' => $users->count(),
                'admins' => $users->where('role', 'admin')->count(),
                'owners' => $users->where('role', 'owner')->count(),
                'workspaces' => Workspace::count(),
                'conversations' => Conversation::count(),
                'agent_runs' => AgentRun::count(),
                'total_tokens' => (int) UsageLedger::sum('total_tokens'),
            ],
        ]);
    }

    public function updateMaintenance(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'message' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $enabled = $request->boolean('enabled');
        $this->platformControl->updateMaintenance($enabled, $validated['message'], $request->user());

        $this->auditLogService->record(
            action: 'admin.maintenance_updated',
            user: $request->user(),
            context: ['enabled' => $enabled],
            request: $request,
        );

        return redirect()
            ->route('admin.index')
            ->with('status', 'Maintenance mode is now '.($enabled ? 'ENABLED (non-admin users paused)' : 'DISABLED').'.');
    }

    public function updateAnnouncement(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'title' => ['nullable', 'string', 'max:150'],
            'message' => ['nullable', 'string', 'max:2000'],
            'level' => ['required', 'in:info,warning,urgent'],
            'broadcast_push' => ['nullable', 'boolean'],
        ]);

        $enabled = $request->boolean('enabled');
        $title = trim((string) ($validated['title'] ?? '')) ?: 'Pengumuman Global';
        $message = trim((string) ($validated['message'] ?? ''));

        if ($enabled && $message === '') {
            return back()->withErrors(['announcement' => 'Isi pesan pengumuman sebelum mengaktifkannya.']);
        }

        $this->platformControl->updateAnnouncement(
            enabled: $enabled,
            title: $title,
            message: $message,
            level: $validated['level'],
            actor: $request->user(),
        );

        $pushed = 0;
        if ($enabled && $request->boolean('broadcast_push')) {
            $severity = match ($validated['level']) {
                'urgent' => 'urgent',
                'warning' => 'alert',
                default => 'info',
            };
            $pushed = $this->notificationDispatcher->broadcastToAllUsers($title, $message, $severity, route('dashboard'));
        }

        $this->auditLogService->record(
            action: 'admin.announcement_updated',
            user: $request->user(),
            context: ['enabled' => $enabled, 'level' => $validated['level'], 'pushed_count' => $pushed],
            request: $request,
        );

        $suffix = $pushed > 0 ? " & broadcasted as live notification to {$pushed} user(s)." : '.';

        return redirect()
            ->route('admin.index')
            ->with('status', 'Global announcement updated'.$suffix);
    }

    public function updateUserRole(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();

        $validated = $request->validate([
            'role' => ['required', 'in:member,owner,admin'],
            'reason' => ['nullable', 'string', 'max:400'],
        ]);

        $newRole = $validated['role'];

        if ($user->id === $actor->id && $newRole !== $actor->role) {
            return back()->withErrors(['role' => 'Anda tidak dapat mengubah role akun sendiri dari panel ini.']);
        }

        if ($user->role === $newRole) {
            return back()->with('status', "Role {$user->name} sudah {$newRole}.");
        }

        // Only Owner can directly promote/demote roles (including member <-> admin <-> owner).
        if ($actor->isOwner()) {
            $oldRole = $user->role;
            $user->update(['role' => $newRole]);

            $this->auditLogService->record(
                action: 'admin.user_role_updated',
                user: $actor,
                auditable: $user,
                context: [
                    'target_user_id' => $user->id,
                    'target_email' => $user->email,
                    'old_role' => $oldRole,
                    'new_role' => $newRole,
                    'direct_by_owner' => true,
                ],
                request: $request,
            );

            return redirect()
                ->route('admin.index')
                ->with('status', "Owner langsung mengubah role {$user->name} ({$user->email}) dari {$oldRole} ke {$newRole}.");
        }

        // Admin cannot touch Owner accounts or promote to Owner.
        if ($user->isOwner() || $newRole === 'owner') {
            abort(403, 'Hanya akun Owner yang dapat mengubah atau menetapkan role Owner.');
        }

        if (! Schema::hasTable('role_change_requests')) {
            return back()->withErrors(['role' => 'Tabel role_change_requests belum dimigrasi. Klik Run Pending Migrations terlebih dahulu.']);
        }

        // Admin role changes (promote member -> admin OR demote admin -> member) require Owner ACC confirmation.
        $roleReq = RoleChangeRequest::create([
            'requester_id' => $actor->id,
            'target_user_id' => $user->id,
            'from_role' => $user->role,
            'to_role' => $newRole,
            'reason' => trim((string) ($validated['reason'] ?? '')) ?: "Pengajuan oleh Admin {$actor->name}",
            'status' => 'pending',
        ]);

        $this->auditLogService->record(
            action: 'admin.role_change_requested',
            user: $actor,
            auditable: $user,
            context: [
                'request_id' => $roleReq->id,
                'target_user_id' => $user->id,
                'target_email' => $user->email,
                'from_role' => $user->role,
                'to_role' => $newRole,
            ],
            request: $request,
        );

        // Notify all active Owners so they can review & ACC.
        $owners = User::query()->where('role', 'owner')->where('is_active', true)->get();
        foreach ($owners as $owner) {
            $ownerWs = $owner->ownedWorkspaces()->first() ?? $owner->workspaces()->first();
            if ($ownerWs) {
                $this->notificationDispatcher->send(
                    workspace: $ownerWs,
                    user: $owner,
                    title: 'Konfirmasi Perubahan Role (Perlu ACC Owner)',
                    body: "Admin {$actor->name} mengajukan perubahan role {$user->name} ({$user->email}): {$user->role} -> {$newRole}.",
                    severity: 'urgent',
                    actionUrl: route('admin.index'),
                );
            }
        }

        return redirect()
            ->route('admin.index')
            ->with('status', "Permintaan ubah role {$user->name} ({$user->role} -> {$newRole}) masuk ke log persetujuan Owner (menunggu ACC Owner).");
    }

    public function approveRoleRequest(Request $request, RoleChangeRequest $roleRequest): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->isOwner(), 403, 'Hanya Owner yang berhak menyetujui (ACC) perubahan role.');

        if ($roleRequest->status !== 'pending') {
            return back()->withErrors(['role' => 'Permintaan ini sudah diproses sebelumnya.']);
        }

        $target = $roleRequest->targetUser;
        if (! $target) {
            return back()->withErrors(['role' => 'User target tidak ditemukan.']);
        }

        $oldRole = $target->role;
        $target->update(['role' => $roleRequest->to_role]);

        $roleRequest->update([
            'status' => 'approved',
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'review_note' => 'Disetujui (ACC) oleh Owner',
        ]);

        $this->auditLogService->record(
            action: 'owner.role_change_approved',
            user: $actor,
            auditable: $target,
            context: [
                'request_id' => $roleRequest->id,
                'requester_id' => $roleRequest->requester_id,
                'old_role' => $oldRole,
                'new_role' => $roleRequest->to_role,
            ],
            request: $request,
        );

        return redirect()
            ->route('admin.index')
            ->with('status', "ACC berhasil: Role {$target->name} resmi diubah dari {$oldRole} ke {$roleRequest->to_role}.");
    }

    public function rejectRoleRequest(Request $request, RoleChangeRequest $roleRequest): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->isOwner(), 403, 'Hanya Owner yang berhak menolak perubahan role.');

        if ($roleRequest->status !== 'pending') {
            return back()->withErrors(['role' => 'Permintaan ini sudah diproses sebelumnya.']);
        }

        $roleRequest->update([
            'status' => 'rejected',
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'review_note' => 'Ditolak oleh Owner',
        ]);

        $this->auditLogService->record(
            action: 'owner.role_change_rejected',
            user: $actor,
            auditable: $roleRequest->targetUser,
            context: [
                'request_id' => $roleRequest->id,
                'from_role' => $roleRequest->from_role,
                'to_role' => $roleRequest->to_role,
            ],
            request: $request,
        );

        return redirect()
            ->route('admin.index')
            ->with('status', "Pengajuan perubahan role #{$roleRequest->id} ditolak oleh Owner.");
    }

    public function toggleUserActive(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();

        if ($user->id === $actor->id) {
            return back()->withErrors(['user' => 'You cannot deactivate your own account.']);
        }

        if (! $actor->isOwner() && ($user->isOwner() || $user->isAdmin())) {
            abort(403, 'Hanya Owner yang dapat menonaktifkan akun Admin atau Owner.');
        }

        $user->update(['is_active' => ! $user->is_active]);

        $this->auditLogService->record(
            action: 'admin.user_status_toggled',
            user: $actor,
            auditable: $user,
            context: [
                'target_user_id' => $user->id,
                'is_active' => $user->is_active,
            ],
            request: $request,
        );

        return redirect()
            ->route('admin.index')
            ->with('status', $user->name.' is now '.($user->is_active ? 'active' : 'deactivated').'.');
    }

    public function updateSystemWhatsAppGateway(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'driver' => ['nullable', 'in:waha,evolution,fonnte,wablas,cloud_api,webhook'],
            'gateway_url' => ['nullable', 'url', 'max:350'],
            'session_name' => ['nullable', 'string', 'max:80'],
            'bearer_token' => ['nullable', 'string', 'max:300'],
            'enabled' => ['nullable', 'boolean'],
        ]);

        $this->platformControl->updateSystemWhatsAppGateway(
            gatewayUrl: trim((string) ($validated['gateway_url'] ?? '')),
            bearerToken: trim((string) ($validated['bearer_token'] ?? '')),
            enabled: $request->boolean('enabled'),
            actor: $request->user(),
            driver: (string) ($validated['driver'] ?? 'waha'),
            sessionName: trim((string) ($validated['session_name'] ?? 'auto')) ?: 'auto',
        );

        $this->auditLogService->record(
            action: 'admin.system_whatsapp_gateway_updated',
            user: $request->user(),
            context: ['enabled' => $request->boolean('enabled')],
            request: $request,
        );

        return redirect()
            ->route('admin.index')
            ->with('status', 'System WhatsApp Gateway settings saved.');
    }

    public function startLocalWhatsAppGateway(): RedirectResponse
    {
        $res = $this->whatsApp->startLocalGateway();

        if (! $res['ok']) {
            return redirect()->route('admin.index')->withErrors(['whatsapp_gateway' => $res['message']]);
        }

        return redirect()->route('admin.index')->with('status', $res['message']);
    }

    public function updateBillingContact(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'whatsapp' => ['required', 'string', 'max:40'],
            'email' => ['required', 'email', 'max:180'],
            'price_label' => ['required', 'string', 'max:120'],
            'note' => ['required', 'string', 'max:500'],
        ]);

        $this->platformControl->updateBillingContact(
            whatsapp: $validated['whatsapp'],
            email: $validated['email'],
            priceLabel: $validated['price_label'],
            note: $validated['note'],
            actor: $request->user(),
        );

        return redirect()
            ->route('admin.index')
            ->with('status', 'Workspace billing & contact admin info updated.');
    }

    public function updateWorkspaceLimit(Request $request, User $user): RedirectResponse
    {
        if (! Schema::hasColumn('users', 'workspace_limit')) {
            return back()->withErrors(['workspace_limit' => 'Kolom workspace_limit belum dimigrasi. Klik Run Pending Migrations terlebih dahulu.']);
        }

        $validated = $request->validate([
            'workspace_limit' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $oldLimit = (int) ($user->workspace_limit ?? 2);
        $newLimit = (int) $validated['workspace_limit'];

        $user->update(['workspace_limit' => $newLimit]);

        $this->auditLogService->record(
            action: 'admin.user_workspace_limit_updated',
            user: $request->user(),
            auditable: $user,
            context: [
                'target_user_id' => $user->id,
                'old_limit' => $oldLimit,
                'new_limit' => $newLimit,
            ],
            request: $request,
        );

        return redirect()
            ->route('admin.index')
            ->with('status', "Kuota Workspace {$user->name} dinaikkan/diubah dari {$oldLimit} menjadi {$newLimit}.");
    }

    public function runMigrations(Request $request): RedirectResponse
    {
        $actor = $request->user();

        try {
            Artisan::call('migrate', ['--force' => true]);
            $output = trim(Artisan::output()) ?: 'Migrations completed.';

            $this->auditLogService->record(
                action: 'admin.migrations_executed',
                user: $actor,
                context: ['output' => mb_substr($output, 0, 500)],
                request: $request,
            );

            return redirect()
                ->route('admin.index')
                ->with('status', 'Database migrations executed: '.$output);
        } catch (Throwable $e) {
            return redirect()
                ->route('admin.index')
                ->withErrors(['migrations' => 'Migration failed: '.$e->getMessage()]);
        }
    }
}

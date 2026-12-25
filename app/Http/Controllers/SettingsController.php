<?php

namespace App\Http\Controllers;

use App\Services\AuditLogService;
use App\Services\DashboardStatsService;
use App\Services\JwtService;
use App\Services\WorkspaceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function __construct(
        private readonly DashboardStatsService $statsService,
        private readonly JwtService $jwtService,
        private readonly WorkspaceService $workspaceService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $houseKeyReady = $this->jwtService->isTableReady();

        $keyTokens = $houseKeyReady
            ? $user->keyTokens()->latest('id')->limit(20)->get()
            : collect();

        $schemaOutdated = ! $houseKeyReady
            || ! Schema::hasColumn('skills', 'source_type')
            || ! Schema::hasColumn('usage_ledgers', 'key_fingerprint');

        return view('settings.index', [
            'user' => $user,
            'keyTokens' => $keyTokens,
            'houseKeyReady' => $houseKeyReady,
            'schemaOutdated' => $schemaOutdated,
            'system' => $this->statsService->systemStatus(),
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'timezone' => ['required', 'timezone', 'max:64'],
            'password' => ['nullable', 'string', 'confirmed', Password::defaults()],
        ]);

        $updates = [
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'timezone' => $validated['timezone'],
        ];

        if (! empty($validated['password'])) {
            $updates['password'] = $validated['password'];
        }

        $user->update($updates);

        $this->auditLogService->record(
            action: 'profile.updated',
            user: $user,
            workspace: $this->workspaceService->currentWorkspace($user),
            auditable: $user,
            context: [
                'name' => $user->name,
                'email' => $user->email,
                'timezone' => $user->timezone,
                'password_changed' => ! empty($validated['password']),
            ],
            request: $request,
        );

        return redirect()
            ->route('settings.index')
            ->with('status', 'Profile account updated successfully.');
    }
}

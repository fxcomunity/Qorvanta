<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\UserKeyToken;
use App\Services\AuditLogService;
use App\Services\JwtService;
use App\Services\WorkspaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class JwtAuthController extends Controller
{
    public function __construct(
        private readonly JwtService $jwtService,
        private readonly WorkspaceService $workspaceService,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * Authenticate an incoming client House Key JWT and establish a Laravel session.
     */
    public function authenticate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'jwt' => ['required', 'string', 'min:20', 'max:4096'],
        ]);

        $verified = $this->jwtService->verify($validated['jwt']);

        if ($verified === null) {
            $this->auditLogService->record(
                action: 'auth.jwt_login_failed',
                request: $request,
            );

            return response()->json([
                'authenticated' => false,
                'message' => 'House Key JWT is invalid, expired, or revoked.',
            ], 401);
        }

        $user = $verified['user'];
        $tokenRecord = $verified['token'];

        if (! $user->is_active) {
            $this->auditLogService->record(
                action: 'auth.jwt_login_blocked_inactive',
                user: $user,
                auditable: $tokenRecord,
                request: $request,
            );

            return response()->json([
                'authenticated' => false,
                'message' => 'This account has been suspended.',
            ], 403);
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        $workspace = $this->workspaceService->currentWorkspace($user);

        $this->auditLogService->record(
            action: 'auth.jwt_auto_login',
            user: $user,
            workspace: $workspace,
            auditable: $tokenRecord,
            context: ['jti' => $tokenRecord->jti, 'key_name' => $tokenRecord->name],
            request: $request,
        );

        return response()->json([
            'authenticated' => true,
            'redirect' => route('dashboard'),
        ]);
    }

    /**
     * Issue a new House Key JWT for the authenticated user.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'ttl_days' => ['nullable', 'integer', 'min:1', 'max:90'],
        ]);

        $user = $request->user();
        $workspace = $this->workspaceService->currentWorkspace($user);

        $issued = $this->jwtService->issueForUser(
            user: $user,
            name: $validated['name'],
            ttlDays: (int) ($validated['ttl_days'] ?? 30),
            request: $request,
        );

        if ($issued['jwt'] === null || $issued['record'] === null) {
            return redirect()
                ->route('settings.index')
                ->withErrors(['house_key' => 'Tabel user_key_tokens belum dimigrasi. Jalankan php artisan migrate --force terlebih dahulu.']);
        }

        $this->auditLogService->record(
            action: 'auth.house_key_issued',
            user: $user,
            workspace: $workspace,
            auditable: $issued['record'],
            context: ['jti' => $issued['record']->jti, 'name' => $issued['record']->name],
            request: $request,
        );

        return redirect()
            ->route('settings.index')
            ->with('hermes_issued_jwt', $issued['jwt'])
            ->with('status', "House Key \"{$issued['record']->name}\" issued and synced to this browser.");
    }

    /**
     * Revoke an existing House Key JWT.
     */
    public function destroy(Request $request, UserKeyToken $token): RedirectResponse
    {
        abort_unless($token->user_id === $request->user()->id, 403);

        $this->jwtService->revoke($token);

        $this->auditLogService->record(
            action: 'auth.house_key_revoked',
            user: $request->user(),
            workspace: $this->workspaceService->currentWorkspace($request->user()),
            auditable: $token,
            context: ['jti' => $token->jti, 'name' => $token->name],
            request: $request,
        );

        return redirect()
            ->route('settings.index')
            ->with('status', "House Key \"{$token->name}\" has been revoked.");
    }
}

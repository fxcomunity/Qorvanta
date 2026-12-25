<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\AuditLogService;
use App\Services\JwtService;
use App\Services\WorkspaceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function __construct(
        private readonly WorkspaceService $workspaceService,
        private readonly AuditLogService $auditLogService,
        private readonly JwtService $jwtService,
    ) {}

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $credentials = $request->only('email', 'password');
        $remember = $request->boolean('remember');

        if (! Auth::attempt($credentials, $remember)) {
            $this->auditLogService->record(
                action: 'auth.login_failed',
                context: ['email' => strtolower((string) $request->input('email'))],
                request: $request,
            );

            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => __('auth.failed')]);
        }

        $user = $request->user();

        if (! $user->is_active) {
            Auth::logout();

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'This account has been deactivated.']);
        }

        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        $workspace = $this->workspaceService->currentWorkspace($user);
        $issued = $this->jwtService->issueForUser($user, 'Browser Auto-Login Key', 30, $request);

        $this->auditLogService->record(
            action: 'auth.login',
            user: $user,
            workspace: $workspace,
            request: $request,
        );

        return redirect()
            ->intended(route('dashboard'))
            ->with('hermes_issued_jwt', $issued['jwt']);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $workspace = $user ? $this->workspaceService->currentWorkspace($user) : null;

        $this->auditLogService->record(
            action: 'auth.logout',
            user: $user,
            workspace: $workspace,
            request: $request,
        );

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('hermes_manual_logout', true);
    }
}

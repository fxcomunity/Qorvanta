<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\JwtService;
use App\Services\WorkspaceService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function __construct(
        private readonly WorkspaceService $workspaceService,
        private readonly AuditLogService $auditLogService,
        private readonly JwtService $jwtService,
    ) {}

    public function create(): View
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        [$user, $workspace] = DB::transaction(function () use ($validated): array {
            $user = User::create([
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'password' => $validated['password'],
                'role' => 'owner',
                'is_active' => true,
                'last_login_at' => now(),
            ]);

            $workspaceName = ! empty($validated['workspace_name'])
                ? trim($validated['workspace_name'])
                : "{$user->name}'s Workspace";

            $workspace = $this->workspaceService->createWorkspace($user, [
                'name' => $workspaceName,
                'description' => 'Personal AI Agent workspace.',
            ], isPersonal: true);

            return [$user, $workspace];
        });

        event(new Registered($user));

        Auth::login($user);
        $request->session()->regenerate();
        session([WorkspaceService::SESSION_KEY => $workspace->id]);

        $issued = $this->jwtService->issueForUser($user, 'Browser Auto-Login Key', 30, $request);

        $this->auditLogService->record(
            action: 'auth.registered',
            user: $user,
            workspace: $workspace,
            auditable: $user,
            request: $request,
        );

        return redirect()
            ->route('dashboard')
            ->with('hermes_issued_jwt', $issued['jwt']);
    }
}

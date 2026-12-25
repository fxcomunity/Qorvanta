<?php

namespace App\Http\Middleware;

use App\Services\WorkspaceService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the active workspace for authenticated requests and shares it with views.
 */
class EnsureActiveWorkspace
{
    public function __construct(
        private readonly WorkspaceService $workspaceService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null) {
            $activeWorkspace = $this->workspaceService->currentWorkspace($user);
            $userWorkspaces = $user->workspaces()
                ->where('workspaces.is_active', true)
                ->orderByDesc('workspaces.is_personal')
                ->orderBy('workspaces.name')
                ->get();

            $request->attributes->set('workspace', $activeWorkspace);

            View::share('activeWorkspace', $activeWorkspace);
            View::share('userWorkspaces', $userWorkspaces);
        }

        return $next($request);
    }
}

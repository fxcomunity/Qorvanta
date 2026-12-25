<?php

namespace App\Http\Controllers;

use App\Http\Requests\Workspace\StoreWorkspaceRequest;
use App\Http\Requests\Workspace\UpdateWorkspaceRequest;
use App\Models\Workspace;
use App\Services\WorkspaceService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WorkspaceController extends Controller
{
    public function __construct(
        private readonly WorkspaceService $workspaceService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $workspaces = $user->workspaces()
            ->withCount(['conversations', 'agentRuns', 'memories', 'skills'])
            ->orderByDesc('is_personal')
            ->orderBy('name')
            ->get();

        return view('workspaces.index', [
            'workspaces' => $workspaces,
        ]);
    }

    public function store(StoreWorkspaceRequest $request): RedirectResponse
    {
        $workspace = $this->workspaceService->createWorkspace(
            $request->user(),
            $request->validated(),
        );

        $this->workspaceService->switchWorkspace($request->user(), $workspace);

        return redirect()
            ->route('workspaces.index')
            ->with('status', "Workspace \"{$workspace->name}\" created and activated.");
    }

    public function switch(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('view', $workspace);

        $this->workspaceService->switchWorkspace($request->user(), $workspace);

        return redirect()
            ->back()
            ->with('status', "Switched to workspace \"{$workspace->name}\".");
    }

    public function update(UpdateWorkspaceRequest $request, Workspace $workspace): RedirectResponse
    {
        $updated = $this->workspaceService->updateWorkspace(
            $workspace,
            $request->user(),
            $request->validated(),
        );

        return redirect()
            ->route('workspaces.index')
            ->with('status', "Workspace \"{$updated->name}\" updated.");
    }

    public function destroy(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('delete', $workspace);

        try {
            $name = $workspace->name;
            $this->workspaceService->deleteWorkspace($workspace, $request->user());

            return redirect()
                ->route('workspaces.index')
                ->with('status', "Workspace \"{$name}\" deleted.");
        } catch (DomainException $e) {
            return redirect()
                ->route('workspaces.index')
                ->withErrors(['workspace' => $e->getMessage()]);
        }
    }
}

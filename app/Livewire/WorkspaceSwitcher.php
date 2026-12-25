<?php

namespace App\Livewire;

use App\Models\Workspace;
use App\Services\WorkspaceService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class WorkspaceSwitcher extends Component
{
    public int $activeWorkspaceId;

    public function mount(WorkspaceService $workspaceService): void
    {
        $user = Auth::user();
        $this->activeWorkspaceId = $workspaceService->currentWorkspace($user)->id;
    }

    public function switchTo(int $workspaceId, WorkspaceService $workspaceService): void
    {
        $user = Auth::user();
        $workspace = Workspace::query()->findOrFail($workspaceId);

        abort_unless($user->can('view', $workspace), 403);

        $workspaceService->switchWorkspace($user, $workspace);
        $this->activeWorkspaceId = $workspace->id;

        $this->redirect(request()->header('Referer', route('dashboard')), navigate: false);
    }

    public function render(): View
    {
        $user = Auth::user();
        $workspaces = $user->workspaces()
            ->where('workspaces.is_active', true)
            ->orderByDesc('workspaces.is_personal')
            ->orderBy('workspaces.name')
            ->get();

        return view('livewire.workspace-switcher', [
            'workspaces' => $workspaces,
            'current' => $workspaces->firstWhere('id', $this->activeWorkspaceId) ?? $workspaces->first(),
        ]);
    }
}

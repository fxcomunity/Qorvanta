<?php

namespace App\Services;

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Manages user workspaces, active workspace session state, and isolation rules.
 */
class WorkspaceService
{
    public const SESSION_KEY = 'active_workspace_id';

    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * Create a new workspace owned by the given user.
     *
     * @param  array{name: string, description?: ?string, settings?: ?array<string, mixed>}  $attributes
     */
    public function createWorkspace(User $user, array $attributes, bool $isPersonal = false): Workspace
    {
        return DB::transaction(function () use ($user, $attributes, $isPersonal): Workspace {
            $name = trim($attributes['name']);
            $slug = $this->generateUniqueSlug($name);

            $workspace = Workspace::create([
                'owner_id' => $user->id,
                'name' => $name,
                'slug' => $slug,
                'description' => $attributes['description'] ?? null,
                'settings' => $attributes['settings'] ?? [
                    'default_max_iterations' => config('hermes.agent.max_iterations', 12),
                ],
                'is_personal' => $isPersonal,
                'is_active' => true,
            ]);

            WorkspaceMember::create([
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'role' => 'owner',
            ]);

            $this->auditLogService->record(
                action: 'workspace.created',
                user: $user,
                workspace: $workspace,
                auditable: $workspace,
                context: ['is_personal' => $isPersonal, 'name' => $workspace->name],
            );

            return $workspace;
        });
    }

    /**
     * Resolve or auto-provision the active workspace for the authenticated user.
     */
    public function currentWorkspace(User $user): Workspace
    {
        $sessionWorkspaceId = session(self::SESSION_KEY);

        if ($sessionWorkspaceId) {
            $workspace = $user->workspaces()
                ->where('workspaces.id', $sessionWorkspaceId)
                ->where('workspaces.is_active', true)
                ->first();

            if ($workspace !== null) {
                return $workspace;
            }
        }

        $fallback = $user->workspaces()
            ->where('workspaces.is_active', true)
            ->orderByDesc('workspaces.is_personal')
            ->orderBy('workspaces.id')
            ->first();

        if ($fallback === null) {
            $fallback = $this->createWorkspace($user, [
                'name' => "{$user->name}'s Workspace",
                'description' => 'Default personal workspace.',
            ], isPersonal: true);
        }

        session([self::SESSION_KEY => $fallback->id]);

        return $fallback;
    }

    /**
     * Switch the user's active session workspace.
     */
    public function switchWorkspace(User $user, Workspace $workspace): Workspace
    {
        if (! $this->userBelongsToWorkspace($user, $workspace)) {
            throw new DomainException('You do not have access to this workspace.');
        }

        session([self::SESSION_KEY => $workspace->id]);

        $this->auditLogService->record(
            action: 'workspace.switched',
            user: $user,
            workspace: $workspace,
            auditable: $workspace,
        );

        return $workspace;
    }

    /**
     * Update workspace metadata.
     *
     * @param  array{name: string, description?: ?string}  $attributes
     */
    public function updateWorkspace(Workspace $workspace, User $actor, array $attributes): Workspace
    {
        $workspace->update([
            'name' => trim($attributes['name']),
            'description' => $attributes['description'] ?? null,
        ]);

        $this->auditLogService->record(
            action: 'workspace.updated',
            user: $actor,
            workspace: $workspace,
            auditable: $workspace,
            context: ['name' => $workspace->name],
        );

        return $workspace->fresh();
    }

    /**
     * Delete a non-personal workspace.
     */
    public function deleteWorkspace(Workspace $workspace, User $actor): void
    {
        if ($workspace->is_personal) {
            throw new DomainException('Your personal workspace cannot be deleted.');
        }

        $workspaceId = $workspace->id;
        $workspaceName = $workspace->name;

        DB::transaction(function () use ($workspace, $actor, $workspaceId, $workspaceName): void {
            $workspace->delete();

            if ((int) session(self::SESSION_KEY) === $workspaceId) {
                session()->forget(self::SESSION_KEY);
                $this->currentWorkspace($actor);
            }

            $this->auditLogService->record(
                action: 'workspace.deleted',
                user: $actor,
                workspace: null,
                context: ['deleted_workspace_id' => $workspaceId, 'name' => $workspaceName],
            );
        });
    }

    /**
     * Check whether the user is an owner or member of the given workspace.
     */
    public function userBelongsToWorkspace(User $user, Workspace $workspace): bool
    {
        return $workspace->owner_id === $user->id
            || $workspace->memberships()->where('user_id', $user->id)->exists();
    }

    private function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'workspace';
        $slug = $base;
        $counter = 1;

        while (Workspace::withTrashed()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}

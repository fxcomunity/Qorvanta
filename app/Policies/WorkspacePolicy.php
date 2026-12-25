<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Workspace;

/**
 * Enforces strict workspace ownership and membership isolation.
 */
class WorkspacePolicy
{
    public function view(User $user, Workspace $workspace): bool
    {
        return $workspace->owner_id === $user->id
            || $workspace->memberships()->where('user_id', $user->id)->exists();
    }

    public function update(User $user, Workspace $workspace): bool
    {
        if ($workspace->owner_id === $user->id) {
            return true;
        }

        return $workspace->memberships()
            ->where('user_id', $user->id)
            ->whereIn('role', ['owner', 'admin'])
            ->exists();
    }

    public function delete(User $user, Workspace $workspace): bool
    {
        return $workspace->owner_id === $user->id && ! $workspace->is_personal;
    }
}

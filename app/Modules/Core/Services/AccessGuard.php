<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\User;
use App\Modules\Core\Permissions\DefaultRoles;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Règles anti-escalade de privilèges et protection du grade manager.
 */
class AccessGuard
{
    /**
     * Un non-manager ne peut attribuer que des grades dont il possède lui-même tous les droits,
     * et jamais le grade manager.
     *
     * @param  Collection<int, Role>  $roles
     */
    public function assertCanGrantRoles(User $actor, Collection $roles): void
    {
        if ($actor->isManager()) {
            return;
        }

        $own = $actor->getAllPermissions()->pluck('name');

        foreach ($roles as $role) {
            if ($role->isManager() || $role->permissions->pluck('name')->diff($own)->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'roles' => "Vous ne pouvez pas attribuer le grade « {$role->label} » : il contient des droits que vous n'avez pas.",
                ]);
            }
        }
    }

    /**
     * @param  list<string>  $permissions
     */
    public function assertCanGrantPermissions(User $actor, array $permissions): void
    {
        if ($actor->isManager()) {
            return;
        }

        $missing = collect($permissions)->diff($actor->getAllPermissions()->pluck('name'));

        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages([
                'permissions' => 'Vous ne pouvez pas accorder des droits que vous ne possédez pas : '.$missing->implode(', '),
            ]);
        }
    }

    /**
     * Une organisation doit toujours garder au moins un manager actif.
     */
    public function assertNotLastManager(User $user, string $message): void
    {
        if (! $user->isManager()) {
            return;
        }

        $otherManagers = User::query()
            ->where('is_active', true)
            ->whereKeyNot($user->id)
            ->role(DefaultRoles::MANAGER)
            ->count();

        if ($otherManagers === 0) {
            throw ValidationException::withMessages(['roles' => $message]);
        }
    }
}

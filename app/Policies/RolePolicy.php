<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Shared\Enums\Permissao;
use Spatie\Permission\Models\Role;

final class RolePolicy
{
    public function viewAny(User $utilizador): bool
    {
        return $utilizador->hasPermissionTo(Permissao::RolesVer);
    }

    public function view(User $utilizador, Role $role): bool
    {
        return $utilizador->hasPermissionTo(Permissao::RolesVer);
    }

    public function create(User $utilizador): bool
    {
        return $utilizador->hasPermissionTo(Permissao::RolesCriar);
    }

    public function update(User $utilizador, Role $role): bool
    {
        return $utilizador->hasPermissionTo(Permissao::RolesAtualizar);
    }

    public function delete(User $utilizador, Role $role): bool
    {
        return $utilizador->hasPermissionTo(Permissao::RolesEliminar);
    }
}

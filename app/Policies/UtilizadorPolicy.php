<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Shared\Enums\Permissao;

final class UtilizadorPolicy
{
    public function atribuirRole(User $utilizador, User $alvo): bool
    {
        return $utilizador->hasPermissionTo(Permissao::UtilizadoresAtribuirRole);
    }

    public function viewAny(User $utilizador): bool
    {
        return $utilizador->hasPermissionTo(Permissao::UtilizadoresVer);
    }

    public function view(User $utilizador, User $alvo): bool
    {
        return $utilizador->hasPermissionTo(Permissao::UtilizadoresVer)
            || $utilizador->id === $alvo->id;
    }

    public function create(User $utilizador): bool
    {
        return $utilizador->hasPermissionTo(Permissao::UtilizadoresCriar);
    }

    public function update(User $utilizador, User $alvo): bool
    {
        return $utilizador->hasPermissionTo(Permissao::UtilizadoresAtualizar);
    }

    public function delete(User $utilizador, User $alvo): bool
    {
        return $utilizador->hasPermissionTo(Permissao::UtilizadoresEliminar);
    }

    public function restore(User $utilizador, User $alvo): bool
    {
        return $utilizador->hasPermissionTo(Permissao::UtilizadoresEliminar);
    }

    public function anonimizar(User $utilizador, User $alvo): bool
    {
        return $utilizador->hasPermissionTo(Permissao::UtilizadoresAnonimizar);
    }
}

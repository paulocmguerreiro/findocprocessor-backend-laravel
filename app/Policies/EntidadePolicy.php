<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Entidade;
use App\Models\User;
use App\Shared\Enums\Permissao;

final class EntidadePolicy
{
    public function viewAny(User $utilizador): bool
    {
        return $utilizador->hasPermissionTo(Permissao::EntidadesVer);
    }

    public function view(User $utilizador, Entidade $entidade): bool
    {
        return $utilizador->hasPermissionTo(Permissao::EntidadesVer);
    }

    public function create(User $utilizador): bool
    {
        return $utilizador->hasPermissionTo(Permissao::EntidadesCriar);
    }

    public function update(User $utilizador, Entidade $entidade): bool
    {
        return $utilizador->hasPermissionTo(Permissao::EntidadesAtualizar);
    }

    public function delete(User $utilizador, Entidade $entidade): bool
    {
        return $utilizador->hasPermissionTo(Permissao::EntidadesEliminar);
    }

    public function restore(User $utilizador, Entidade $entidade): bool
    {
        return $utilizador->hasPermissionTo(Permissao::EntidadesEliminar);
    }

    public function agrupar(User $utilizador): bool
    {
        return $utilizador->hasPermissionTo(Permissao::EntidadesAgrupar);
    }
}

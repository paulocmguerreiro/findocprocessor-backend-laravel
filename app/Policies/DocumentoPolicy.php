<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Documento;
use App\Models\User;
use App\Shared\Enums\Permissao;

final class DocumentoPolicy
{
    public function viewAny(User $utilizador): bool
    {
        return $utilizador->hasPermissionTo(Permissao::DocumentosVer);
    }

    public function view(User $utilizador, Documento $documento): bool
    {
        return $utilizador->hasPermissionTo(Permissao::DocumentosVer);
    }

    public function create(User $utilizador): bool
    {
        return $utilizador->hasPermissionTo(Permissao::DocumentosCriar);
    }

    public function update(User $utilizador, Documento $documento): bool
    {
        return $utilizador->hasPermissionTo(Permissao::DocumentosAtualizar);
    }

    public function delete(User $utilizador, Documento $documento): bool
    {
        return $utilizador->hasPermissionTo(Permissao::DocumentosEliminar);
    }
}

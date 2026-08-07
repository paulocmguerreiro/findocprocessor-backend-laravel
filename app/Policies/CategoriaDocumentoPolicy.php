<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CategoriaDocumento;
use App\Models\User;
use App\Shared\Enums\Permissao;

final class CategoriaDocumentoPolicy
{
    public function viewAny(User $utilizador): bool
    {
        return $utilizador->hasPermissionTo(Permissao::CategoriasDocumentoVer);
    }

    public function view(User $utilizador, CategoriaDocumento $categoriaDocumento): bool
    {
        return $utilizador->hasPermissionTo(Permissao::CategoriasDocumentoVer);
    }

    public function create(User $utilizador): bool
    {
        return $utilizador->hasPermissionTo(Permissao::CategoriasDocumentoCriar);
    }

    public function update(User $utilizador, CategoriaDocumento $categoriaDocumento): bool
    {
        return $utilizador->hasPermissionTo(Permissao::CategoriasDocumentoAtualizar);
    }

    public function delete(User $utilizador, CategoriaDocumento $categoriaDocumento): bool
    {
        return $utilizador->hasPermissionTo(Permissao::CategoriasDocumentoEliminar);
    }

    public function restore(User $utilizador, CategoriaDocumento $categoriaDocumento): bool
    {
        return $utilizador->hasPermissionTo(Permissao::CategoriasDocumentoEliminar);
    }
}

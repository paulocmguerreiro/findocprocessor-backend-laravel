<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TipoDocumento;
use App\Models\User;
use App\Shared\Enums\Permissao;

final class TipoDocumentoPolicy
{
    public function viewAny(User $utilizador): bool
    {
        return $utilizador->hasPermissionTo(Permissao::TiposDocumentoVer);
    }

    public function view(User $utilizador, TipoDocumento $tipoDocumento): bool
    {
        return $utilizador->hasPermissionTo(Permissao::TiposDocumentoVer);
    }

    public function create(User $utilizador): bool
    {
        return $utilizador->hasPermissionTo(Permissao::TiposDocumentoCriar);
    }

    public function update(User $utilizador, TipoDocumento $tipoDocumento): bool
    {
        return $utilizador->hasPermissionTo(Permissao::TiposDocumentoAtualizar);
    }

    public function delete(User $utilizador, TipoDocumento $tipoDocumento): bool
    {
        return $utilizador->hasPermissionTo(Permissao::TiposDocumentoEliminar);
    }
}

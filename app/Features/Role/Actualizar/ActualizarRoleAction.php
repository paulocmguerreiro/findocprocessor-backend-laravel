<?php

declare(strict_types=1);

namespace App\Features\Role\Actualizar;

use App\Shared\Enums\Permissao;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

final class ActualizarRoleAction
{
    /**
     * @throws AuthorizationException
     * @throws \Throwable
     */
    public function handle(Role $role, ActualizarRoleDto $dados): Role
    {
        Gate::authorize('update', $role);

        return DB::transaction(function () use ($role, $dados): Role {
            if ($dados->nome !== null) {
                $role->name = $dados->nome;
                $role->save();
            }

            // `from()` e não `tryFrom()`: um slug fora do catálogo é um defeito e tem de
            // falhar alto, em vez de ser sincronizado em silêncio como permissão inexistente.
            $role->syncPermissions(array_map(Permissao::from(...), $dados->permissoes));

            return $role->load('permissions');
        });
    }
}

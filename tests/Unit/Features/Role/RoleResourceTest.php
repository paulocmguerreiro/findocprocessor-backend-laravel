<?php

declare(strict_types=1);

use App\Features\Role\RoleResource;
use App\Shared\Enums\Permissao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

pest()->use(RefreshDatabase::class);

it('devolve as permissões como cases do enum, ordenadas pelo slug', function (): void {
    $role = Role::create(['name' => 'gestor', 'guard_name' => 'web']);
    $role->syncPermissions([Permissao::RolesVer, Permissao::EntidadesCriar]);

    $resultado = new RoleResource($role->load('permissions'))->toArray(request());

    expect($resultado['permissoes'])->toBe([Permissao::EntidadesCriar, Permissao::RolesVer]);
});

it('mantém o nome do papel como string — o conjunto é aberto, não um catálogo', function (): void {
    $role = Role::create(['name' => 'gestor', 'guard_name' => 'web']);

    $resultado = new RoleResource($role->load('permissions'))->toArray(request());

    expect($resultado['nome'])->toBe('gestor');
});

/**
 * RN-02: `from()` e não `tryFrom()`. Uma permissão em base de dados fora do catálogo
 * é um defeito — filtrá-la em silêncio esconderia exatamente a divergência que o enum
 * existe para impedir.
 */
it('falha alto perante uma permissão em base de dados fora do catálogo', function (): void {
    $role = Role::create(['name' => 'gestor', 'guard_name' => 'web']);
    Permission::create(['name' => 'inventada.ver', 'guard_name' => 'web']);
    $role->syncPermissions(['inventada.ver']);

    expect(fn (): array => new RoleResource($role->load('permissions'))->toArray(request()))
        ->toThrow(ValueError::class);
});

it('serializa cada case para o seu slug na resposta HTTP', function (): void {
    $role = Role::create(['name' => 'gestor', 'guard_name' => 'web']);
    $role->syncPermissions([Permissao::RolesVer]);

    $corpo = new RoleResource($role->load('permissions'))->response()->getData(true);

    expect($corpo)->toBe(['data' => [
        'id' => $role->id,
        'nome' => 'gestor',
        'permissoes' => ['roles.ver'],
    ]]);
});

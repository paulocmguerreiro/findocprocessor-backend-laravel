<?php

declare(strict_types=1);

use App\Shared\Enums\Permissao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

pest()->use(RefreshDatabase::class);

/**
 * O enum é a fonte única do catálogo, mas nada no código o obriga a coincidir com o
 * que as migrations semeiam: acrescentar um case não cria uma migration, e uma
 * migration nova não acrescenta um case.
 *
 * A comparação corre nos **dois sentidos** de propósito — cada um apanha uma
 * divergência diferente, e acoplar as migrations ao enum só apanharia uma delas.
 */
/**
 * `pluck()->all()` devolve `array<mixed>`; os nomes de permissão são strings.
 *
 * @return list<string>
 */
function permissoesSemeadas(): array
{
    return array_values(array_filter(
        Permission::query()->pluck('name')->all(),
        is_string(...),
    ));
}

/**
 * @return list<string>
 */
function permissoesDoCatalogo(): array
{
    return array_column(Permissao::cases(), 'value');
}

it('não semeia na base de dados nenhuma permissão fora do enum', function (): void {
    expect(array_values(array_diff(permissoesSemeadas(), permissoesDoCatalogo())))->toBeEmpty();
});

it('não deixa nenhum case do enum por semear na base de dados', function (): void {
    expect(array_values(array_diff(permissoesDoCatalogo(), permissoesSemeadas())))->toBeEmpty();
});

it('declara as 27 permissões do sistema', function (): void {
    expect(Permissao::cases())->toHaveCount(27)
        ->and(Permission::query()->count())->toBe(27);
});

it('não repete valores entre cases', function (): void {
    expect(array_unique(permissoesDoCatalogo()))->toHaveSameSize(permissoesDoCatalogo());
});

/**
 * Guarda da grafia AO90 nos slugs. É a única alteração de dados desta issue e a
 * mais fácil de reintroduzir por distração — um `*.actualizar` novo passaria
 * despercebido, porque a coincidência com a BD continuaria a bater.
 */
it('não usa grafia pré-AO90 em nenhum slug', function (): void {
    expect(permissoesDoCatalogo())->each->not->toContain('actualizar');
});

/**
 * O slug é `<recurso>.<ação>` — o formato que as policies verificam e que o
 * `roles.permissoes` do contrato expõe.
 */
it('usa o formato recurso.ação em todos os slugs', function (): void {
    expect(permissoesDoCatalogo())
        ->each->toMatch('/^[a-z]+(-[a-z]+)*\.[a-z]+(-[a-z]+)*$/');
});

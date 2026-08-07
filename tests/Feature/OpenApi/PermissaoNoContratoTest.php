<?php

declare(strict_types=1);

use App\Shared\Enums\Permissao;

/**
 * `Permissao` atravessa a API nos dois sentidos — no pedido (`permissoes.*`) e na
 * resposta (`RoleResource::permissoes`) — e tem de sair nomeada nos dois, para o
 * frontend gerar `PERMISSAO_VALUES` com verificação de exaustividade.
 *
 * Os papéis não: `Role.nome` e `AtribuirRoleRequest::role` mantêm-se `string`,
 * porque o conjunto é aberto e prometer um enum ali seria mentir ao cliente.
 */
it('expõe Permissao como enum nomeado, com todos os cases do catálogo', function (): void {
    $schema = schemasDoContrato()['Permissao'] ?? [];

    expect($schema['type'] ?? null)->toBe('string')
        ->and($schema['enum'] ?? [])->toBe(array_column(Permissao::cases(), 'value'));
});

it('referencia Permissao nos pedidos de papel', function (string $schema): void {
    $permissoes = propriedadeDoSchema($schema, 'permissoes');

    expect($permissoes['type'] ?? null)->toBe('array')
        ->and(normalizarNoDoContrato($permissoes['items'] ?? null)['$ref'] ?? null)
        ->toBe('#/components/schemas/Permissao');
})->with(['PedidoCriarRole', 'PedidoAtualizarRole']);

it('referencia Permissao na resposta do papel', function (): void {
    $permissoes = propriedadeDoSchema('Role', 'permissoes');

    expect($permissoes['type'] ?? null)->toBe('array')
        ->and(normalizarNoDoContrato($permissoes['items'] ?? null)['$ref'] ?? null)
        ->toBe('#/components/schemas/Permissao');
});

it('mantém o nome do papel como string simples no contrato', function (): void {
    expect(propriedadeDoSchema('Role', 'nome'))->toBe(['type' => 'string'])
        ->and(propriedadeDoSchema('PedidoAtribuirRole', 'role'))->toBe(['type' => 'string']);
});

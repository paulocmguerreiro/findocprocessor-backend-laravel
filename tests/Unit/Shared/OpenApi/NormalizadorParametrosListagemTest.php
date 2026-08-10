<?php

declare(strict_types=1);

use App\Shared\OpenApi\NormalizadorParametrosListagem;

/**
 * @return array{name: string, in: string, schema: array<string, string>}
 */
function parametroDeQuery(string $nome, string $tipo = 'string'): array
{
    return ['name' => $nome, 'in' => 'query', 'schema' => ['type' => $tipo]];
}

/**
 * @param  array<string, list<array<array-key, mixed>>>  $parametrosPorCaminho
 * @return array<array-key, mixed>
 */
function normalizarDocumentoDeListagens(array $parametrosPorCaminho): array
{
    $caminhos = [];

    foreach ($parametrosPorCaminho as $caminho => $parametros) {
        $caminhos[$caminho] = ['get' => ['operationId' => $caminho.'.index', 'parameters' => $parametros]];
    }

    return (new NormalizadorParametrosListagem)->normalizarParametros(['paths' => $caminhos]);
}

/**
 * @param  array<array-key, mixed>  $documento
 * @return list<mixed>
 */
function parametrosNormalizados(array $documento, string $caminho): array
{
    $caminhos = comoArrayDoContrato($documento['paths'] ?? null);
    $operacao = comoArrayDoContrato(comoArrayDoContrato($caminhos[$caminho] ?? null)['get'] ?? null);

    return array_values(comoArrayDoContrato($operacao['parameters'] ?? null));
}

/**
 * @param  array<array-key, mixed>  $documento
 * @return array<array-key, mixed>
 */
function parametrosPartilhados(array $documento): array
{
    return comoArrayDoContrato(comoArrayDoContrato($documento['components'] ?? null)['parameters'] ?? null);
}

/**
 * @return array<array-key, mixed>
 */
function comoArrayDoContrato(mixed $no): array
{
    return is_array($no) ? $no : [];
}

it('extrai para components.parameters o que se repete entre listagens', function (): void {
    $documento = normalizarDocumentoDeListagens([
        'documentos' => [parametroDeQuery('per_page', 'integer'), parametroDeQuery('cursor')],
        'entidades' => [parametroDeQuery('per_page', 'integer'), parametroDeQuery('cursor')],
    ]);

    expect(parametrosPartilhados($documento))->toBe([
        'ParametroCursor' => parametroDeQuery('cursor'),
        'ParametroPorPagina' => parametroDeQuery('per_page', 'integer'),
    ]);
});

it('substitui cada ocorrência por referência, sem mexer na ordem dos parâmetros', function (): void {
    $documento = normalizarDocumentoDeListagens([
        'documentos' => [parametroDeQuery('per_page', 'integer'), parametroDeQuery('sort'), parametroDeQuery('cursor')],
        'entidades' => [parametroDeQuery('cursor'), parametroDeQuery('per_page', 'integer')],
    ]);

    expect(parametrosNormalizados($documento, 'documentos'))->toBe([
        ['$ref' => '#/components/parameters/ParametroPorPagina'],
        parametroDeQuery('sort'),
        ['$ref' => '#/components/parameters/ParametroCursor'],
    ])
        ->and(parametrosNormalizados($documento, 'entidades'))->toBe([
            ['$ref' => '#/components/parameters/ParametroCursor'],
            ['$ref' => '#/components/parameters/ParametroPorPagina'],
        ]);
});

/**
 * O contrato é comparado byte a byte: uma secção cuja ordem dependesse da travessia
 * dava diffs de CI que parecem regressão e não são.
 */
it('ordena components.parameters independentemente da ordem em que aparecem', function (): void {
    $documento = normalizarDocumentoDeListagens([
        'documentos' => [parametroDeQuery('cursor'), parametroDeQuery('per_page', 'integer'), parametroDeQuery('direction')],
        'entidades' => [parametroDeQuery('cursor'), parametroDeQuery('per_page', 'integer'), parametroDeQuery('direction')],
    ]);

    expect(array_keys(parametrosPartilhados($documento)))
        ->toBe(['ParametroCursor', 'ParametroDirecao', 'ParametroPorPagina']);
});

/**
 * Promover uma forma que só existe uma vez é indireção sem dedução — e no caso do
 * `estado` seria pior: as listagens com SoftDelete filtram por `FiltroEstadoRegisto`
 * e a de documentos por `EstadoDocumento`, que é outra coisa.
 */
it('deixa inline a forma que aparece uma só vez', function (): void {
    $documento = normalizarDocumentoDeListagens([
        'documentos' => [parametroDeQuery('estado', 'integer'), parametroDeQuery('cursor')],
        'entidades' => [parametroDeQuery('estado'), parametroDeQuery('cursor')],
    ]);

    expect(array_keys(parametrosPartilhados($documento)))->toBe(['ParametroCursor'])
        ->and(parametrosNormalizados($documento, 'documentos')[0])->toBe(parametroDeQuery('estado', 'integer'));
});

it('não toca no documento quando não há nada a promover', function (): void {
    $documento = normalizarDocumentoDeListagens([
        'documentos' => [parametroDeQuery('per_page', 'integer')],
        'entidades' => [parametroDeQuery('sort'), parametroDeQuery('sort', 'integer')],
    ]);

    expect($documento)->not->toHaveKey('components');
});

it('não mexe em parâmetros que não sejam de query', function (): void {
    $parametroDeCaminho = ['name' => 'cursor', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']];

    $documento = normalizarDocumentoDeListagens([
        'documentos' => [$parametroDeCaminho],
        'entidades' => [$parametroDeCaminho],
    ]);

    expect($documento)->not->toHaveKey('components');
});

/**
 * O normalizador percorre um documento tipado como `mixed` e não é o sítio onde se
 * valida a forma do que o gerador produz: o que não reconhecer passa incólume, em vez
 * de ser descartado por não caber no formato esperado.
 */
it('deixa passar intactos os nós que não têm a forma de operação', function (): void {
    $documentoTorto = [
        'paths' => [
            'documentos' => [
                'get' => ['parameters' => [parametroDeQuery('cursor')]],
                'post' => ['operationId' => 'documentos.store'],
                'x-nota' => 'texto solto',
            ],
            'entidades' => ['get' => ['parameters' => [parametroDeQuery('cursor')]]],
            'x-extensao' => 'não é um caminho',
        ],
    ];

    $documento = (new NormalizadorParametrosListagem)->normalizarParametros($documentoTorto);
    $caminhos = comoArrayDoContrato($documento['paths'] ?? null);
    $documentos = comoArrayDoContrato($caminhos['documentos'] ?? null);

    expect($caminhos['x-extensao'])->toBe('não é um caminho')
        ->and($documentos['x-nota'])->toBe('texto solto')
        ->and($documentos['post'])->toBe(['operationId' => 'documentos.store'])
        ->and(parametrosNormalizados($documento, 'documentos'))
        ->toBe([['$ref' => '#/components/parameters/ParametroCursor']]);
});

it('é idempotente — voltar a correr sobre o resultado não muda nada', function (): void {
    $documento = normalizarDocumentoDeListagens([
        'documentos' => [parametroDeQuery('per_page', 'integer'), parametroDeQuery('cursor')],
        'entidades' => [parametroDeQuery('per_page', 'integer'), parametroDeQuery('cursor')],
    ]);

    expect((new NormalizadorParametrosListagem)->normalizarParametros($documento))->toBe($documento);
});

/**
 * Duas formas distintas do mesmo parâmetro, ambas reutilizadas, não cabem num só nome
 * público. Calar isto punha no contrato uma forma em nome da outra.
 */
it('rebenta quando o mesmo parâmetro tem duas formas reutilizadas', function (): void {
    expect(fn (): array => normalizarDocumentoDeListagens([
        'documentos' => [parametroDeQuery('estado', 'integer')],
        'documentos-arquivados' => [parametroDeQuery('estado', 'integer')],
        'entidades' => [parametroDeQuery('estado')],
        'utilizadores' => [parametroDeQuery('estado')],
    ]))->toThrow(InvalidArgumentException::class, '[estado]');
});

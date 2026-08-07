<?php

declare(strict_types=1);

use App\Shared\OpenApi\CatalogoEnvelopesErro;

/**
 * As três `DomainException` do projeto estão declaradas no contrato, por endpoint.
 *
 * O `agrupar-com` é o caso explícito: não tem entrada validável, pelo que o filtro
 * do 422 sobre-declarado lhe apaga a resposta — só a ordem correta dentro do
 * transformer (RN-04) a devolve. É a regressão que motivou este bloco.
 *
 * @return list<string>
 */
function referenciasDo422(string $metodo, string $caminho): array
{
    $operacoes = array_values(array_filter(
        operacoesDoContrato(),
        fn (array $entrada): bool => $entrada['metodo'] === $metodo && $entrada['caminho'] === $caminho,
    ));

    expect($operacoes)->toHaveCount(1, "Operação {$metodo} {$caminho} inexistente no contrato.");

    $resposta = respostasDaOperacao($operacoes[0]['operacao'])['422'] ?? [];

    return referenciasDoSchema(normalizarNoDoContrato(schemasDoCorpo($resposta)['application/json'] ?? null));
}

it('declara o 422 de domínio no agrupar-com, que não tem entrada validável', function (): void {
    expect(referenciasDo422('post', '/entidades/{principal}/agrupar-com/{secundaria}'))
        ->toBe(['ErrorAgrupamentoInvalido']);
});

it('acumula validação e domínio no 422 dos endpoints com entrada validável', function (string $caminho, string $envelopeDominio): void {
    expect(referenciasDo422('post', $caminho))->toBe(['ErrorValidacao', $envelopeDominio]);
})->with([
    'criar documento manual' => ['/documentos', 'ErrorDocumentoDuplicado'],
    'upload de documento' => ['/documentos/upload', 'ErrorDocumentoDuplicado'],
    'reprocessar documento' => ['/documentos/{documento}/reprocessar', 'ErrorTransicaoInvalida'],
]);

it('regista os 8 envelopes de erro em components.schemas', function (): void {
    $envelopes = array_keys(CatalogoEnvelopesErro::schemas());

    expect($envelopes)->toHaveCount(8)
        ->and(array_keys(schemasDoContrato()))->toContain(...$envelopes);
});

it('não declara errors nos envelopes de domínio — o handler de DomainException não o devolve', function (): void {
    $dominio = ['ErrorTransicaoInvalida', 'ErrorDocumentoDuplicado', 'ErrorAgrupamentoInvalido'];

    foreach ($dominio as $nome) {
        expect(schemasDoContrato()[$nome]['properties'] ?? [])->toHaveKeys(['status', 'detail'])
            ->and(schemasDoContrato()[$nome]['properties'] ?? [])->not->toHaveKey('errors')
            ->and(schemasDoContrato()[$nome]['required'] ?? [])->toBe(['status', 'detail']);
    }
});

it('deixa o 422 dos endpoints sem erro de domínio como ErrorValidacao simples', function (): void {
    expect(referenciasDo422('post', '/categorias-documento'))->toBe(['ErrorValidacao']);
});

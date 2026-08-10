<?php

declare(strict_types=1);

use App\Features\Documento\DocumentoResource;
use App\Shared\OpenApi\CatalogoEnvelopesSucesso;
use Dedoc\Scramble\Support\Generator\Combined\AllOf;
use Dedoc\Scramble\Support\Generator\Components;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\Generator\Types\Type as TipoOpenApi;

/**
 * @param  array<array-key, string>  $camposObrigatoriosExtra
 */
function construirVariante(string $nomePublico, array $camposObrigatoriosExtra): AllOf
{
    return (new AllOf)->setItems([
        construirReferenciaDeRecurso($nomePublico),
        (new ObjectType)->setRequired(array_values($camposObrigatoriosExtra)),
    ]);
}

function construirReferenciaDeRecurso(?string $nomePublico, string $classe = DocumentoResource::class): Reference
{
    return new Reference('schemas', $classe, new Components, $nomePublico);
}

it('nomeia o envelope simples a partir do nome público do recurso', function (): void {
    expect(CatalogoEnvelopesSucesso::nomearEnvelopeDoRecurso(construirReferenciaDeRecurso('Documento')))
        ->toBe('EnvelopeDocumento');
});

/**
 * O requisito 1 do contrato obriga a `#[SchemaName]` em todos os Resources, mas o
 * catálogo não depende disso: sem nome público, cai no basename da classe.
 */
it('cai no basename da classe quando a referência não tem nome público', function (): void {
    expect(CatalogoEnvelopesSucesso::nomearEnvelopeDoRecurso(construirReferenciaDeRecurso(null)))
        ->toBe('EnvelopeDocumentoResource');
});

it('nomeia as variantes de eager-load catalogadas', function (string $recurso, array $campos, string $esperado): void {
    expect(CatalogoEnvelopesSucesso::nomearEnvelopeDoRecurso(construirVariante($recurso, $campos)))->toBe($esperado);
})->with([
    'documento com relações' => ['Documento', ['fornecedor', 'cliente', 'categoria'], 'EnvelopeDocumentoComRelacoes'],
    'tipo de documento com categoria' => ['TipoDocumento', ['categoria'], 'EnvelopeTipoDocumentoComRelacoes'],
]);

/**
 * A ordem por que o gerador descobre as relações carregadas não é garantida; a chave
 * do catálogo não pode depender dela, senão a mesma variante ora resolve ora rebenta.
 */
it('não faz depender a variante da ordem dos campos obrigatórios', function (): void {
    expect(CatalogoEnvelopesSucesso::nomearEnvelopeDoRecurso(construirVariante('Documento', ['categoria', 'cliente', 'fornecedor'])))
        ->toBe(CatalogoEnvelopesSucesso::nomearEnvelopeDoRecurso(construirVariante('Documento', ['fornecedor', 'cliente', 'categoria'])));
});

it('junta os campos obrigatórios de todas as sobreposições da variante, sem repetir', function (): void {
    $varianteEmDuasCamadas = (new AllOf)->setItems([
        construirReferenciaDeRecurso('Documento'),
        (new ObjectType)->setRequired(['fornecedor', 'cliente']),
        (new ObjectType)->setRequired(['cliente', 'categoria']),
    ]);

    expect(CatalogoEnvelopesSucesso::nomearEnvelopeDoRecurso($varianteEmDuasCamadas))
        ->toBe('EnvelopeDocumentoComRelacoes');
});

it('ignora sobreposições que não sejam objetos ao recolher os campos obrigatórios', function (): void {
    $varianteComRuido = (new AllOf)->setItems([
        construirReferenciaDeRecurso('TipoDocumento'),
        new StringType,
        (new ObjectType)->setRequired(['categoria']),
    ]);

    expect(CatalogoEnvelopesSucesso::nomearEnvelopeDoRecurso($varianteComRuido))
        ->toBe('EnvelopeTipoDocumentoComRelacoes');
});

/**
 * `ApiResponse::devolverSucesso()` aceita um array além de um Resource. Um envelope
 * cujo conteúdo não tem schema nomeado não é nomeável e fica inline — como estava
 * antes de haver envelopes nomeados.
 */
it('não nomeia envelope quando o conteúdo de data não é um recurso nomeado', function (TipoOpenApi $recurso): void {
    expect(CatalogoEnvelopesSucesso::nomearEnvelopeDoRecurso($recurso))->toBeNull();
})->with([
    'tipo simples' => fn (): TipoOpenApi => new StringType,
    'allOf sem referência à cabeça' => fn (): TipoOpenApi => (new AllOf)->setItems([new StringType, new ObjectType]),
]);

/**
 * O modo de falha a evitar é o silencioso: um nome inventado para uma variante nova
 * colidiria com um envelope existente, e o gerador descarta a segunda forma sem erro.
 * Mais vale parar a geração.
 */
it('rebenta perante uma variante não catalogada, em vez de inventar um nome', function (): void {
    expect(fn (): ?string => CatalogoEnvelopesSucesso::nomearEnvelopeDoRecurso(construirVariante('Entidade', ['empresaMae'])))
        ->toThrow(InvalidArgumentException::class, 'Entidade|empresaMae');
});

<?php

declare(strict_types=1);

use App\Shared\Enums\DirecaoOrdenacao;
use App\Shared\OpenApi\EnvelopeDados;
use App\Shared\OpenApi\EsquematizadorEnvelopeDados;
use Dedoc\Scramble\Infer;
use Dedoc\Scramble\OpenApiContext;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\TypeTransformer;
use Dedoc\Scramble\Support\Type\Generic;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\StringType;
use Dedoc\Scramble\Support\Type\Type;
use Illuminate\Http\JsonResponse;

function construirEsquematizador(): EsquematizadorEnvelopeDados
{
    $documentoOpenApi = OpenApi::make('3.1.0');
    $contexto = new OpenApiContext($documentoOpenApi, Scramble::getGeneratorConfig(Scramble::DEFAULT_API));

    return new EsquematizadorEnvelopeDados(
        app(Infer::class),
        app(TypeTransformer::class, ['context' => $contexto]),
        $documentoOpenApi->components,
    );
}

it('trata o envelope de dados e mais nada', function (Type $tipo, bool $esperado): void {
    expect(construirEsquematizador()->shouldHandle($tipo))->toBe($esperado);
})->with([
    'envelope de dados' => [fn (): Type => EnvelopeDados::envolver(new StringType), true],
    'outro tipo genérico' => [fn (): Type => new Generic(JsonResponse::class, [new StringType]), false],
    'tipo não genérico' => [fn (): Type => new ObjectType(EnvelopeDados::class), false],
    'envelope sem conteúdo' => [fn (): Type => new Generic(EnvelopeDados::class, []), false],
]);

it('produz o objeto { data } com data obrigatório e o recurso por referência', function (): void {
    $schema = construirEsquematizador()->toSchema(EnvelopeDados::envolver(new ObjectType(DirecaoOrdenacao::class)));

    expect($schema->toArray())->toBe([
        'type' => 'object',
        'properties' => ['data' => ['$ref' => '#/components/schemas/DirecaoOrdenacao']],
        'required' => ['data'],
    ]);
});

it('nomeia o envelope a partir do recurso que embrulha', function (): void {
    $referencia = construirEsquematizador()->reference(EnvelopeDados::envolver(new ObjectType(DirecaoOrdenacao::class)));

    expect($referencia?->fullName)->toBe('EnvelopeDirecaoOrdenacao')
        ->and($referencia?->referenceType)->toBe('schemas');
});

/**
 * Sem referência, o gerador serializa o envelope inline em cada resposta — que é o
 * comportamento correto para um conteúdo que não tem schema nomeado a que apontar.
 */
it('não nomeia o envelope quando o conteúdo de data não é um recurso nomeado', function (): void {
    expect(construirEsquematizador()->reference(EnvelopeDados::envolver(new StringType)))->toBeNull();
});

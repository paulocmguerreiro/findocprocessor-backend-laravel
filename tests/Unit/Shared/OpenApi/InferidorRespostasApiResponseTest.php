<?php

declare(strict_types=1);

use App\Features\Documento\DocumentoResource;
use App\Shared\Http\ApiResponse;
use App\Shared\OpenApi\EnvelopeDados;
use App\Shared\OpenApi\InferidorRespostasApiResponse;
use Dedoc\Scramble\Infer\Extensions\Event\StaticMethodCallEvent;
use Dedoc\Scramble\Infer\Scope\GlobalScope;
use Dedoc\Scramble\Infer\UnresolvableArgumentTypeBag;
use Dedoc\Scramble\Support\Type\ArrayType;
use Dedoc\Scramble\Support\Type\Generic;
use Dedoc\Scramble\Support\Type\Literal\LiteralIntegerType;
use Dedoc\Scramble\Support\Type\NullType;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\Type;
use Dedoc\Scramble\Support\Type\UnknownType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @param  array<array-key, Type>  $argumentos
 */
function inferirRetornoDeApiResponse(string $metodo, array $argumentos = []): ?Type
{
    return (new InferidorRespostasApiResponse)->getStaticMethodReturnType(new StaticMethodCallEvent(
        callee: ApiResponse::class,
        name: $metodo,
        scope: new GlobalScope,
        arguments: new UnresolvableArgumentTypeBag($argumentos),
    ));
}

it('só trata as respostas produzidas pelo ApiResponse', function (): void {
    expect((new InferidorRespostasApiResponse)->shouldHandle(ApiResponse::class))->toBeTrue()
        ->and((new InferidorRespostasApiResponse)->shouldHandle(JsonResponse::class))->toBeFalse();
});

it('embrulha o recurso num envelope nomeável, com o código de estado de cada método', function (string $metodo, int $estadoHttp): void {
    $recurso = new ObjectType(DocumentoResource::class);

    expect(inferirRetornoDeApiResponse($metodo, ['recurso' => $recurso]))->toEqual(new Generic(JsonResponse::class, [
        EnvelopeDados::envolver($recurso),
        new LiteralIntegerType($estadoHttp),
        new ArrayType,
    ]));
})->with([
    'sucesso' => ['devolverSucesso', 200],
    'criado' => ['devolverCriado', 201],
]);

/**
 * O envelope existe sempre, mesmo quando o gerador não consegue inferir o que lá vai
 * dentro — nesse caso o conteúdo fica por determinar e a resposta sai inline, em vez
 * de o envelope desaparecer.
 */
it('embrulha um conteúdo por determinar quando não há recurso a inferir', function (): void {
    expect(inferirRetornoDeApiResponse('devolverSucesso'))->toEqual(new Generic(JsonResponse::class, [
        EnvelopeDados::envolver(new UnknownType),
        new LiteralIntegerType(200),
        new ArrayType,
    ]));
});

it('devolve o 204 sem corpo para uma resposta vazia', function (): void {
    expect(inferirRetornoDeApiResponse('devolverVazio'))->toEqual(new Generic(JsonResponse::class, [
        new NullType,
        new LiteralIntegerType(204),
        new ArrayType,
    ]));
});

/**
 * A coleção pagina-se a si própria; o gerador já sabe transformar
 * `AnonymousResourceCollection` no envelope `data`/`links`/`meta`.
 */
it('devolve tal qual o tipo da coleção paginada', function (): void {
    $coleccao = new ObjectType(AnonymousResourceCollection::class);

    expect(inferirRetornoDeApiResponse('devolverPaginado', ['coleccao' => $coleccao]))->toBe($coleccao);
});

/**
 * `devolverColeccao` não tem utilizadores em código. Deixá-la sem caso faz a primeira
 * feature que a use sair com um schema sem tipo — visível — em vez de silenciosamente
 * errado.
 */
it('não infere nada para os métodos sem caso declarado', function (): void {
    expect(inferirRetornoDeApiResponse('devolverColeccao'))->toBeNull();
});

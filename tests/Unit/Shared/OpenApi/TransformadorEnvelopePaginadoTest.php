<?php

declare(strict_types=1);

use App\Shared\OpenApi\CatalogoEnvelopesSucesso;
use App\Shared\OpenApi\TransformadorEnvelopePaginado;
use Dedoc\Scramble\OpenApiContext;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\Components;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Path;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\Generator\Types\Type as TipoOpenApi;

function construirEnvelopePaginado(string $recurso, Components $componentes): ObjectType
{
    $colecaoDeRecursos = new ArrayType;
    $colecaoDeRecursos->items = new Reference('schemas', 'App\Features\X\\'.$recurso.'Resource', $componentes, $recurso);

    return (new ObjectType)
        ->addProperty('data', $colecaoDeRecursos)
        ->addProperty('links', (new ObjectType)->addProperty('next', new StringType)->setRequired(['next']))
        ->addProperty('meta', (new ObjectType)->addProperty('per_page', new StringType)->setRequired(['per_page']))
        ->setRequired(['data', 'links', 'meta']);
}

/**
 * @param  array<string, TipoOpenApi>  $respostasPorCaminho
 */
function transformarDocumentoPaginado(array $respostasPorCaminho): OpenApi
{
    $documentoOpenApi = OpenApi::make('3.1.0');

    foreach ($respostasPorCaminho as $caminho => $tipoDaResposta) {
        $documentoOpenApi->addPath(Path::make($caminho)->addOperation(
            Operation::make('get')->addResponse(
                Response::make(200)->setContent('application/json', Schema::fromType($tipoDaResposta)),
            ),
        ));
    }

    (new TransformadorEnvelopePaginado)->handle(
        $documentoOpenApi,
        new OpenApiContext($documentoOpenApi, Scramble::getGeneratorConfig(Scramble::DEFAULT_API)),
    );

    return $documentoOpenApi;
}

function obterReferenciaDaResposta(OpenApi $documentoOpenApi, string $caminho): ?string
{
    foreach ($documentoOpenApi->paths as $caminhoDoContrato) {
        if ($caminhoDoContrato->path !== $caminho) {
            continue;
        }

        $resposta = $caminhoDoContrato->operations['get']->responses[0] ?? null;
        $schema = $resposta instanceof Response ? ($resposta->content['application/json'] ?? null) : null;
        $corpo = $schema instanceof Schema ? $schema->toArray() : [];
        $referencia = is_array($corpo) ? ($corpo['$ref'] ?? null) : null;

        return is_string($referencia) ? $referencia : null;
    }

    return null;
}

it('promove cada listagem a um envelope paginado com o nome do recurso', function (): void {
    $componentes = new Components;

    $documentoOpenApi = transformarDocumentoPaginado([
        'documentos' => construirEnvelopePaginado('Documento', $componentes),
        'entidades' => construirEnvelopePaginado('Entidade', $componentes),
    ]);

    expect(obterReferenciaDaResposta($documentoOpenApi, 'documentos'))->toBe('#/components/schemas/EnvelopePaginadoDocumento')
        ->and(obterReferenciaDaResposta($documentoOpenApi, 'entidades'))->toBe('#/components/schemas/EnvelopePaginadoEntidade');
});

it('partilha um único LinksPaginacao e MetaPaginacao por todas as listagens', function (): void {
    $componentes = new Components;

    $documentoOpenApi = transformarDocumentoPaginado([
        'documentos' => construirEnvelopePaginado('Documento', $componentes),
        'entidades' => construirEnvelopePaginado('Entidade', $componentes),
    ]);

    $envelope = $documentoOpenApi->components->getSchema('EnvelopePaginadoEntidade')->toArray();

    expect(array_keys($documentoOpenApi->components->schemas))->toBe([
        CatalogoEnvelopesSucesso::LINKS_PAGINACAO,
        CatalogoEnvelopesSucesso::META_PAGINACAO,
        'EnvelopePaginadoDocumento',
        'EnvelopePaginadoEntidade',
    ])
        ->and($envelope['properties']['links'])->toBe(['$ref' => '#/components/schemas/LinksPaginacao'])
        ->and($envelope['properties']['meta'])->toBe(['$ref' => '#/components/schemas/MetaPaginacao'])
        ->and($envelope['required'])->toBe(['data', 'links', 'meta']);
});

/**
 * Duas listagens do mesmo recurso partilham o envelope. Sem esta guarda, a segunda
 * reescrevia o schema da primeira — que é inofensivo enquanto as formas forem iguais,
 * e uma regressão silenciosa no dia em que deixarem de ser.
 */
it('reutiliza o envelope de um recurso já promovido', function (): void {
    $componentes = new Components;

    $documentoOpenApi = transformarDocumentoPaginado([
        'documentos' => construirEnvelopePaginado('Documento', $componentes),
        'documentos-arquivados' => construirEnvelopePaginado('Documento', $componentes),
    ]);

    expect(array_keys($documentoOpenApi->components->schemas))->toBe([
        CatalogoEnvelopesSucesso::LINKS_PAGINACAO,
        CatalogoEnvelopesSucesso::META_PAGINACAO,
        'EnvelopePaginadoDocumento',
    ])
        ->and(obterReferenciaDaResposta($documentoOpenApi, 'documentos-arquivados'))
        ->toBe('#/components/schemas/EnvelopePaginadoDocumento');
});

it('deixa intactas as respostas que não são envelopes paginados', function (TipoOpenApi $tipoDaResposta): void {
    $documentoOpenApi = transformarDocumentoPaginado(['recurso' => $tipoDaResposta]);

    expect($documentoOpenApi->components->schemas)->toBeEmpty()
        ->and(obterReferenciaDaResposta($documentoOpenApi, 'recurso'))->toBeNull();
})->with([
    'tipo simples' => fn (): TipoOpenApi => new StringType,
    'envelope de sucesso simples' => fn (): TipoOpenApi => (new ObjectType)
        ->addProperty('data', new StringType)
        ->setRequired(['data']),
    'objeto com as chaves certas mas formas erradas' => fn (): TipoOpenApi => (new ObjectType)
        ->addProperty('data', new StringType)
        ->addProperty('links', new StringType)
        ->addProperty('meta', new StringType),
    'coleção de algo sem schema nomeado' => fn (): TipoOpenApi => (new ObjectType)
        ->addProperty('data', new ArrayType)
        ->addProperty('links', new ObjectType)
        ->addProperty('meta', new ObjectType),
]);

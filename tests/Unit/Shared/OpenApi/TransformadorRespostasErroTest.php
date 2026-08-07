<?php

declare(strict_types=1);

use App\Shared\OpenApi\TransformadorRespostasErro;
use Dedoc\Scramble\OpenApiContext;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Path;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Response as EstadoHttp;

/**
 * Testa o transformer isoladamente, sobre documentos construídos à mão.
 *
 * As invariantes sobre o documento real estão em `tests/Feature/OpenApi/`; aqui
 * cobrem-se as guardas de idempotência, que a geração normal nunca aciona por
 * partir sempre de um documento sem envelopes nem 429.
 */
function construirDocumentoComOperacao(string $caminho, Operation $operacao): OpenApi
{
    return OpenApi::make('3.1.0')->addPath(Path::make($caminho)->addOperation($operacao));
}

function aplicarTransformador(OpenApi $documentoOpenApi): void
{
    (new TransformadorRespostasErro)->handle(
        $documentoOpenApi,
        new OpenApiContext($documentoOpenApi, Scramble::getGeneratorConfig(Scramble::DEFAULT_API)),
    );
}

it('não substitui um schema de envelope já registado no documento', function (): void {
    $documentoOpenApi = construirDocumentoComOperacao('auth/login', Operation::make('post'));
    $schemaPreexistente = Schema::fromType(new StringType);
    $documentoOpenApi->components->addSchema('ErrorValidacao', $schemaPreexistente);

    aplicarTransformador($documentoOpenApi);

    expect($documentoOpenApi->components->schemas['ErrorValidacao'])->toBe($schemaPreexistente);
});

it('não duplica o 429 numa rota com throttle que já o declara', function (): void {
    $operacao = Operation::make('post')
        ->addResponse(Response::make(EstadoHttp::HTTP_TOO_MANY_REQUESTS)->description('Já declarado.'));

    $documentoOpenApi = construirDocumentoComOperacao('auth/login', $operacao);

    aplicarTransformador($documentoOpenApi);

    $respostas429 = array_filter(
        $operacao->responses ?? [],
        fn (mixed $resposta): bool => $resposta instanceof Response
            && $resposta->code === EstadoHttp::HTTP_TOO_MANY_REQUESTS,
    );

    expect($respostas429)->toHaveCount(1);
});

it('acrescenta o 429 numa rota com throttle que ainda não o declara', function (): void {
    $operacao = Operation::make('post');
    $documentoOpenApi = construirDocumentoComOperacao('auth/login', $operacao);

    aplicarTransformador($documentoOpenApi);

    $respostas429 = array_filter(
        $operacao->responses ?? [],
        fn (mixed $resposta): bool => $resposta instanceof Response
            && $resposta->code === EstadoHttp::HTTP_TOO_MANY_REQUESTS,
    );

    expect($respostas429)->toHaveCount(1);
});

/**
 * Um caminho sem rota Laravel correspondente não tem Controller onde ler atributos
 * nem middleware onde ver `throttle:` — o transformer deixa a operação como está,
 * em vez de rebentar.
 */
it('ignora operações cujo caminho não corresponde a nenhuma rota', function (): void {
    $operacao = Operation::make('post');
    $documentoOpenApi = construirDocumentoComOperacao('caminho/que-nao-existe', $operacao);

    aplicarTransformador($documentoOpenApi);

    expect($operacao->responses)->toBeEmpty();
});

it('remove de components.responses as respostas inferidas das exceções do Laravel', function (): void {
    $documentoOpenApi = construirDocumentoComOperacao('auth/login', Operation::make('post'));
    $documentoOpenApi->components->responses[AuthenticationException::class] = Response::make(EstadoHttp::HTTP_UNAUTHORIZED);

    aplicarTransformador($documentoOpenApi);

    expect($documentoOpenApi->components->responses)->toBeEmpty();
});

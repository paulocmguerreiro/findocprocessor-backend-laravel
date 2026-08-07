<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

use Dedoc\Scramble\Contracts\DocumentTransformer;
use Dedoc\Scramble\Exceptions\OpenApiReferenceTargetNotFoundException;
use Dedoc\Scramble\OpenApiContext;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\RequestBodyObject;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Illuminate\Http\Response as EstadoHttp;
use Illuminate\Support\Facades\Route as RotaFacade;
use Illuminate\Support\Str;

/**
 * Dá corpo às respostas de erro e declara o 429 dos endpoints com throttling.
 *
 * O gerador deduz corretamente *que* erros cada endpoint produz (401, 403, 404, 422),
 * mas não o corpo, porque este nasce no handler de exceções e não numa classe tipada.
 * Este transformer liga cada código ao envelope nomeado do {@see CatalogoEnvelopesErro}.
 */
final class TransformadorRespostasErro implements DocumentTransformer
{
    public function handle(OpenApi $documentoOpenApi, OpenApiContext $contexto): void
    {
        $this->registarSchemas($documentoOpenApi);

        foreach ($documentoOpenApi->paths as $caminho) {
            foreach ($caminho->operations as $operacao) {
                $this->substituirRespostasDeErro($documentoOpenApi, $operacao);
                $this->removerValidacaoImpossivel($operacao);
                $this->acrescentar429SeHouverThrottle($documentoOpenApi, $operacao, $caminho->path);
            }
        }

        $this->removerRespostasInferidasDoLaravel($documentoOpenApi);
    }

    /**
     * As respostas de erro que o gerador regista em `components.responses` ficam órfãs
     * depois da substituição. Além de ruído, são invisíveis ao gerador de tipos do
     * frontend, que só lê `components.schemas`.
     */
    private function removerRespostasInferidasDoLaravel(OpenApi $documentoOpenApi): void
    {
        // As chaves são nomes de classe totalmente qualificados; o documento só mostra o basename.
        foreach (array_keys($documentoOpenApi->components->responses) as $nomeCompleto) {
            if (str_ends_with($nomeCompleto, 'Exception')) {
                $documentoOpenApi->components->removeResponse($nomeCompleto);
            }
        }
    }

    private function registarSchemas(OpenApi $documentoOpenApi): void
    {
        foreach (CatalogoEnvelopesErro::schemas() as $nome => $definicao) {
            if ($documentoOpenApi->components->hasSchema($nome)) {
                continue;
            }

            $tipoEnvelope = (new ObjectType)
                ->addProperty('status', (new IntegerType)->example($definicao['estado']))
                ->addProperty('detail', (new StringType)->example($definicao['detalhe']))
                ->setRequired(['status', 'detail']);

            if ($definicao['comErros']) {
                $tipoEnvelope->addProperty(
                    'errors',
                    (new ObjectType)->additionalProperties(
                        tap(new ArrayType, fn (ArrayType $listaMensagens): StringType => $listaMensagens->items = new StringType),
                    ),
                );
            }

            $documentoOpenApi->components->addSchema(
                $nome,
                Schema::fromType($tipoEnvelope->setDescription($definicao['descricao'])),
            );
        }
    }

    /**
     * O gerador infere os erros a partir das exceções do Laravel e documenta-os com a
     * forma por omissão do framework (`{message, errors}`). Esta aplicação sobrepõe-se a
     * essa forma em `bootstrap/app.php` (`{status, detail}`), pelo que as respostas
     * inferidas são substituídas pelos envelopes reais.
     */
    private function substituirRespostasDeErro(OpenApi $documentoOpenApi, Operation $operacao): void
    {
        $operacao->responses = array_map(
            function (Response|Reference $resposta) use ($documentoOpenApi): Response|Reference {
                $codigo = $this->obterCodigoDaResposta($resposta);

                if ($codigo === null) {
                    return $resposta;
                }

                $nomeSchema = CatalogoEnvelopesErro::POR_ESTADO[$codigo] ?? null;

                if ($nomeSchema === null) {
                    return $resposta;
                }

                return $this->construirRespostaDeErro($documentoOpenApi, $codigo, $nomeSchema);
            },
            $operacao->responses ?? [],
        );
    }

    /**
     * O gerador declara 422 sempre que a ação recebe um FormRequest, mesmo quando o
     * `rules()` é vazio (os pedidos de leitura e eliminação só o usam para autorização).
     * Sem corpo nem parâmetros validados não há validação que possa falhar.
     */
    private function removerValidacaoImpossivel(Operation $operacao): void
    {
        $temEntradaValidavel = $operacao->requestBodyObject instanceof RequestBodyObject
            || collect($operacao->parameters)->contains(
                fn (Parameter|Reference $parametro): bool => $parametro instanceof Parameter && $parametro->in === 'query',
            );

        if ($temEntradaValidavel) {
            return;
        }

        $operacao->responses = array_values(array_filter(
            $operacao->responses ?? [],
            fn (Response|Reference $resposta): bool => $this->obterCodigoDaResposta($resposta) !== EstadoHttp::HTTP_UNPROCESSABLE_ENTITY,
        ));
    }

    private function obterCodigoDaResposta(Response|Reference $resposta): ?int
    {
        if ($resposta instanceof Response) {
            return is_numeric($resposta->code) ? (int) $resposta->code : null;
        }

        try {
            $referenciada = $resposta->resolve();
        } catch (OpenApiReferenceTargetNotFoundException) {
            return null;
        }

        return $referenciada instanceof Response && is_numeric($referenciada->code)
            ? (int) $referenciada->code
            : null;
    }

    private function construirRespostaDeErro(OpenApi $documentoOpenApi, int $codigo, string $nomeSchema): Response
    {
        $definicao = CatalogoEnvelopesErro::schemas()[$nomeSchema];

        return Response::make($codigo)
            ->setDescription($definicao['descricao'])
            ->setContent(
                'application/json',
                Schema::fromType($documentoOpenApi->components->getSchemaReference($nomeSchema)),
            );
    }

    private function acrescentar429SeHouverThrottle(OpenApi $documentoOpenApi, Operation $operacao, string $caminho): void
    {
        if (! $this->estaSobThrottle($operacao, $caminho)) {
            return;
        }

        $jaDeclarado = collect($operacao->responses ?? [])
            ->contains(fn (Response|Reference $resposta): bool => $resposta instanceof Response
                && $resposta->code === EstadoHttp::HTTP_TOO_MANY_REQUESTS);

        if ($jaDeclarado) {
            return;
        }

        $operacao->addResponse(
            Response::make(EstadoHttp::HTTP_TOO_MANY_REQUESTS)
                ->description('Limite de pedidos excedido.')
                ->setContent(
                    'application/json',
                    Schema::fromType($documentoOpenApi->components->getSchemaReference('ErrorDemasiadosPedidos')),
                ),
        );
    }

    private function estaSobThrottle(Operation $operacao, string $caminho): bool
    {
        $uri = 'api/'.ltrim($caminho, '/');

        foreach (RotaFacade::getRoutes()->getRoutes() as $rota) {
            if ($rota->uri() !== $uri || ! in_array(strtoupper($operacao->method), $rota->methods(), true)) {
                continue;
            }

            foreach ($rota->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && Str::startsWith($middleware, 'throttle:')) {
                    return true;
                }
            }
        }

        return false;
    }
}

<?php

declare(strict_types=1);

namespace App\Providers;

use App\Shared\OpenApi\EsquematizadorEnvelopeDados;
use App\Shared\OpenApi\InferidorCasesEnum;
use App\Shared\OpenApi\InferidorRespostasApiResponse;
use App\Shared\OpenApi\TransformadorEnvelopePaginado;
use App\Shared\OpenApi\TransformadorRespostasErro;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\SecurityDocumentation\MiddlewareAuthSecurityStrategy;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;

/**
 * Configuração do gerador de contrato OpenAPI.
 *
 * O `openapi.yaml` é gerado a partir do código por `php artisan openapi:gerar`.
 * As rotas documentadas, o título e os servidores vêm de `config/scramble.php`.
 */
final class ScrambleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Sem isto o gerador engole em silêncio qualquer erro de geração e produz
        // um documento incompleto — inaceitável para um artefacto verificado em CI.
        Scramble::throwOnError();

        // A UI do projeto é a de `routes/web.php`, servida a partir do `openapi.yaml`
        // commitado. Registar `/docs/api` criaria um segundo documento consultável,
        // gerado em runtime, que pode divergir do que o CI verifica.
        Scramble::ignoreDefaultRoutes();

        Scramble::registerExtensions([
            InferidorRespostasApiResponse::class,
            InferidorCasesEnum::class,
            EsquematizadorEnvelopeDados::class,
        ]);

        Scramble::configure()
            ->useConfig([
                ...Config::array('scramble'),
                // Deriva `security` do middleware: as rotas com `auth:sanctum` exigem Bearer,
                // as restantes (login) ficam explicitamente públicas.
                'security_strategy' => [
                    MiddlewareAuthSecurityStrategy::class,
                    [
                        'middleware' => ['auth', 'auth:*'],
                        // Sem `bearerFormat`: os tokens do Sanctum são `{id}|{aleatório}`, não JWT — o contrato à mão declarava-o incorretamente.
                        'scheme' => SecurityScheme::http('bearer')->as('bearerAuth'),
                    ],
                ],
            ])
            // A ordem é explícita: o transformer de erros só toca em 4xx/429 e o de
            // paginação só em 2xx, mas deixar a sequência ao acaso convidava a que uma
            // alteração futura num deles passasse a depender do outro sem se notar.
            ->withDocumentTransformers([
                TransformadorRespostasErro::class,
                TransformadorEnvelopePaginado::class,
            ]);
    }
}

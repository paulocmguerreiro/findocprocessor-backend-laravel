<?php

declare(strict_types=1);

namespace App\Providers;

use App\Shared\OpenApi\ApiResponseTypeInfer;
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
        // Sem isto o Scramble engole em silêncio qualquer erro de geração e produz
        // um documento incompleto — inaceitável para um artefacto verificado em CI.
        Scramble::throwOnError();

        Scramble::registerExtensions([
            ApiResponseTypeInfer::class,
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
                        // Sem `bearerFormat`: os tokens do Sanctum são `{id}|{aleatório}`,
                        // não JWT — o contrato à mão declarava-o incorrectamente.
                        'scheme' => SecurityScheme::http('bearer')->as('bearerAuth'),
                    ],
                ],
            ])
            ->withDocumentTransformers(TransformadorRespostasErro::class);
    }
}

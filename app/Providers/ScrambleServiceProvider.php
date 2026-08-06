<?php

declare(strict_types=1);

namespace App\Providers;

use App\Shared\OpenApi\ApiResponseTypeInfer;
use App\Shared\OpenApi\TransformadorParametrosDeCaminho;
use App\Shared\OpenApi\TransformadorRespostasErro;
use Dedoc\Scramble\Scramble;
use Illuminate\Routing\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Configuração do gerador de contrato OpenAPI (prova de conceito).
 *
 * Âmbito limitado à slice CategoriaDocumento e ao endpoint de autenticação,
 * conforme o combinado para a avaliação da abordagem.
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
            ->routes(fn (Route $rota): bool => $this->pertenceAoAmbitoDaProva($rota))
            ->withDocumentTransformers(TransformadorRespostasErro::class)
            ->withDocumentTransformers(TransformadorParametrosDeCaminho::class);
    }

    private function pertenceAoAmbitoDaProva(Route $rota): bool
    {
        $uri = $rota->uri();

        return str_starts_with($uri, 'api/categorias-documento')
            || $uri === 'api/auth/login';
    }
}

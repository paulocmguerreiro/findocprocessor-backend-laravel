<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

use App\Console\Commands\GerarOpenApiCommand;
use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;

/**
 * Produz o documento OpenAPI completo, pronto a serializar.
 *
 * Existe para haver **um** sítio onde o pipeline está definido. O
 * {@see GerarOpenApiCommand} escreve o `openapi.yaml` e os testes de contrato
 * asseveram invariantes sobre o documento gerado; se cada um invocasse o gerador por
 * si, um passo acrescentado a um deles deixava o outro a avaliar um documento
 * diferente do que vai para disco — e o `--verificar` só apanharia isso por acaso.
 */
final readonly class GeradorContratoOpenApi
{
    public function __construct(
        private Generator $gerador,
        private NormalizadorParametrosListagem $normalizador,
    ) {}

    /**
     * @return array<array-key, mixed>
     *
     * @throws \Throwable erro de análise do código (`Scramble::throwOnError()`)
     */
    public function gerar(): array
    {
        $documento = ($this->gerador)(Scramble::getGeneratorConfig(Scramble::DEFAULT_API));

        return $this->normalizador->normalizarParametros(is_array($documento) ? $documento : []);
    }
}

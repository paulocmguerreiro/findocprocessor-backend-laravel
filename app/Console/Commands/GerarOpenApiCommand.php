<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;
use Illuminate\Console\Command;
use Symfony\Component\Yaml\Yaml;

/**
 * Gera o `openapi.yaml` a partir do código.
 *
 * O `scramble:export` só escreve JSON; o contrato é consumido pelo frontend em YAML,
 * pelo que se invoca o gerador diretamente e se serializa aqui, mantendo o nome do
 * ficheiro estável.
 */
final class GerarOpenApiCommand extends Command
{
    #[\Override]
    protected $signature = 'openapi:gerar
        {--verificar : Não escreve; falha se o ficheiro em disco divergir do código}
        {--destino= : Caminho do ficheiro a escrever/verificar (por omissão, openapi.yaml na raiz)}';

    #[\Override]
    protected $description = 'Gera (ou verifica) o contrato OpenAPI a partir do código';

    /**
     * @throws \Throwable erro de análise do código (`Scramble::throwOnError()`)
     */
    public function handle(Generator $gerador): int
    {
        $destino = $this->obterDestino();
        $contrato = Yaml::dump(
            $gerador(Scramble::getGeneratorConfig(Scramble::DEFAULT_API)),
            inline: 20,
            indent: 2,
            flags: Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK,
        );

        if (! $this->option('verificar')) {
            file_put_contents($destino, $contrato);
            $this->info('Contrato escrito em '.basename($destino).'.');

            return self::SUCCESS;
        }

        if (! file_exists($destino) || file_get_contents($destino) !== $contrato) {
            $this->error('O '.basename($destino).' está desatualizado face ao código. Correr: php artisan openapi:gerar');

            return self::FAILURE;
        }

        $this->info('Contrato alinhado com o código.');

        return self::SUCCESS;
    }

    private function obterDestino(): string
    {
        $destinoIndicado = $this->option('destino');

        return is_string($destinoIndicado) && $destinoIndicado !== ''
            ? $destinoIndicado
            : base_path('openapi.yaml');
    }
}

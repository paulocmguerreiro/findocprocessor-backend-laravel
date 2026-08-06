<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Yaml\Yaml;

/**
 * Gera o `openapi.yaml` a partir do código.
 *
 * O `scramble:export` só escreve JSON; o contrato é consumido pelo frontend em YAML,
 * pelo que se converte aqui e se mantém o nome do ficheiro estável.
 */
final class GerarOpenApiCommand extends Command
{
    #[\Override]
    protected $signature = 'openapi:gerar
        {--verificar : Não escreve; falha se o ficheiro em disco divergir do código}';

    #[\Override]
    protected $description = 'Gera (ou verifica) o contrato OpenAPI a partir do código';

    public function handle(): int
    {
        $destino = base_path('openapi.yaml');
        $temporario = storage_path('app/openapi-gerado.json');

        $this->callSilently('scramble:export', ['--path' => $temporario]);

        $conteudo = Yaml::dump(
            json_decode((string) file_get_contents($temporario), true),
            inline: 20,
            indent: 2,
            flags: Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK,
        );

        @unlink($temporario);

        if (! $this->option('verificar')) {
            file_put_contents($destino, $conteudo);
            $this->info('Contrato escrito em openapi.yaml.');

            return self::SUCCESS;
        }

        if (! file_exists($destino) || file_get_contents($destino) !== $conteudo) {
            $this->error('O openapi.yaml está desactualizado face ao código. Correr: php artisan openapi:gerar');

            return self::FAILURE;
        }

        $this->info('Contrato alinhado com o código.');

        return self::SUCCESS;
    }
}

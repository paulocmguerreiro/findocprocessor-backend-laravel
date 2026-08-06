<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

use Dedoc\Scramble\Contracts\DocumentTransformer;
use Dedoc\Scramble\OpenApiContext;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Parameter;

/**
 * Normaliza o nome do parâmetro de caminho para `id`.
 *
 * O gerador usa o nome do parâmetro de rota do Laravel (`{categorias_documento}`),
 * enquanto o contrato publicado usa `{id}`. Manter `id` evita mudar as chaves de `paths`
 * consumidas pelo frontend.
 *
 * Só se aplica quando o caminho tem um único parâmetro: onde há mais do que um
 * (`/entidades/{principal}/agrupar-com/{secundaria}`) os nomes são significativos.
 */
final class TransformadorParametrosDeCaminho implements DocumentTransformer
{
    private const string NOME_CANONICO = 'id';

    public function handle(OpenApi $documento, OpenApiContext $contexto): void
    {
        foreach ($documento->paths as $caminho) {
            $parametros = $this->parametrosDoCaminho($caminho->path);

            if (count($parametros) !== 1 || $parametros[0] === self::NOME_CANONICO) {
                continue;
            }

            $original = $parametros[0];
            $caminho->path = str_replace('{'.$original.'}', '{'.self::NOME_CANONICO.'}', $caminho->path);

            foreach ($caminho->operations as $operacao) {
                $operacao->setPath($caminho->path);

                foreach ($operacao->parameters as $parametro) {
                    if ($parametro instanceof Parameter && $parametro->in === 'path' && $parametro->name === $original) {
                        $parametro->name = self::NOME_CANONICO;
                    }
                }
            }
        }
    }

    /**
     * @return list<string>
     */
    private function parametrosDoCaminho(string $caminho): array
    {
        preg_match_all('/\{([^}]+)\}/', $caminho, $encontrados);

        return $encontrados[1];
    }
}

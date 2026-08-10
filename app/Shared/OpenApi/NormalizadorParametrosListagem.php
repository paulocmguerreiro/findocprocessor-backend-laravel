<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

/**
 * Extrai para `components.parameters` os query params repetidos entre operações.
 *
 * Trabalha sobre o documento já serializado em array, e não como `DocumentTransformer`,
 * por duas razões que não são de gosto:
 *
 * 1. O `Components` do gerador só conhece `schemas`, `responses` e `securitySchemes` —
 *    não há onde registar `components.parameters` pela via dos objetos.
 * 2. O `TransformadorRespostasErro` decide se uma operação tem entrada validável
 *    procurando parâmetros `in: query`; trocá-los por referências antes de ele correr
 *    faria as seis listagens perder o 422.
 *
 * A forma do parâmetro não é copiada de lado nenhum: promove-se o que o documento
 * mostrar repetido, tal e qual. Assim, mudar uma regra do FormRequest não deixa a
 * promoção a apontar para uma forma que já não existe.
 */
final class NormalizadorParametrosListagem
{
    private const string SECCAO = 'parameters';

    /**
     * @param  array<array-key, mixed>  $documento
     * @return array<array-key, mixed>
     *
     * @throws \InvalidArgumentException quando um nome catalogado tem mais do que uma forma reutilizada
     */
    public function normalizarParametros(array $documento): array
    {
        $parametrosPromovidos = $this->escolherParametrosAPromover($documento);

        if ($parametrosPromovidos === []) {
            return $documento;
        }

        $documento['paths'] = $this->referenciarParametros(
            $this->comoArray($documento['paths'] ?? null),
            $parametrosPromovidos,
        );

        $componentes = $this->comoArray($documento['components'] ?? null);
        $componentes[self::SECCAO] = array_map(
            fn (array $promovido): array => $promovido['definicao'],
            $parametrosPromovidos,
        );
        $documento['components'] = $componentes;

        return $documento;
    }

    /**
     * Formas de parâmetro a promover, indexadas pelo nome público.
     *
     * @param  array<array-key, mixed>  $documento
     * @return array<string, array{impressao: string, definicao: array<array-key, mixed>}>
     *
     * @throws \InvalidArgumentException
     */
    private function escolherParametrosAPromover(array $documento): array
    {
        $ocorrencias = $this->contarFormasDeParametro($documento);
        $promovidos = [];

        foreach ($ocorrencias as $nomeQueryParam => $formas) {
            $nomePublico = CatalogoParametrosListagem::nomearParametro($nomeQueryParam);

            if ($nomePublico === null) {
                continue;
            }

            $reutilizadas = array_filter($formas, fn (array $forma): bool => $forma['ocorrencias'] >= 2);

            if ($reutilizadas === []) {
                continue;
            }

            // Duas formas distintas do mesmo parâmetro, ambas reutilizadas, não cabem
            // num só nome. O catálogo tem de passar a distingui-las antes de qualquer
            // uma ser promovida — calar isto daria um contrato com a forma errada.
            if (count($reutilizadas) > 1) {
                throw new \InvalidArgumentException(
                    "O query param [{$nomeQueryParam}] tem ".count($reutilizadas).' formas reutilizadas e um só nome '
                    ."[{$nomePublico}] em ".CatalogoParametrosListagem::class.'.',
                );
            }

            $forma = reset($reutilizadas);
            $promovidos[$nomePublico] = ['impressao' => array_key_first($reutilizadas), 'definicao' => $forma['definicao']];
        }

        // A ordenação não pode depender da ordem de travessia: o contrato é comparado
        // byte a byte e um `components.parameters` reordenado parece regressão.
        ksort($promovidos);

        return $promovidos;
    }

    /**
     * Cada forma distinta de cada query param e quantas vezes aparece.
     *
     * @param  array<array-key, mixed>  $documento
     * @return array<string, array<string, array{ocorrencias: int, definicao: array<array-key, mixed>}>>
     */
    private function contarFormasDeParametro(array $documento): array
    {
        $formas = [];

        foreach ($this->percorrerParametros($this->comoArray($documento['paths'] ?? null)) as $parametro) {
            $nomeQueryParam = $parametro['name'] ?? null;

            if (! is_string($nomeQueryParam) || ($parametro['in'] ?? null) !== 'query') {
                continue;
            }

            $impressao = $this->imprimir($parametro);
            $formas[$nomeQueryParam][$impressao]['definicao'] = $parametro;
            $formas[$nomeQueryParam][$impressao]['ocorrencias'] = ($formas[$nomeQueryParam][$impressao]['ocorrencias'] ?? 0) + 1;
        }

        return $formas;
    }

    /**
     * @param  array<array-key, mixed>  $caminhos
     * @return \Generator<int, array<array-key, mixed>>
     */
    private function percorrerParametros(array $caminhos): \Generator
    {
        foreach ($caminhos as $operacoes) {
            foreach ($this->comoArray($operacoes) as $operacao) {
                foreach ($this->comoArray($this->comoArray($operacao)['parameters'] ?? null) as $parametro) {
                    yield $this->comoArray($parametro);
                }
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $caminhos
     * @param  array<string, array{impressao: string, definicao: array<array-key, mixed>}>  $parametrosPromovidos
     * @return array<array-key, mixed>
     */
    private function referenciarParametros(array $caminhos, array $parametrosPromovidos): array
    {
        $referenciasPorImpressao = [];

        foreach ($parametrosPromovidos as $nomePublico => $promovido) {
            $referenciasPorImpressao[$promovido['impressao']] = ['$ref' => '#/components/'.self::SECCAO.'/'.$nomePublico];
        }

        $caminhosNormalizados = [];

        foreach ($caminhos as $caminho => $operacoes) {
            $operacoesNormalizadas = [];

            foreach ($this->comoArray($operacoes) as $metodo => $operacao) {
                $operacoesNormalizadas[$metodo] = is_array($operacao)
                    ? $this->referenciarParametrosDaOperacao($operacao, $referenciasPorImpressao)
                    : $operacao;
            }

            $caminhosNormalizados[$caminho] = is_array($operacoes) ? $operacoesNormalizadas : $operacoes;
        }

        return $caminhosNormalizados;
    }

    /**
     * Substituição na posição original: reordenar a lista mudaria o ficheiro sem
     * mudar o contrato, e o `--verificar` compara byte a byte.
     *
     * @param  array<array-key, mixed>  $operacao
     * @param  array<string, array{'$ref': string}>  $referenciasPorImpressao
     * @return array<array-key, mixed>
     */
    private function referenciarParametrosDaOperacao(array $operacao, array $referenciasPorImpressao): array
    {
        $parametros = $operacao['parameters'] ?? null;

        if (! is_array($parametros)) {
            return $operacao;
        }

        $operacao['parameters'] = array_map(
            fn (mixed $parametro): mixed => $referenciasPorImpressao[$this->imprimir($this->comoArray($parametro))] ?? $parametro,
            $parametros,
        );

        return $operacao;
    }

    /**
     * @param  array<array-key, mixed>  $parametro
     */
    private function imprimir(array $parametro): string
    {
        return json_encode($parametro, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function comoArray(mixed $no): array
    {
        return is_array($no) ? $no : [];
    }
}

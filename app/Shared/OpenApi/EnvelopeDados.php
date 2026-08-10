<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

use App\Shared\Http\ApiResponse;
use Dedoc\Scramble\Support\Generator\TypeTransformer;
use Dedoc\Scramble\Support\Type\Generic;
use Dedoc\Scramble\Support\Type\Type;

/**
 * Envelope `{ data: <recurso> }` das respostas de sucesso, no sistema de tipos do gerador.
 *
 * A classe nunca é instanciada: serve de nome ao `Generic` que {@see envolver} devolve.
 * Sem um nome de classe o envelope seria um array anónimo, e o gerador só promove a
 * `components.schemas` o que uma extensão saiba nomear — é assim que o
 * {@see EsquematizadorEnvelopeDados} lhe pega. Não há classe de runtime correspondente
 * porque o envelope nasce em {@see ApiResponse} como array literal, não como objeto.
 */
final class EnvelopeDados
{
    /**
     * O `TypeTransformer` guarda em cache o schema de cada tipo, indexado pelo nome e
     * pela representação textual — mas exclui dessa cache os tipos `JsonResource`,
     * porque o schema de um Resource depende das relações que a análise de eager-load
     * encontrou carregadas, e isso não aparece na representação textual do tipo.
     *
     * Um envelope que embrulha um Resource tem exactamente o mesmo problema e tem de
     * herdar a exclusão: sem isto, `DocumentoResource` resolve-se uma única vez e as
     * respostas com relações carregadas passam a apontar para o envelope da forma sem
     * relações (ou o contrário), sem qualquer erro. Um atributo fora da lista que o
     * {@see TypeTransformer::shouldCache()} tolera é o que marca o tipo como não-cacheável.
     */
    private const string MARCA_SEM_CACHE = 'envelopeDeDados';

    public static function envolver(Type $recurso): Generic
    {
        $envelope = new Generic(self::class, [$recurso]);
        $envelope->setAttribute(self::MARCA_SEM_CACHE, true);

        return $envelope;
    }
}

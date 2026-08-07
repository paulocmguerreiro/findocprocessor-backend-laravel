<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

use Attribute;
use DomainException;

/**
 * Declara que uma operação pode responder com o erro de domínio indicado.
 *
 * O `#[Response]` nativo do gerador não serve: o seu `type` resolve como tipo PHP
 * e os envelopes de erro não são classes. Este atributo é lido pelo
 * {@see TransformadorRespostasErro}, que liga a exceção ao envelope nomeado do
 * {@see CatalogoEnvelopesErro}.
 *
 * Repetível: um endpoint que lance mais do que uma exceção de domínio declara-as todas.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class RespostaErroDominio
{
    /**
     * @param  class-string<DomainException>  $excecao
     */
    public function __construct(public string $excecao) {}
}

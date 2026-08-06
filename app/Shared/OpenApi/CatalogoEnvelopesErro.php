<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

use Illuminate\Http\Response;

/**
 * Fonte única dos envelopes de erro do contrato.
 *
 * O corpo destes erros é produzido pelo helper `$problemDetails` em `bootstrap/app.php`
 * (`{status, detail}`, mais `errors` na validação) e não corresponde a nenhuma classe PHP,
 * pelo que não é inferível a partir do código. Fica aqui declarado uma só vez e é injetado
 * no documento pelo {@see TransformadorRespostasErro}.
 *
 * O prefixo `Error` é significativo: é o que faz o gerador de tipos do frontend
 * construir a união `ApiError`.
 */
final class CatalogoEnvelopesErro
{
    /**
     * Nome do schema por código de estado HTTP.
     *
     * @var array<int, string>
     */
    public const array POR_ESTADO = [
        Response::HTTP_UNAUTHORIZED => 'ErrorNaoAutenticado',
        Response::HTTP_FORBIDDEN => 'ErrorSemPermissao',
        Response::HTTP_NOT_FOUND => 'ErrorNaoEncontrado',
        Response::HTTP_UNPROCESSABLE_ENTITY => 'ErrorValidacao',
        Response::HTTP_TOO_MANY_REQUESTS => 'ErrorDemasiadosPedidos',
    ];

    /**
     * @return array<string, array{descricao: string, estado: int, detalhe: string, comErros: bool}>
     */
    public static function schemas(): array
    {
        return [
            'ErrorNaoAutenticado' => [
                'descricao' => 'Pedido sem autenticação válida.',
                'estado' => Response::HTTP_UNAUTHORIZED,
                'detalhe' => 'Não autenticado.',
                'comErros' => false,
            ],
            'ErrorSemPermissao' => [
                'descricao' => 'Utilizador autenticado sem permissão para a operação.',
                'estado' => Response::HTTP_FORBIDDEN,
                'detalhe' => 'Sem permissão para aceder a este recurso.',
                'comErros' => false,
            ],
            'ErrorNaoEncontrado' => [
                'descricao' => 'Recurso inexistente.',
                'estado' => Response::HTTP_NOT_FOUND,
                'detalhe' => 'Recurso não encontrado.',
                'comErros' => false,
            ],
            'ErrorValidacao' => [
                'descricao' => 'Dados do pedido inválidos.',
                'estado' => Response::HTTP_UNPROCESSABLE_ENTITY,
                'detalhe' => 'Os dados fornecidos são inválidos.',
                'comErros' => true,
            ],
            'ErrorDemasiadosPedidos' => [
                'descricao' => 'Limite de pedidos excedido.',
                'estado' => Response::HTTP_TOO_MANY_REQUESTS,
                'detalhe' => 'Demasiados pedidos. Tente novamente mais tarde.',
                'comErros' => false,
            ],
        ];
    }
}

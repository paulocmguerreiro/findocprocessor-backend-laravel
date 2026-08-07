<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

use DomainException;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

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
            // Erros de domínio. O handler de `DomainException` devolve `{status, detail}`
            // sem `errors` — declarar `ErrorValidacao` nestes casos, como o contrato à mão
            // fazia, prometia ao cliente um campo que nunca chega.
            'ErrorTransicaoInvalida' => [
                'descricao' => 'Transição de estado do documento não permitida a partir do estado atual.',
                'estado' => Response::HTTP_UNPROCESSABLE_ENTITY,
                'detalhe' => 'Transição de estado inválida: de "PROCESSADO" para "PENDENTE".',
                'comErros' => false,
            ],
            'ErrorDocumentoDuplicado' => [
                'descricao' => 'Já existe um documento com o mesmo conteúdo.',
                'estado' => Response::HTTP_UNPROCESSABLE_ENTITY,
                'detalhe' => 'Já existe um documento com o mesmo conteúdo (hash a1b2c3d4…).',
                'comErros' => false,
            ],
            'ErrorAgrupamentoInvalido' => [
                'descricao' => 'Fusão de entidades não permitida pelas regras de negócio.',
                'estado' => Response::HTTP_UNPROCESSABLE_ENTITY,
                'detalhe' => 'A entidade principal e a secundária têm de ser distintas.',
                'comErros' => false,
            ],
        ];
    }

    /**
     * Nome do envelope de uma exceção de domínio, derivado do nome da classe:
     * `DocumentoDuplicadoException` → `ErrorDocumentoDuplicado`.
     *
     * A convenção evita um mapa explícito que obrigaria este catálogo — que vive em
     * `App\Shared` — a importar exceções de `App\Features`, invertendo a direção da
     * dependência entre camadas.
     *
     * @param  class-string<DomainException>  $excecao
     *
     * @throws \InvalidArgumentException quando a exceção não tem envelope no catálogo
     */
    public static function obterNomeEnvelopeDaExcecao(string $excecao): string
    {
        $nome = 'Error'.Str::of(class_basename($excecao))->beforeLast('Exception')->toString();

        if (! array_key_exists($nome, self::schemas())) {
            throw new \InvalidArgumentException(sprintf(
                'A exceção de domínio %s não tem envelope "%s" no catálogo. Acrescentar em %s::schemas().',
                $excecao,
                $nome,
                self::class,
            ));
        }

        return $nome;
    }
}

<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

use Dedoc\Scramble\Support\Generator\Combined\AllOf;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\Type as TipoOpenApi;

/**
 * Decide o nome do envelope de sucesso de cada recurso no contrato.
 *
 * O OpenAPI não tem generics: `{ data: <recurso> }` não pode ser um schema único
 * partilhado por todas as respostas — é um schema por forma de recurso. Centralizar
 * aqui a decisão evita o modo de falha do gerador: quando dois pontos reclamam o
 * mesmo nome para formas diferentes, a segunda é descartada em silêncio.
 */
final class CatalogoEnvelopesSucesso
{
    /**
     * Variantes de eager-load: `<recurso>|<campos obrigatórios extra>` → nome do envelope.
     *
     * O mesmo Resource sai do gerador com mais do que uma forma: `DocumentoResource`
     * dá `$ref Documento` puro quando nenhuma relação está carregada, e uma variante
     * com `fornecedor`/`cliente`/`categoria` obrigatórios quando estão. São schemas
     * distintos e precisam de nomes distintos.
     *
     * Mapear explicitamente em vez de derivar o nome dos campos mantém-no legível e
     * faz uma variante nova falhar à vista, em vez de renomear o schema sem ninguém
     * dar por isso.
     *
     * @var array<string, string>
     */
    private const array VARIANTES = [
        'Documento|categoria,cliente,fornecedor' => 'EnvelopeDocumentoComRelacoes',
        'TipoDocumento|categoria' => 'EnvelopeTipoDocumentoComRelacoes',
    ];

    /**
     * `links` e `meta` são iguais em todas as listagens — a paginação por cursor é
     * obrigatória no projeto, logo há uma única forma de cada — pelo que são schemas
     * partilhados, e não um par por recurso.
     */
    public const string LINKS_PAGINACAO = 'LinksPaginacao';

    public const string META_PAGINACAO = 'MetaPaginacao';

    /**
     * `null` quando o conteúdo de `data` não é um recurso nomeável — por exemplo um
     * array literal passado a `ApiResponse::devolverSucesso`. Nesse caso o envelope
     * fica inline, como estava antes de haver envelopes nomeados.
     *
     * @throws \InvalidArgumentException quando o recurso tem uma variante não catalogada
     */
    public static function nomearEnvelopeDoRecurso(TipoOpenApi $recurso): ?string
    {
        if ($recurso instanceof Reference) {
            return 'Envelope'.self::nomearRecurso($recurso);
        }

        if (! $recurso instanceof AllOf) {
            return null;
        }

        $recursoBase = $recurso->items[0] ?? null;

        if (! $recursoBase instanceof Reference) {
            return null;
        }

        return self::nomearVariante(
            self::nomearRecurso($recursoBase),
            self::obterCamposObrigatoriosExtra($recurso),
        );
    }

    /**
     * O envelope paginado é sempre nomeado: o conteúdo de uma listagem é, por
     * construção, uma coleção de um recurso com schema próprio.
     */
    public static function nomearEnvelopePaginado(Reference $recurso): string
    {
        return 'EnvelopePaginado'.self::nomearRecurso($recurso);
    }

    /**
     * @param  list<string>  $camposObrigatoriosExtra
     *
     * @throws \InvalidArgumentException
     */
    private static function nomearVariante(string $nomeRecurso, array $camposObrigatoriosExtra): string
    {
        // Ordenados para que a chave não dependa da ordem por que o gerador
        // descobre as relações carregadas.
        sort($camposObrigatoriosExtra);

        $chaveVariante = $nomeRecurso.'|'.implode(',', $camposObrigatoriosExtra);

        return self::VARIANTES[$chaveVariante] ?? throw new \InvalidArgumentException(
            "Variante de recurso sem envelope catalogado: [{$chaveVariante}]. "
            .'Acrescentar a entrada a '.self::class.'::VARIANTES.',
        );
    }

    /**
     * O `shortName` é o nome público do schema (`#[SchemaName]`), o `fullName` é o da
     * classe PHP. Ler a propriedade em vez de `getUniqueName()` mantém isto sem efeitos
     * colaterais — `getUniqueName()` reserva o nome curto ao ser chamado.
     */
    private static function nomearRecurso(Reference $recurso): string
    {
        return $recurso->shortName ?? class_basename($recurso->fullName);
    }

    /**
     * Campos que a análise de eager-load acrescenta como obrigatórios por cima do
     * schema base do recurso.
     *
     * @return list<string>
     */
    private static function obterCamposObrigatoriosExtra(AllOf $recurso): array
    {
        $camposObrigatorios = [];

        foreach (array_slice($recurso->items, 1) as $sobreposicao) {
            if ($sobreposicao instanceof ObjectType) {
                $camposObrigatorios = [...$camposObrigatorios, ...$sobreposicao->required];
            }
        }

        return array_values(array_unique($camposObrigatorios));
    }
}

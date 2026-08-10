<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

use Dedoc\Scramble\Contracts\DocumentTransformer;
use Dedoc\Scramble\OpenApiContext;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\Type as TipoOpenApi;

/**
 * Promove o envelope paginado `{ data, links, meta }` a schema nomeado por recurso.
 *
 * Ao contrário do envelope de sucesso simples, este não nasce de um tipo que o projeto
 * controle: `ApiResponse::devolverPaginado()` devolve a coleção tal qual e o gerador
 * resolve `CursorPaginator::toArray()` por inferência, sem nome de classe a que
 * agarrar-se. Daí a promoção ser feita sobre o documento já gerado.
 *
 * `links` e `meta` saem para schemas próprios, partilhados por todas as listagens.
 */
final class TransformadorEnvelopePaginado implements DocumentTransformer
{
    private const string CHAVE_DADOS = 'data';

    private const string CHAVE_LINKS = 'links';

    private const string CHAVE_META = 'meta';

    public function handle(OpenApi $documentoOpenApi, OpenApiContext $contexto): void
    {
        foreach ($documentoOpenApi->paths as $caminho) {
            foreach ($caminho->operations as $operacao) {
                foreach ($operacao->responses ?? [] as $resposta) {
                    if ($resposta instanceof Response) {
                        $this->promoverEnvelopesDaResposta($documentoOpenApi, $resposta);
                    }
                }
            }
        }
    }

    private function promoverEnvelopesDaResposta(OpenApi $documentoOpenApi, Response $resposta): void
    {
        foreach ($resposta->content as $tipoMedia => $schema) {
            $envelope = $schema instanceof Schema ? $this->decomporEnvelopePaginado($schema->type) : null;

            if ($envelope === null) {
                continue;
            }

            $resposta->setContent($tipoMedia, Schema::fromType(
                $this->registarEnvelopePaginado($documentoOpenApi, $envelope),
            ));
        }
    }

    /**
     * `null` quando o schema não é um envelope paginado — que é o caso de todas as
     * respostas menos as seis listagens.
     *
     * @return array{recurso: Reference, dados: ArrayType, links: ObjectType, meta: ObjectType, obrigatorios: list<string>}|null
     */
    private function decomporEnvelopePaginado(TipoOpenApi $schema): ?array
    {
        if (! $schema instanceof ObjectType) {
            return null;
        }

        if (array_keys($schema->properties) !== [self::CHAVE_DADOS, self::CHAVE_LINKS, self::CHAVE_META]) {
            return null;
        }

        $dados = $schema->properties[self::CHAVE_DADOS];
        $links = $schema->properties[self::CHAVE_LINKS];
        $meta = $schema->properties[self::CHAVE_META];

        if (! $dados instanceof ArrayType || ! $links instanceof ObjectType || ! $meta instanceof ObjectType) {
            return null;
        }

        // Sem referência ao recurso não há nome a dar ao envelope; nesse caso fica inline.
        if (! $dados->items instanceof Reference) {
            return null;
        }

        return [
            'recurso' => $dados->items,
            'dados' => $dados,
            'links' => $links,
            'meta' => $meta,
            'obrigatorios' => array_values($schema->required),
        ];
    }

    /**
     * Idempotente: uma listagem cujo recurso já foi promovido reutiliza o schema
     * existente em vez de o reescrever.
     *
     * @param  array{recurso: Reference, dados: ArrayType, links: ObjectType, meta: ObjectType, obrigatorios: list<string>}  $envelope
     */
    private function registarEnvelopePaginado(OpenApi $documentoOpenApi, array $envelope): Reference
    {
        $nomeEnvelope = CatalogoEnvelopesSucesso::nomearEnvelopePaginado($envelope['recurso']);

        if ($documentoOpenApi->components->hasSchema($nomeEnvelope)) {
            return $documentoOpenApi->components->getSchemaReference($nomeEnvelope);
        }

        $envelopeNomeado = (new ObjectType)
            ->addProperty(self::CHAVE_DADOS, $envelope['dados'])
            ->addProperty(self::CHAVE_LINKS, $this->registarSchemaPartilhado($documentoOpenApi, CatalogoEnvelopesSucesso::LINKS_PAGINACAO, $envelope['links']))
            ->addProperty(self::CHAVE_META, $this->registarSchemaPartilhado($documentoOpenApi, CatalogoEnvelopesSucesso::META_PAGINACAO, $envelope['meta']))
            ->setRequired($envelope['obrigatorios']);

        return $documentoOpenApi->components->addSchema($nomeEnvelope, Schema::fromType($envelopeNomeado));
    }

    private function registarSchemaPartilhado(OpenApi $documentoOpenApi, string $nomeSchema, ObjectType $tipoDoSchema): Reference
    {
        if (! $documentoOpenApi->components->hasSchema($nomeSchema)) {
            $documentoOpenApi->components->addSchema($nomeSchema, Schema::fromType($tipoDoSchema));
        }

        return $documentoOpenApi->components->getSchemaReference($nomeSchema);
    }
}

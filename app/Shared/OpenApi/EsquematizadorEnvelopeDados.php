<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

use Dedoc\Scramble\Extensions\TypeToSchemaExtension;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\Type as TipoOpenApi;
use Dedoc\Scramble\Support\Type\Generic;
use Dedoc\Scramble\Support\Type\Type;

/**
 * Promove o envelope `{ data: <recurso> }` a schema nomeado, um por forma de recurso.
 *
 * O gerador só regista em `components.schemas` o que uma extensão saiba nomear pelo
 * método `reference()` — sem isto o envelope sai repetido, inline, em cada resposta
 * de sucesso. É o mesmo mecanismo pelo qual os Resources já saem nomeados.
 */
final class EsquematizadorEnvelopeDados extends TypeToSchemaExtension
{
    public function shouldHandle(Type $type): bool
    {
        return $type instanceof Generic
            && $type->name === EnvelopeDados::class
            && count($type->templateTypes) === 1;
    }

    /**
     * @throws \InvalidArgumentException quando o recurso tem uma variante não catalogada
     */
    public function reference(Generic $type): ?Reference
    {
        $nomeEnvelope = CatalogoEnvelopesSucesso::nomearEnvelopeDoRecurso($this->transformarRecurso($type));

        return $nomeEnvelope === null
            ? null
            : new Reference('schemas', $nomeEnvelope, $this->components);
    }

    /**
     * @param  Generic  $type
     */
    #[\Override]
    public function toSchema(Type $type): TipoOpenApi
    {
        return (new ObjectType)
            ->addProperty('data', $this->transformarRecurso($type))
            ->setRequired(['data']);
    }

    private function transformarRecurso(Generic $type): TipoOpenApi
    {
        return $this->openApiTransformer->transform($type->templateTypes[0]);
    }
}

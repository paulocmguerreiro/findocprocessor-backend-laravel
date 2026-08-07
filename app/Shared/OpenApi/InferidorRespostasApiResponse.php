<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

use App\Shared\Http\ApiResponse;
use Dedoc\Scramble\Infer\Extensions\Event\StaticMethodCallEvent;
use Dedoc\Scramble\Infer\Extensions\StaticMethodReturnTypeExtension;
use Dedoc\Scramble\Support\Type\ArrayItemType_;
use Dedoc\Scramble\Support\Type\ArrayType;
use Dedoc\Scramble\Support\Type\Generic;
use Dedoc\Scramble\Support\Type\KeyedArrayType;
use Dedoc\Scramble\Support\Type\Literal\LiteralIntegerType;
use Dedoc\Scramble\Support\Type\NullType;
use Dedoc\Scramble\Support\Type\Type;
use Illuminate\Http\JsonResponse;

/**
 * Ensina o gerador a inferir o corpo das respostas produzidas por {@see ApiResponse}.
 *
 * Sem esta extensão o gerador vê apenas o tipo de retorno declarado (`JsonResponse`)
 * e produz respostas sem schema — os Controllers nunca devolvem Resources diretamente.
 */
final class InferidorRespostasApiResponse implements StaticMethodReturnTypeExtension
{
    public function shouldHandle(string $name): bool
    {
        return $name === ApiResponse::class;
    }

    public function getStaticMethodReturnType(StaticMethodCallEvent $event): ?Type
    {
        return match ($event->getName()) {
            'devolverSucesso' => $this->construirEnvelopeDeDados($event->getArg('recurso', 0), 200),
            'devolverCriado' => $this->construirEnvelopeDeDados($event->getArg('recurso', 0), 201),
            'devolverVazio' => new Generic(JsonResponse::class, [
                new NullType,
                new LiteralIntegerType(204),
                new ArrayType,
            ]),
            // A coleção pagina-se a si própria via `->response()`; o gerador já sabe
            // transformar AnonymousResourceCollection no envelope data/links/meta.
            'devolverPaginado' => $event->getArg('coleccao', 0),
            default => null,
        };
    }

    /**
     * Envolve o tipo do recurso no envelope `{ data: <recurso> }`.
     */
    private function construirEnvelopeDeDados(?Type $recurso, int $estadoHttp): Type
    {
        return new Generic(JsonResponse::class, [
            new KeyedArrayType([
                new ArrayItemType_('data', $recurso ?? new ArrayType),
            ]),
            new LiteralIntegerType($estadoHttp),
            new ArrayType,
        ]);
    }
}

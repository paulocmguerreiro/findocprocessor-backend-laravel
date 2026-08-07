<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

use App\Features\Role\RoleResource;
use Dedoc\Scramble\Infer\Extensions\Event\StaticMethodCallEvent;
use Dedoc\Scramble\Infer\Extensions\StaticMethodReturnTypeExtension;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\Type;

/**
 * Ensina o gerador que `<Enum>::from()` devolve o enum, não o seu valor de suporte.
 *
 * Sem esta extensão, um campo construído a partir de um nome vindo da base de dados
 * — `Permissao::from($permissao->name)` no {@see RoleResource} — sai no contrato como
 * `string` em vez de referenciar o enum nomeado, e o frontend perde a verificação de
 * exaustividade. Um case literal já era inferido; a fábrica estática não.
 *
 * Só `from()`: o projeto nunca usa `tryFrom()` para converter valores do domínio (RN-02),
 * e declarar o caso nulo aqui seria código sem utilizador.
 */
final class InferidorCasesEnum implements StaticMethodReturnTypeExtension
{
    public function shouldHandle(string $name): bool
    {
        return enum_exists($name);
    }

    public function getStaticMethodReturnType(StaticMethodCallEvent $event): ?Type
    {
        return $event->getName() === 'from'
            ? new ObjectType($event->getCallee())
            : null;
    }
}

<?php

declare(strict_types=1);

namespace App\Features\Role;

use App\Shared\Enums\Permissao;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** @mixin Role */
#[SchemaName('Role')]
final class RoleResource extends JsonResource
{
    /**
     * O `nome` mantém-se `string`: os papéis são criados em runtime com nome livre,
     * logo o conjunto é aberto e prometer um enum ali seria mentir ao cliente.
     *
     * As permissões usam `from()` e não `tryFrom()` (RN-02): uma linha em base de
     * dados fora do catálogo é um defeito e tem de falhar alto — filtrar em silêncio
     * esconderia exatamente a divergência que o enum existe para impedir.
     *
     * @return array{id: int|string, nome: string, permissoes: array<int, Permissao>}
     */
    #[\Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->name,
            'permissoes' => $this->permissions
                ->sortBy('name')
                ->map(fn (Permission $permissao): Permissao => Permissao::from($permissao->name))
                ->values()
                ->all(),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Features\Role;

use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\Permission\Models\Role;

/** @mixin Role */
#[SchemaName('Role')]
final class RoleResource extends JsonResource
{
    /**
     * @return array{id: int|string, nome: string, permissoes: array<int, mixed>}
     */
    #[\Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->name,
            'permissoes' => $this->permissions->pluck('name')->sort()->values()->all(),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Features\CategoriaDocumento;

use App\Models\CategoriaDocumento;
use App\Shared\Enums\TipoMovimento;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CategoriaDocumento */
#[SchemaName('CategoriaDocumento')]
final class CategoriaDocumentoResource extends JsonResource
{
    /**
     * @return array{id: string, nome: string, slug: string, campo_novo: string, tipo_movimento: TipoMovimento, deleted_at: ?string}
     */
    #[\Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'slug' => $this->slug,
            'tipo_movimento' => $this->tipo_movimento,
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Features\Auth;

use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Token de acesso emitido pela autenticação.
 *
 * Existe como classe — e não como array literal no Controller — para o contrato
 * poder nomear o schema; um array anónimo fica inline e sem tipo do lado do cliente.
 */
#[SchemaName('Token')]
final class TokenResource extends JsonResource
{
    public function __construct(private readonly string $token)
    {
        parent::__construct($token);
    }

    /**
     * @return array{token: string}
     */
    #[\Override]
    public function toArray(Request $request): array
    {
        return [
            'token' => $this->token,
        ];
    }
}

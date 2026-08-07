<?php

declare(strict_types=1);

use App\Shared\Enums\Permissao;
use App\Shared\OpenApi\InferidorCasesEnum;
use Illuminate\Http\Request;

/**
 * O efeito da extensão sobre o documento gerado está em
 * `tests/Feature/OpenApi/PermissaoNoContratoTest.php`: é lá que se prova que
 * `Role.permissoes` referencia o enum em vez de sair como `string`.
 */
it('trata enums e ignora as restantes classes', function (): void {
    $inferidor = new InferidorCasesEnum;

    expect($inferidor->shouldHandle(Permissao::class))->toBeTrue()
        ->and($inferidor->shouldHandle(Request::class))->toBeFalse();
});

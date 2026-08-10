<?php

declare(strict_types=1);

use App\Shared\OpenApi\CatalogoParametrosListagem;

it('nomeia os query params partilhados entre listagens', function (string $queryParam, string $nomePublico): void {
    expect(CatalogoParametrosListagem::nomearParametro($queryParam))->toBe($nomePublico);
})->with([
    'tamanho da página' => ['per_page', 'ParametroPorPagina'],
    'sentido da ordenação' => ['direction', 'ParametroDirecao'],
    'cursor de paginação' => ['cursor', 'ParametroCursor'],
    'filtro de estado do registo' => ['estado', 'ParametroEstadoRegisto'],
]);

/**
 * O `sort` tem um enum próprio por recurso e unificá-lo perdia a exaustividade no
 * frontend; o `id_categoria` só existe numa operação. Nomear qualquer um deles seria
 * indireção sem dedução.
 */
it('não nomeia os parâmetros que não se partilham', function (string $queryParam): void {
    expect(CatalogoParametrosListagem::nomearParametro($queryParam))->toBeNull();
})->with(['sort', 'id_categoria', 'inexistente']);

<?php

declare(strict_types=1);

use App\Shared\OpenApi\CatalogoEnvelopesErro;
use Illuminate\Http\Response;

it('declara um envelope por cada código de estado mapeado', function (): void {
    $envelopes = CatalogoEnvelopesErro::schemas();

    expect(array_keys($envelopes))
        ->toBe(array_values(CatalogoEnvelopesErro::POR_ESTADO));
});

it('mapeia os cinco códigos de erro do contrato', function (): void {
    expect(CatalogoEnvelopesErro::POR_ESTADO)->toBe([
        Response::HTTP_UNAUTHORIZED => 'ErrorNaoAutenticado',
        Response::HTTP_FORBIDDEN => 'ErrorSemPermissao',
        Response::HTTP_NOT_FOUND => 'ErrorNaoEncontrado',
        Response::HTTP_UNPROCESSABLE_ENTITY => 'ErrorValidacao',
        Response::HTTP_TOO_MANY_REQUESTS => 'ErrorDemasiadosPedidos',
    ]);
});

it('descreve cada envelope com descrição, estado, detalhe e comErros', function (): void {
    foreach (CatalogoEnvelopesErro::schemas() as $nome => $definicao) {
        expect($definicao)->toHaveKeys(['descricao', 'estado', 'detalhe', 'comErros'])
            ->and($definicao['descricao'])->not->toBeEmpty()
            ->and($definicao['detalhe'])->not->toBeEmpty()
            ->and(CatalogoEnvelopesErro::POR_ESTADO[$definicao['estado']])->toBe($nome);
    }
});

it('só declara o campo errors no envelope de validação', function (): void {
    $envelopesComErros = array_keys(array_filter(
        CatalogoEnvelopesErro::schemas(),
        fn (array $definicao): bool => $definicao['comErros'],
    ));

    expect($envelopesComErros)->toBe(['ErrorValidacao']);
});

it('prefixa todos os envelopes com Error, que é o que constrói a união ApiError no frontend', function (): void {
    expect(array_keys(CatalogoEnvelopesErro::schemas()))->each->toStartWith('Error');
});

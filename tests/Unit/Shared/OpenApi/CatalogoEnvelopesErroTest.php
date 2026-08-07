<?php

declare(strict_types=1);

use App\Shared\OpenApi\CatalogoEnvelopesErro;
use Illuminate\Http\Response;

it('define os 8 envelopes do contrato', function (): void {
    expect(array_keys(CatalogoEnvelopesErro::schemas()))->toBe([
        'ErrorNaoAutenticado',
        'ErrorSemPermissao',
        'ErrorNaoEncontrado',
        'ErrorValidacao',
        'ErrorDemasiadosPedidos',
        'ErrorTransicaoInvalida',
        'ErrorDocumentoDuplicado',
        'ErrorAgrupamentoInvalido',
    ]);
});

/**
 * `POR_ESTADO` é o envelope que o handler genérico produz para cada código; os de
 * domínio partilham o 422 com a validação e são declarados por endpoint, não por
 * código de estado — daí ficarem de fora deste mapa.
 */
it('mapeia por estado apenas os envelopes do handler genérico', function (): void {
    expect(array_values(CatalogoEnvelopesErro::POR_ESTADO))
        ->each->toBeIn(array_keys(CatalogoEnvelopesErro::schemas()))
        ->and(array_values(CatalogoEnvelopesErro::POR_ESTADO))->not->toContain('ErrorTransicaoInvalida', 'ErrorDocumentoDuplicado', 'ErrorAgrupamentoInvalido');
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
            ->and($definicao['detalhe'])->not->toBeEmpty();

        // Nos envelopes do handler genérico, o estado tem de apontar de volta ao envelope.
        if (in_array($nome, CatalogoEnvelopesErro::POR_ESTADO, true)) {
            expect(CatalogoEnvelopesErro::POR_ESTADO[$definicao['estado']])->toBe($nome);
        }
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

<?php

declare(strict_types=1);

use App\Features\Documento\DocumentoResource;
use App\Shared\OpenApi\EnvelopeDados;
use Dedoc\Scramble\Support\Type\ObjectType;

it('embrulha o recurso num tipo genérico com nome próprio', function (): void {
    $recurso = new ObjectType(DocumentoResource::class);
    $envelope = EnvelopeDados::envolver($recurso);

    expect($envelope->name)->toBe(EnvelopeDados::class)
        ->and($envelope->templateTypes)->toBe([$recurso]);
});

/**
 * O envelope embrulha um Resource, cujo schema depende das relações que a análise de
 * eager-load encontrou carregadas — algo que a representação textual do tipo não
 * mostra. O `TypeTransformer` exclui os Resources da sua cache por causa disso, e o
 * envelope tem de herdar a exclusão: sem ela, todas as respostas do mesmo Resource
 * apontariam para a primeira forma resolvida, sem erro nenhum.
 *
 * A exclusão faz-se por um atributo fora da lista que o `shouldCache()` tolera.
 */
it('marca o envelope como não-cacheável, para as variantes do recurso não colapsarem', function (): void {
    $atributosToleradosPelaCache = ['docNode', 'format', 'file', 'line'];

    $atributosProprios = array_diff_key(
        EnvelopeDados::envolver(new ObjectType(DocumentoResource::class))->attributes(),
        array_flip($atributosToleradosPelaCache),
    );

    expect($atributosProprios)->not->toBeEmpty();
});

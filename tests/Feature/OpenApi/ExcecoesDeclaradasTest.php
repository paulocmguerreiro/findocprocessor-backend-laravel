<?php

declare(strict_types=1);

use App\Shared\OpenApi\CatalogoEnvelopesErro;
use App\Shared\OpenApi\RespostaErroDominio;
use Illuminate\Support\Facades\Route;

/**
 * Requisito 6 — toda a subclasse de `DomainException` aparece em pelo menos uma
 * declaração `#[RespostaErroDominio]` de Controller.
 *
 * É a formulação fraca-mas-robusta decidida na Spec (questão 4). A estrita — seguir
 * o `@throws` da Action até ao Controller que a invoca — não é expressável em `arch()`
 * e seria frágil ao ponto de acabar desligada; esta apanha o caso que interessa: uma
 * exceção de domínio nova que ninguém declarou no contrato.
 *
 * @return list<class-string<DomainException>>
 */
function excecoesDeDominioDoProjeto(): array
{
    $raiz = dirname(__DIR__, 3).'/app';
    $encontradas = [];

    /** @var SplFileInfo $ficheiro */
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz)) as $ficheiro) {
        if ($ficheiro->getExtension() !== 'php') {
            continue;
        }

        $classe = 'App\\'.str_replace(
            ['/', '.php'],
            ['\\', ''],
            mb_substr($ficheiro->getPathname(), mb_strlen($raiz.'/')),
        );

        if (class_exists($classe) && is_subclass_of($classe, DomainException::class)) {
            $encontradas[] = $classe;
        }
    }

    sort($encontradas);

    return $encontradas;
}

/**
 * Exceções declaradas por `#[RespostaErroDominio]` em qualquer método de Controller
 * servido pela API.
 *
 * @return list<string>
 */
function excecoesDeclaradasNosControllers(): array
{
    $declaradas = [];

    foreach (Route::getRoutes()->getRoutes() as $rota) {
        $controlador = $rota->getControllerClass();
        $acao = $rota->getActionMethod();

        if ($controlador === null || ! method_exists($controlador, $acao)) {
            continue;
        }

        foreach (new ReflectionMethod($controlador, $acao)->getAttributes(RespostaErroDominio::class) as $atributo) {
            $declaradas[] = $atributo->newInstance()->excecao;
        }
    }

    return array_values(array_unique($declaradas));
}

it('encontra as exceções de domínio do projeto', function (): void {
    expect(excecoesDeDominioDoProjeto())->not->toBeEmpty();
});

it('declara no contrato toda a exceção de domínio do projeto', function (): void {
    $porDeclarar = array_values(array_diff(
        excecoesDeDominioDoProjeto(),
        excecoesDeclaradasNosControllers(),
    ));

    expect($porDeclarar)->toBeEmpty();
});

it('não declara nenhuma exceção que não seja de domínio', function (): void {
    $foraDoDominio = array_values(array_diff(
        excecoesDeclaradasNosControllers(),
        excecoesDeDominioDoProjeto(),
    ));

    expect($foraDoDominio)->toBeEmpty();
});

it('dá envelope no catálogo a toda a exceção de domínio', function (): void {
    foreach (excecoesDeDominioDoProjeto() as $excecao) {
        $envelope = CatalogoEnvelopesErro::obterNomeEnvelopeDaExcecao($excecao);

        expect(schemasDoContrato())->toHaveKey($envelope);
    }
});

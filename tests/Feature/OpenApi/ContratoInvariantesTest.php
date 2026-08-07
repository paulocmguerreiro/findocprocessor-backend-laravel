<?php

declare(strict_types=1);

use App\Shared\OpenApi\CatalogoEnvelopesErro;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Invariantes do documento OpenAPI gerado a partir do código.
 *
 * Asseveram-se sobre o documento gerado em memória, não sobre o `openapi.yaml`
 * commitado — o alinhamento entre os dois é responsabilidade do
 * `openapi:gerar --verificar` (ver `GerarOpenApiCommandTest`).
 */
it('não deixa nenhum requestBody inline — todos referenciam um schema nomeado', function (): void {
    $inline = [];

    foreach (operacoesDoContrato() as $entrada) {
        $corpo = $entrada['operacao']['requestBody'] ?? null;

        if (! is_array($corpo)) {
            continue;
        }

        foreach (schemasDoCorpo($corpo) as $tipoMedia => $schema) {
            if ($schema === null || ! isset($schema['$ref'])) {
                $inline[] = strtoupper($entrada['metodo']).' '.$entrada['caminho'].' ('.$tipoMedia.')';
            }
        }
    }

    expect($inline)->toBeEmpty();
});

it('não deixa nenhuma resposta 2xx com corpo sem schema', function (): void {
    $semSchema = [];

    foreach (operacoesDoContrato() as $entrada) {
        foreach (respostasDaOperacao($entrada['operacao']) as $codigo => $resposta) {
            if (! str_starts_with((string) $codigo, '2') || ! isset($resposta['content'])) {
                continue;
            }

            foreach (schemasDoCorpo($resposta) as $tipoMedia => $schema) {
                if ($schema === null || $schema === []) {
                    $semSchema[] = strtoupper($entrada['metodo']).' '.$entrada['caminho'].' '.$codigo.' ('.$tipoMedia.')';
                }
            }
        }
    }

    expect($semSchema)->toBeEmpty();
});

it('regista os envelopes de erro em components.schemas', function (): void {
    expect(array_keys(schemasDoContrato()))
        ->toContain(...array_keys(CatalogoEnvelopesErro::schemas()));
});

it('nunca regista envelopes em components.responses, que o gerador de tipos do frontend não lê', function (): void {
    $componentes = contratoOpenApiGerado()['components'] ?? [];
    $respostas = is_array($componentes) ? ($componentes['responses'] ?? []) : [];

    expect($respostas)->toBeEmpty();
});

it('liga cada resposta de erro ao envelope nomeado do catálogo', function (): void {
    $desligadas = [];

    foreach (operacoesDoContrato() as $entrada) {
        foreach (respostasDaOperacao($entrada['operacao']) as $codigo => $resposta) {
            $nomeEsperado = CatalogoEnvelopesErro::POR_ESTADO[(int) $codigo] ?? null;

            if ($nomeEsperado === null) {
                continue;
            }

            $referencias = array_map(
                fn (?array $schema): mixed => $schema['$ref'] ?? null,
                schemasDoCorpo($resposta),
            );

            if (! in_array('#/components/schemas/'.$nomeEsperado, $referencias, true)) {
                $desligadas[] = strtoupper($entrada['metodo']).' '.$entrada['caminho'].' '.$codigo;
            }
        }
    }

    expect($desligadas)->toBeEmpty();
});

it('declara 429 em toda a rota com middleware throttle', function (): void {
    $semDeclaracao = [];

    foreach (operacoesDoContrato() as $entrada) {
        if (! rotaEstaSobThrottle($entrada['caminho'], $entrada['metodo'])) {
            continue;
        }

        if (! array_key_exists('429', respostasDaOperacao($entrada['operacao']))) {
            $semDeclaracao[] = strtoupper($entrada['metodo']).' '.$entrada['caminho'];
        }
    }

    expect($semDeclaracao)->toBeEmpty();
});

it('não declara 429 em rotas sem throttle', function (): void {
    $aMais = [];

    foreach (operacoesDoContrato() as $entrada) {
        if (rotaEstaSobThrottle($entrada['caminho'], $entrada['metodo'])) {
            continue;
        }

        if (array_key_exists('429', respostasDaOperacao($entrada['operacao']))) {
            $aMais[] = strtoupper($entrada['metodo']).' '.$entrada['caminho'];
        }
    }

    expect($aMais)->toBeEmpty();
});

it('não declara 422 em operações sem entrada validável', function (): void {
    $sobredeclaradas = [];

    foreach (operacoesDoContrato() as $entrada) {
        $temCorpo = isset($entrada['operacao']['requestBody']);
        $parametros = $entrada['operacao']['parameters'] ?? [];
        $temQuery = collect(is_array($parametros) ? $parametros : [])
            ->contains(fn (mixed $parametro): bool => is_array($parametro) && ($parametro['in'] ?? null) === 'query');

        if ($temCorpo || $temQuery) {
            continue;
        }

        if (array_key_exists('422', respostasDaOperacao($entrada['operacao']))) {
            $sobredeclaradas[] = strtoupper($entrada['metodo']).' '.$entrada['caminho'];
        }
    }

    expect($sobredeclaradas)->toBeEmpty();
});

/**
 * O gerador põe a primeira linha do docblock do método em `summary`; exigir esse
 * campo é exigir que o método tenha docblock, que é a regra que se quer guardar.
 */
it('não deixa nenhuma operação sem descrição', function (): void {
    $semDescricao = [];

    foreach (operacoesDoContrato() as $entrada) {
        $descricao = $entrada['operacao']['summary'] ?? '';

        if (! is_string($descricao) || trim($descricao) === '') {
            $semDescricao[] = strtoupper($entrada['metodo']).' '.$entrada['caminho'];
        }
    }

    expect($semDescricao)->toBeEmpty();
});

it('nomeia todos os schemas em ^[A-Za-z][A-Za-z0-9]*$, sem o que a colisão de basename é silenciosa', function (): void {
    expect(array_keys(schemasDoContrato()))->each->toMatch('/^[A-Za-z][A-Za-z0-9]*$/');
});

it('exige bearerAuth nas rotas autenticadas e deixa o login explicitamente público', function (): void {
    $operacoesPorRota = collect(operacoesDoContrato())
        ->keyBy(fn (array $entrada): string => strtoupper($entrada['metodo']).' '.$entrada['caminho']);

    expect($operacoesPorRota->get('POST /auth/login')['operacao']['security'] ?? null)->toBe([])
        ->and($operacoesPorRota->get('GET /documentos')['operacao']['security'] ?? 'ausente')->toBe('ausente');

    $seguranca = contratoOpenApiGerado()['security'] ?? [];
    expect($seguranca)->toBe([['bearerAuth' => []]]);
});

/**
 * Middleware `throttle:` da rota Laravel correspondente a uma operação do contrato.
 *
 * O contrato serve o prefixo `api` como servidor, pelo que os caminhos vêm sem ele.
 */
function rotaEstaSobThrottle(string $caminho, string $metodo): bool
{
    $uri = 'api/'.ltrim($caminho, '/');

    foreach (Route::getRoutes()->getRoutes() as $rota) {
        if ($rota->uri() !== $uri || ! in_array(strtoupper($metodo), $rota->methods(), true)) {
            continue;
        }

        foreach ($rota->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && Str::startsWith($middleware, 'throttle:')) {
                return true;
            }
        }
    }

    return false;
}

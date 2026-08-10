<?php

declare(strict_types=1);

use App\Shared\OpenApi\CatalogoEnvelopesErro;
use App\Shared\OpenApi\RespostaErroDominio;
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

/**
 * Espelho da invariante do `requestBody`, do lado das respostas. Um envelope inline
 * repete-se em cada resposta e não tem nome: o gerador de tipos do frontend só cria
 * um modelo por schema nomeado, pelo que o tipo do envelope ficaria espalhado por
 * dezenas de definições anónimas.
 *
 * Só se exige de `application/json` — o corpo binário do download é um
 * `string/format: binary`, que não é um recurso a que se possa dar nome.
 */
it('não deixa nenhuma resposta 2xx em JSON inline — todas referenciam um schema nomeado', function (): void {
    $inline = [];

    foreach (operacoesDoContrato() as $entrada) {
        foreach (respostasDaOperacao($entrada['operacao']) as $codigo => $resposta) {
            if (! str_starts_with((string) $codigo, '2')) {
                continue;
            }

            $corpoJson = normalizarNoDoContrato($resposta['content'] ?? null)['application/json'] ?? null;
            $schema = normalizarNoDoContrato($corpoJson)['schema'] ?? null;

            if ($schema !== null && ! isset(normalizarNoDoContrato($schema)['$ref'])) {
                $inline[] = strtoupper($entrada['metodo']).' '.$entrada['caminho'].' '.$codigo;
            }
        }
    }

    expect($inline)->toBeEmpty();
});

/**
 * O contrário do que a promoção pretende: uma operação que redefine, tal e qual, uma
 * forma que já tem nome público em `components.parameters`.
 *
 * A comparação é pela forma completa e não pelo nome do parâmetro, porque o mesmo
 * nome pode ter formas legitimamente diferentes: o `estado` das listagens com
 * SoftDelete filtra por `FiltroEstadoRegisto`, o de `documentos.index` por
 * `EstadoDocumento`, e só o primeiro é partilhado.
 */
it('não deixa inline nenhum query param já promovido a components.parameters', function (): void {
    $componentes = normalizarNoDoContrato(contratoOpenApiGerado()['components'] ?? null);
    $promovidos = array_map(
        fn (mixed $definicao): string => json_encode(normalizarNoDoContrato($definicao), JSON_THROW_ON_ERROR),
        array_values(normalizarNoDoContrato($componentes['parameters'] ?? null)),
    );

    $redefinidos = [];

    foreach (operacoesDoContrato() as $entrada) {
        foreach (normalizarNoDoContrato($entrada['operacao']['parameters'] ?? null) as $parametro) {
            $parametro = normalizarNoDoContrato($parametro);

            if (in_array(json_encode($parametro, JSON_THROW_ON_ERROR), $promovidos, true)) {
                $nomeQueryParam = $parametro['name'] ?? '?';
                $redefinidos[] = strtoupper($entrada['metodo']).' '.$entrada['caminho'].' → '.(is_string($nomeQueryParam) ? $nomeQueryParam : '?');
            }
        }
    }

    expect($promovidos)->not->toBeEmpty()
        ->and($redefinidos)->toBeEmpty();
});

/**
 * O `gen-models.mjs` do frontend decide `errors.ts` vs `.model.ts` pelo prefixo do
 * nome: um schema de recurso batizado `Error*` iria parar ao ficheiro errado.
 */
it('reserva o prefixo Error aos envelopes de erro', function (): void {
    $comPrefixoError = array_values(array_filter(
        array_keys(schemasDoContrato()),
        fn (string $nome): bool => str_starts_with($nome, 'Error'),
    ));

    expect($comPrefixoError)->toEqualCanonicalizing(array_keys(CatalogoEnvelopesErro::schemas()));
});

/**
 * O `TypeTransformer` do gerador guarda em cache o schema de cada tipo, mas exclui
 * dessa cache os `JsonResource`, porque a forma de um Resource depende das relações
 * que a análise de eager-load encontrou carregadas — e isso não aparece na
 * representação textual do tipo. O envelope embrulha um Resource e herda a exclusão
 * (ver `EnvelopeDados::MARCA_SEM_CACHE`).
 *
 * Sem ela, todas as respostas do mesmo Resource colapsam na primeira forma resolvida:
 * sem erro nenhum, e com o contrato a prometer campos obrigatórios que a resposta não
 * traz — ou a omitir os que traz. Este teste fixa as duas formas que hoje coexistem.
 */
it('mantém distintas as variantes de eager-load do mesmo recurso', function (string $operacao, string $envelope): void {
    expect(obterEnvelopeDaRespostaDeSucesso($operacao))->toBe($envelope);
})->with([
    'documento sem relações carregadas' => ['documento.upload', 'EnvelopeDocumento'],
    'documento reprocessado' => ['documento.reprocessar', 'EnvelopeDocumento'],
    'documento com relações carregadas' => ['documentos.show', 'EnvelopeDocumentoComRelacoes'],
    'documento atualizado' => ['documentos.update', 'EnvelopeDocumentoComRelacoes'],
    'documento criado manualmente' => ['documentos.store', 'EnvelopeDocumentoComRelacoes'],
    'tipo de documento sem categoria carregada' => ['tipos-documento.show', 'EnvelopeTipoDocumento'],
    'tipo de documento com categoria carregada' => ['tipos-documento.store', 'EnvelopeTipoDocumentoComRelacoes'],
]);

it('regista os envelopes de erro em components.schemas', function (): void {
    expect(array_keys(schemasDoContrato()))
        ->toContain(...array_keys(CatalogoEnvelopesErro::schemas()));
});

it('nunca regista envelopes em components.responses, que o gerador de tipos do frontend não lê', function (): void {
    $componentes = contratoOpenApiGerado()['components'] ?? [];
    $respostas = is_array($componentes) ? ($componentes['responses'] ?? []) : [];

    expect($respostas)->toBeEmpty();
});

/**
 * Toda a resposta de erro referencia envelopes do catálogo — nunca a forma por
 * omissão do Laravel (`{message, errors}`), que não é o que a app devolve.
 *
 * O 422 dos endpoints com erro de domínio é um `anyOf`; cada alternativa é
 * verificada por si, e o estado declarado no catálogo tem de bater com o da
 * resposta (senão um envelope 404 poderia estar pendurado num 422).
 */
it('liga cada resposta de erro a envelopes do catálogo com o estado correspondente', function (): void {
    $envelopes = CatalogoEnvelopesErro::schemas();
    $estadosComEnvelope = array_keys(CatalogoEnvelopesErro::POR_ESTADO);
    $desligadas = [];

    foreach (operacoesDoContrato() as $entrada) {
        foreach (respostasDaOperacao($entrada['operacao']) as $codigo => $resposta) {
            if (! in_array((int) $codigo, $estadosComEnvelope, true)) {
                continue;
            }

            $rotulo = strtoupper($entrada['metodo']).' '.$entrada['caminho'].' '.$codigo;

            foreach (schemasDoCorpo($resposta) as $schema) {
                $referencias = referenciasDoSchema(normalizarNoDoContrato($schema));

                if ($referencias === []) {
                    $desligadas[] = $rotulo.' (sem referência a envelope)';
                }

                foreach ($referencias as $nome) {
                    if (($envelopes[$nome]['estado'] ?? null) !== (int) $codigo) {
                        $desligadas[] = $rotulo.' → '.$nome;
                    }
                }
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

it('não declara 422 em operações sem entrada validável nem erro de domínio', function (): void {
    $sobredeclaradas = [];

    foreach (operacoesDoContrato() as $entrada) {
        $temCorpo = isset($entrada['operacao']['requestBody']);
        $temQuery = collect(parametrosDaOperacao($entrada['operacao']))
            ->contains(fn (array $parametro): bool => ($parametro['in'] ?? null) === 'query');

        if ($temCorpo || $temQuery || excecoesDeDominioDeclaradas($entrada['caminho'], $entrada['metodo']) !== []) {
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

/**
 * Sem enums nomeados o frontend não consegue gerar os `*_VALUES` com verificação
 * de exaustividade: um `enum` inline repete-se em cada uso e não tem nome.
 *
 * Os cabeçalhos de resposta ficam de fora — o `Transfer-Encoding: chunked` é uma
 * constante do protocolo HTTP, não um enum de domínio.
 */
it('não deixa nenhum enum inline nas operações — todos são schemas nomeados', function (): void {
    expect(localizarEnumsInline(normalizarNoDoContrato(contratoOpenApiGerado()['paths'] ?? null), 'paths'))
        ->toBeEmpty();
});

it('não deixa nenhum enum inline aninhado nos schemas nomeados', function (): void {
    $inline = [];

    foreach (schemasDoContrato() as $nome => $schema) {
        // O `enum` na raiz de um schema de enum nomeado é precisamente o que se quer.
        unset($schema['enum']);

        $inline = [...$inline, ...localizarEnumsInline($schema, 'schemas/'.$nome)];
    }

    expect($inline)->toBeEmpty();
});

it('nomeia todos os schemas em ^[A-Za-z][A-Za-z0-9]*$, sem o que a colisão de basename é silenciosa', function (): void {
    expect(array_keys(schemasDoContrato()))->each->toMatch('/^[A-Za-z][A-Za-z0-9]*$/');
});

/**
 * Requisito 1, lado do contrato. Um FormRequest ou Resource exposto sem `#[SchemaName]`
 * herda o `class_basename()` — e é exatamente isso que este teste apanha. Ao contrário
 * do ArchTest, não precisa de saber quais estão expostos: se não está exposto, não
 * aparece aqui.
 */
it('não deixa nenhum nome de schema herdado do basename da classe PHP', function (): void {
    $herdados = array_values(array_filter(
        array_keys(schemasDoContrato()),
        fn (string $nome): bool => str_ends_with($nome, 'Request') || str_ends_with($nome, 'Resource'),
    ));

    expect($herdados)->toBeEmpty();
});

/**
 * Requisito 2, lado do contrato: o nome interno é `<Acao><Feature>Request`, o público
 * é `Pedido<Acao><Feature>`. Só os schemas de corpo de pedido seguem esta convenção —
 * os de resposta usam o nome do recurso.
 */
it('prefixa com Pedido todo o schema de corpo de pedido', function (): void {
    $semPrefixo = [];

    foreach (operacoesDoContrato() as $entrada) {
        $corpo = normalizarNoDoContrato($entrada['operacao']['requestBody'] ?? null);

        foreach (schemasDoCorpo($corpo) as $schema) {
            foreach (referenciasDoSchema(normalizarNoDoContrato($schema)) as $nome) {
                if (! str_starts_with($nome, 'Pedido')) {
                    $semPrefixo[] = strtoupper($entrada['metodo']).' '.$entrada['caminho'].' → '.$nome;
                }
            }
        }
    }

    expect($semPrefixo)->toBeEmpty();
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
 * Parâmetros de uma operação, com as referências a `components.parameters` resolvidas.
 *
 * Sem resolver, uma operação cujos query params foram todos promovidos parecia não ter
 * entrada validável nenhuma.
 *
 * @param  array<array-key, mixed>  $operacao
 * @return list<array<array-key, mixed>>
 */
function parametrosDaOperacao(array $operacao): array
{
    $componentes = normalizarNoDoContrato(contratoOpenApiGerado()['components'] ?? null);
    $catalogo = normalizarNoDoContrato($componentes['parameters'] ?? null);
    $parametros = [];

    foreach (normalizarNoDoContrato($operacao['parameters'] ?? null) as $parametro) {
        $referencia = normalizarNoDoContrato($parametro)['$ref'] ?? null;

        $parametros[] = is_string($referencia)
            ? normalizarNoDoContrato($catalogo[class_basename($referencia)] ?? null)
            : normalizarNoDoContrato($parametro);
    }

    return $parametros;
}

/**
 * Nome do schema referenciado pela resposta de sucesso (2xx com corpo) de uma operação.
 */
function obterEnvelopeDaRespostaDeSucesso(string $operationId): ?string
{
    foreach (operacoesDoContrato() as $entrada) {
        if (($entrada['operacao']['operationId'] ?? null) !== $operationId) {
            continue;
        }

        foreach (respostasDaOperacao($entrada['operacao']) as $codigo => $resposta) {
            if (! str_starts_with((string) $codigo, '2')) {
                continue;
            }

            foreach (schemasDoCorpo($resposta) as $schema) {
                $referencia = normalizarNoDoContrato($schema)['$ref'] ?? null;

                if (is_string($referencia)) {
                    return class_basename($referencia);
                }
            }
        }
    }

    return null;
}

/**
 * Exceções de domínio declaradas por `#[RespostaErroDominio]` no Controller da rota.
 *
 * @return list<string>
 */
function excecoesDeDominioDeclaradas(string $caminho, string $metodo): array
{
    $uri = 'api/'.ltrim($caminho, '/');

    foreach (Route::getRoutes()->getRoutes() as $rota) {
        if ($rota->uri() !== $uri || ! in_array(strtoupper($metodo), $rota->methods(), true)) {
            continue;
        }

        $controlador = $rota->getControllerClass();
        $acao = $rota->getActionMethod();

        if ($controlador === null || ! method_exists($controlador, $acao)) {
            return [];
        }

        return array_map(
            fn (ReflectionAttribute $atributo): string => $atributo->newInstance()->excecao,
            new ReflectionMethod($controlador, $acao)->getAttributes(RespostaErroDominio::class),
        );
    }

    return [];
}

/**
 * Caminhos, dentro de um nó do contrato, onde aparece um `enum` inline.
 *
 * @param  array<array-key, mixed>  $no
 * @return list<string>
 */
function localizarEnumsInline(array $no, string $caminho): array
{
    $encontrados = [];

    foreach ($no as $chave => $valor) {
        // Constantes do protocolo HTTP, não enums de domínio.
        if ($chave === 'headers') {
            continue;
        }

        if ($chave === 'enum' && is_array($valor)) {
            $encontrados[] = $caminho;

            continue;
        }

        if (is_array($valor)) {
            $encontrados = [...$encontrados, ...localizarEnumsInline($valor, $caminho.'/'.$chave)];
        }
    }

    return $encontrados;
}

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

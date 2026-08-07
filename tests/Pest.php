<?php

declare(strict_types=1);

use App\Models\User;
use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;
use Illuminate\Http\Response;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Unit');

// Test Impact Analysis (Pest 5): acelera o loop de desenvolvimento local
// (`pest`, `pest --filter`) reproduzindo de cache os testes não afectados.
// - `->locally()`: nunca activo no CI.
// - Os gates do `composer test` passam `--no-tia` (arch, type-coverage,
//   coverage) para permanecerem determinísticos — o TIA reproduz de cache e
//   falsearia a medição de cobertura de `--min=100`.
pest()->tia()->locally();

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function criarAdmin(): User
{
    $utilizador = User::factory()->create();
    $utilizador->assignRole('admin');

    return $utilizador;
}

function criarUtilizador(): User
{
    $utilizador = User::factory()->create();
    $utilizador->assignRole('utilizador');

    return $utilizador;
}

function criarEAutenticarAdmin(): User
{
    $utilizador = criarAdmin();
    Sanctum::actingAs($utilizador, ['api']);

    return $utilizador;
}

function criarEAutenticarUtilizador(): User
{
    $utilizador = criarUtilizador();
    Sanctum::actingAs($utilizador, ['api']);

    return $utilizador;
}

function criarEAutenticarSemRole(): User
{
    $utilizador = User::factory()->create();
    Sanctum::actingAs($utilizador, ['api']);

    return $utilizador;
}

/**
 * Utilizador autenticado, tipado como User (não `?Authenticatable`).
 *
 * `auth()->user()` devolve `?Authenticatable`; nos testes já autenticados este
 * helper resolve o modelo concreto e falha explicitamente se não houver sessão.
 */
function utilizadorAutenticado(): User
{
    return User::query()->findOrFail(auth()->id());
}

/**
 * Acesso tipado a um bloco de propriedades de uma Activity (`attributes`/`old`).
 *
 * A coluna `properties` do spatie/activitylog é uma Collection não tipada e
 * `->get()` devolve `mixed`; este helper devolve sempre um array de chaves para
 * poder ser indexado/asserido sem `mixed` a propagar-se pelos testes.
 *
 * @return array<string, mixed>
 */
function propriedadesAtividade(Activity $atividade, string $bloco): array
{
    $propriedades = $atividade->properties?->get($bloco);

    return is_array($propriedades) ? $propriedades : [];
}

/**
 * Extrai uma lista de um payload JSON de resposta, tipada como array.
 *
 * `TestResponse::json()` devolve `mixed`; este helper garante um array
 * (reindexado) para não propagar `mixed` por acessos de lista nos testes.
 *
 * @param  TestResponse<Response>  $resposta
 * @return list<mixed>
 */
function jsonLista(TestResponse $resposta, string $chave): array
{
    $valor = $resposta->json($chave);

    return is_array($valor) ? array_values($valor) : [];
}

/**
 * Como jsonLista, mas mantém apenas os valores string — para comparações e
 * operações (`array_intersect`, etc.) que exigem valores castáveis a string.
 *
 * @param  TestResponse<Response>  $resposta
 * @return list<string>
 */
function jsonListaStrings(TestResponse $resposta, string $chave): array
{
    return array_values(array_filter(jsonLista($resposta, $chave), is_string(...)));
}

/**
 * Devolve o valor do parâmetro `cursor` no link `links.next` de uma resposta
 * paginada por cursor — string vazia se não existir.
 *
 * @param  TestResponse<Response>  $resposta
 */
function cursorSeguinte(TestResponse $resposta): string
{
    $proximo = $resposta->json('links.next');
    $query = is_string($proximo) ? parse_url($proximo, PHP_URL_QUERY) : null;
    parse_str(is_string($query) ? $query : '', $parametros);
    $cursor = $parametros['cursor'] ?? '';

    return is_string($cursor) ? $cursor : '';
}

/**
 * Localiza, num bloco de lista JSON, o item cujo `id` corresponde, devolvendo-o
 * como array tipado (vazio se não encontrado).
 *
 * @param  TestResponse<Response>  $resposta
 * @return array<string, mixed>
 */
function itemPorId(TestResponse $resposta, string $chave, string $id): array
{
    foreach (jsonLista($resposta, $chave) as $item) {
        if (is_array($item) && ($item['id'] ?? null) === $id) {
            return $item;
        }
    }

    return [];
}

/**
 * Documento OpenAPI gerado a partir do código, em memória.
 *
 * É a mesma geração que `php artisan openapi:gerar` escreve em disco — os testes
 * de contrato asseveram invariantes sobre o documento, não sobre o ficheiro
 * commitado, para não dependerem da ordem das tarefas nem do estado do repo.
 * A geração analisa todas as rotas e é cara; como é determinística (RNF-03),
 * memoiza-se por processo.
 *
 * @return array<array-key, mixed>
 */
function contratoOpenApiGerado(): array
{
    static $contrato = null;

    $contrato ??= normalizarNoDoContrato(
        app(Generator::class)(Scramble::getGeneratorConfig(Scramble::DEFAULT_API)),
    );

    return $contrato;
}

/**
 * Nó do documento OpenAPI, tipado como array.
 *
 * O documento é uma estrutura JSON sem classe própria: qualquer descida propaga
 * `mixed`. Este helper faz a única narrowing necessária, uma vez, e as chaves
 * ficam `array-key` porque os códigos de estado (`200`, `422`) são numéricos.
 *
 * @return array<array-key, mixed>
 */
function normalizarNoDoContrato(mixed $noDoContrato): array
{
    return is_array($noDoContrato) ? $noDoContrato : [];
}

/**
 * Operações do contrato, achatadas em lista com o caminho e o método HTTP.
 *
 * @return list<array{caminho: string, metodo: string, operacao: array<array-key, mixed>}>
 */
function operacoesDoContrato(): array
{
    $operacoes = [];

    foreach (normalizarNoDoContrato(contratoOpenApiGerado()['paths'] ?? null) as $caminho => $metodos) {
        foreach (normalizarNoDoContrato($metodos) as $metodo => $operacao) {
            if (is_array($operacao)) {
                $operacoes[] = [
                    'caminho' => (string) $caminho,
                    'metodo' => (string) $metodo,
                    'operacao' => $operacao,
                ];
            }
        }
    }

    return $operacoes;
}

/**
 * Schemas nomeados do contrato (`components.schemas`).
 *
 * @return array<array-key, array<array-key, mixed>>
 */
function schemasDoContrato(): array
{
    $componentes = normalizarNoDoContrato(contratoOpenApiGerado()['components'] ?? null);
    $schemas = [];

    foreach (normalizarNoDoContrato($componentes['schemas'] ?? null) as $nome => $schema) {
        if (is_array($schema)) {
            $schemas[$nome] = $schema;
        }
    }

    return $schemas;
}

/**
 * Respostas de uma operação do contrato, indexadas pelo código de estado.
 *
 * @param  array<array-key, mixed>  $operacao
 * @return array<array-key, array<array-key, mixed>>
 */
function respostasDaOperacao(array $operacao): array
{
    $respostas = [];

    foreach (normalizarNoDoContrato($operacao['responses'] ?? null) as $codigo => $resposta) {
        if (is_array($resposta)) {
            $respostas[$codigo] = $resposta;
        }
    }

    return $respostas;
}

/**
 * Schemas de corpo (`content.<tipo>.schema`) de um `requestBody` ou de uma resposta.
 *
 * @param  array<array-key, mixed>  $corpo
 * @return array<array-key, array<array-key, mixed>|null>
 */
function schemasDoCorpo(array $corpo): array
{
    $schemas = [];

    foreach (normalizarNoDoContrato($corpo['content'] ?? null) as $tipoMedia => $media) {
        $schema = normalizarNoDoContrato($media)['schema'] ?? null;
        $schemas[$tipoMedia] = is_array($schema) ? $schema : null;
    }

    return $schemas;
}

/**
 * Propriedade de um schema nomeado do contrato (`components.schemas.<nome>.properties.<campo>`).
 *
 * @return array<array-key, mixed>
 */
function propriedadeDoSchema(string $nomeSchema, string $campo): array
{
    $propriedades = normalizarNoDoContrato(schemasDoContrato()[$nomeSchema]['properties'] ?? null);

    return normalizarNoDoContrato($propriedades[$campo] ?? null);
}

/**
 * Nomes de schema referenciados por um schema de corpo, direto ou via `anyOf`.
 *
 * O 422 dos endpoints com erro de domínio acumula validação e domínio num `anyOf`;
 * este helper devolve os dois casos na mesma forma.
 *
 * @param  array<array-key, mixed>  $schema
 * @return list<string>
 */
function referenciasDoSchema(array $schema): array
{
    if (isset($schema['$ref']) && is_string($schema['$ref'])) {
        return [basename($schema['$ref'])];
    }

    $referencias = [];

    foreach (normalizarNoDoContrato($schema['anyOf'] ?? null) as $alternativa) {
        $referencia = normalizarNoDoContrato($alternativa)['$ref'] ?? null;

        if (is_string($referencia)) {
            $referencias[] = basename($referencia);
        }
    }

    return $referencias;
}

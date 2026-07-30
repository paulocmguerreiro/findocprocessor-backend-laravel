<?php

declare(strict_types=1);

use App\Models\User;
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

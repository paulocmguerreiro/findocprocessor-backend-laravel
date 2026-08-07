<?php

declare(strict_types=1);
use App\Console\Commands\Extracao\EtapaExtracaoCommand;
use App\Features\CategoriaDocumento\Actualizar\ActualizarCategoriaRequest;
use App\Features\CategoriaDocumento\Criar\CriarCategoriaRequest;
use App\Features\CategoriaDocumento\Listar\CampoOrdenacaoCategorias;
use App\Features\Documento\Operacoes\Reprocessar\ModoReprocessamento;
use App\Features\Documento\Pesquisa\Listar\CampoOrdenacaoDocumentos;
use App\Features\Entidade\Actualizar\ActualizarEntidadeRequest;
use App\Features\Entidade\Agrupar\InventarioReferenciasEntidadeInterface;
use App\Features\Entidade\ComFlagsEfectivosEmpresaMae;
use App\Features\Entidade\Criar\CriarEntidadeRequest;
use App\Features\Entidade\Listar\CampoOrdenacaoEntidades;
use App\Features\Role\Listar\CampoOrdenacaoRoles;
use App\Features\TipoDocumento\Actualizar\ActualizarTipoDocumentoRequest;
use App\Features\TipoDocumento\Criar\CriarTipoDocumentoRequest;
use App\Features\TipoDocumento\Listar\CampoOrdenacaoTiposDocumento;
use App\Features\Utilizador\Actualizar\ActualizarUtilizadorRequest;
use App\Features\Utilizador\Criar\CriarUtilizadorRequest;
use App\Features\Utilizador\Listar\CampoOrdenacaoUtilizadores;
use App\Http\Controllers\Controller;
use App\Infrastructure\AI\CamadaIA;
use App\Infrastructure\AI\ClienteIAInterface;
use App\Infrastructure\AI\VeredictoExtracaoIA;
use App\Infrastructure\Malware\AnalisadorMalwareInterface;
use App\Infrastructure\Malware\EstadoAnaliseMalware;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Resources\Json\JsonResource;

arch()->preset()->laravel()->ignoring(['App\Shared\Enums', 'App\Shared\Cache', 'App\Features', 'App\Shared\Exceptions', 'App\Infrastructure\Malware', 'App\Infrastructure\Extracao', 'App\Infrastructure\AI']);
arch()->preset()->security();

arch('strict types')
    ->expect('App')
    ->toUseStrictTypes();

arch('no debug functions')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

arch('controllers are final')
    ->expect('App\Http\Controllers')
    ->toBeFinal()
    ->ignoring(Controller::class);

// Enums em PHP são implicitamente final — `final enum` é syntax error.
arch('actions are final')
    ->expect('App\Features')
    ->toBeFinal()
    ->ignoring([
        CriarCategoriaRequest::class,
        ActualizarCategoriaRequest::class,
        CampoOrdenacaoCategorias::class,
        CriarEntidadeRequest::class,
        ActualizarEntidadeRequest::class,
        CampoOrdenacaoEntidades::class,
        // Interface (não é classe final) — introspecção substituível em testes.
        InventarioReferenciasEntidadeInterface::class,
        ComFlagsEfectivosEmpresaMae::class,
        CampoOrdenacaoRoles::class,
        CampoOrdenacaoDocumentos::class,
        ModoReprocessamento::class,
        CampoOrdenacaoUtilizadores::class,
        CriarUtilizadorRequest::class,
        ActualizarUtilizadorRequest::class,
        CriarTipoDocumentoRequest::class,
        ActualizarTipoDocumentoRequest::class,
        CampoOrdenacaoTiposDocumento::class,
    ]);

// Enums em PHP são implicitamente final — `final enum` é syntax error.
arch('infrastructure classes are final')
    ->expect('App\Infrastructure')
    ->toBeFinal()
    ->ignoring([AnalisadorMalwareInterface::class, EstadoAnaliseMalware::class, CamadaIA::class, VeredictoExtracaoIA::class, ClienteIAInterface::class]);

// RN-01/CA-02 (#90): todo Job de pipeline disparado a partir de uma Action de
// escrita implementa ShouldQueueAfterCommit — nunca ShouldDispatchAfterCommit
// (interface exclusiva de Events/Broadcasting, ver 04-infra/transactions.md).
arch('jobs implementam ShouldQueueAfterCommit')
    ->expect('App\Jobs')
    ->toImplement(ShouldQueueAfterCommit::class);

// O preset Laravel valida ShouldQueue + handle() em App\Jobs, mas não o sufixo — reforça
// convencoes-nomenclatura.md (tabela "Fica em inglês": Job é sufixo de padrão estrutural).
arch('jobs têm sufixo Job')
    ->expect('App\Jobs')
    ->classes()
    ->toHaveSuffix('Job');

// O preset Laravel não cobre App\Events — reforça convencoes-nomenclatura.md ("Events — sufixo
// Event obrigatório, nome no passado").
arch('events têm sufixo Event')
    ->expect('App\Events')
    ->classes()
    ->toHaveSuffix('Event');

// Convenção decidida via /ajusta-workflow (2026-07-21, ver 02-shared/convencoes-nomenclatura.md):
// substitui o prefixo Contrato<Nome> por sufixo <Nome>Interface.
arch('interfaces têm sufixo Interface')
    ->expect('App')
    ->interfaces()
    ->toHaveSuffix('Interface');

// Isenção: App\Http\Controllers e App\Console\Commands já são obrigados pelo preset Laravel a
// terminar em Controller/Command respectivamente (toda a hierarquia, incl. bases abstractas) —
// acrescentar Abstract violaria essa regra (ver nota em convencoes-nomenclatura.md).
arch('classes abstractas têm sufixo Abstract')
    ->expect('App')
    ->abstractClasses()
    ->toHaveSuffix('Abstract')
    ->ignoring([Controller::class, EtapaExtracaoCommand::class]);

// ─────────────────────────────────────────────────────────────────────────────
// Guardas de contrato — requisitos 1, 2 e 4 (ver 02-shared/contratos-por-camada.md).
//
// Os requisitos 3 e 5, e o lado-do-contrato do requisito 2 (`Pedido<Acao><Feature>`),
// não são propriedades das classes mas do documento gerado, pelo que vivem em
// `tests/Feature/OpenApi/ContratoInvariantesTest.php`.
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Ficheiros PHP sob `app/`. O `app_path()` não está disponível aqui: `ArchTest.php`
 * vive na raiz de `tests/` e não é estendido pelo `TestCase`, logo não há aplicação
 * arrancada — só o autoloader do Composer.
 *
 * @return list<string>
 */
function ficheirosPhpDaApp(string $subpasta = ''): array
{
    $raiz = dirname(__DIR__).'/app'.($subpasta === '' ? '' : '/'.$subpasta);
    $caminhos = [];

    /** @var SplFileInfo $ficheiro */
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz)) as $ficheiro) {
        if ($ficheiro->getExtension() === 'php') {
            $caminhos[] = $ficheiro->getPathname();
        }
    }

    sort($caminhos);

    return $caminhos;
}

/**
 * Classes concretas de `app/Features` que estendem uma dada base.
 *
 * O `arch()` seleciona por namespace ou por sufixo, não por hierarquia — e é a
 * hierarquia que define o que é um Resource ou um FormRequest.
 *
 * @param  class-string  $base
 * @return list<class-string>
 */
function classesDeFeatureQueEstendem(string $base): array
{
    $prefixo = dirname(__DIR__).'/app/Features/';
    $encontradas = [];

    foreach (ficheirosPhpDaApp('Features') as $caminho) {
        $classe = 'App\\Features\\'.str_replace(
            ['/', '.php'],
            ['\\', ''],
            mb_substr($caminho, mb_strlen($prefixo)),
        );

        if (class_exists($classe) && is_subclass_of($classe, $base)) {
            $encontradas[] = $classe;
        }
    }

    return $encontradas;
}

// Requisito 1 — os Resources são sempre expostos (são o corpo das respostas), pelo que
// a exigência é incondicional. Sem `#[SchemaName]` o schema herda o `class_basename()`
// e o contrato passa a prometer `CategoriaDocumentoResource` em vez de `CategoriaDocumento`.
it('todo o Resource declara #[SchemaName]', function (): void {
    $semAtributo = array_values(array_filter(
        classesDeFeatureQueEstendem(JsonResource::class),
        fn (string $classe): bool => new ReflectionClass($classe)->getAttributes(SchemaName::class) === [],
    ));

    expect($semAtributo)->toBeEmpty();
});

// Requisito 2, lado do código. O lado do contrato (`Pedido<Acao><Feature>`) é verificado
// sobre o documento gerado, onde o nome público de facto aparece.
it('todo o FormRequest tem sufixo Request', function (): void {
    $malNomeados = array_values(array_filter(
        classesDeFeatureQueEstendem(FormRequest::class),
        fn (string $classe): bool => ! str_ends_with($classe, 'Request'),
    ));

    expect($malNomeados)->toBeEmpty();
});

// Requisito 4 — `Rule::in(array_column(X::cases(), 'value'))` produz um enum inline,
// repetido em cada uso e sem nome; `Rule::enum(X::class)` produz um schema nomeado.
it('não usa Rule::in(array_column(...)) em lado nenhum de app/', function (): void {
    $ocorrencias = array_values(array_filter(
        ficheirosPhpDaApp(),
        fn (string $caminho): bool => preg_match('/Rule::in\(\s*array_column\(/', (string) file_get_contents($caminho)) === 1,
    ));

    expect($ocorrencias)->toBeEmpty();
});

# System Spec — Testing: Paralelismo, cache e concorrência real

> Mecânica de execução da suite: isolamento de cache entre workers Pest `--parallel`, exclusões do ArchTest e o padrão de testes com duas conexões MySQL reais para provar exclusão mútua.

## Cache em listagens — isolamento entre testes e entre processos paralelos

**Listagens com cache:** flush da tag no `beforeEach` — dentro do **mesmo** processo paralelo, um
paginador serializado de um teste anterior rebenta noutro (`unserialize` de objecto incompleto → 500):

```php
beforeEach(fn () => Cache::tags(['documentos'])->flush());
```

**Isolamento entre processos paralelos:** `AppServiceProvider::boot()` regista
`ParallelTesting::setUpTestCase([self::class, 'isolarCacheParalelo'])`, guardado por
`runningUnitTests()`. `AppServiceProvider::isolarCacheParalelo(int $token)` salga
`config('cache.prefix')` com o token do processo (`AppServiceProvider::prefixoCacheParalelo()`) e chama
`Cache::purge('redis')` logo a seguir. Cada processo Pest passa a escrever/ler chaves Redis sob um
prefixo próprio — sem isto, `Cache::tags([...])->flush()` de um worker apaga chaves escritas por
outro antes da asserção correr (condição de corrida intermitente em CI). O `flush()` do `beforeEach`
acima continua necessário — isola entre testes do _mesmo_ processo, papel distinto do prefixo por
processo.

**Nota sobre o hook usado:** o gancho é `ParallelTesting::setUpTestCase()`, não `setUpProcess()`
(o exemplo oficial da documentação Laravel). O Pest `--parallel` corre com o seu próprio
`WrapperRunner`, que nunca invoca `callSetUpProcessCallbacks()` — um callback registado via
`setUpProcess()` fica registado mas nunca executa nesta stack. `setUpTestCase()` é invocado
directamente por `InteractsWithTestCaseLifecycle` em cada teste, independente do runner usado.

**`APP_ENV=testing` tem de ser forçado na invocação do Pest, não só no `phpunit.xml`:**
o container `app` do `compose.yaml` define `APP_ENV: local` como variável de ambiente real do
processo (conveniência para `docker compose up` local). Essa variável popula `$_SERVER['APP_ENV']`
no arranque do PHP-CLI, e a leitura de ambiente do Laravel (`Illuminate\Support\Env`, via
`checkForSpecificEnvironmentFile()`/`detectEnvironment()`) lê `$_SERVER` — que o `<env>` do
`phpunit.xml` **não** consegue sobrepor, mesmo com `force="true"` (`force` só afecta `getenv()`/`$_ENV`,
nunca `$_SERVER`, que já está populado a partir do ambiente real do container antes do PHP arrancar).
Sem este prefixo, `config('app.env')` fica `'local'` durante toda a suite, `runningUnitTests()` fica
sempre `false`, e o `if` que regista `isolarCacheParalelo()` nunca entra — a isolação de cache entre
workers nunca dispara. Por isso os scripts `test:arch`, `test:type-coverage` e `test:coverage` do
`composer.json` prefixam `APP_ENV=testing` directamente na linha de comando (variável de shell real,
que sobrepõe a do container) — não basta o `<env>` do `phpunit.xml`. Qualquer novo script que corra
Pest fora destes três deve seguir o mesmo padrão, ou correr através de `composer test`/`composer
test:coverage`.

**Cobertura de closures registadas em hooks de framework:** código só alcançável através da
invocação indirecta de um hook (`ParallelTesting::setUpTestCase`, `Schedule::call`, etc.) não é
registado de forma fiável pelo `pcov` como coberto, mesmo quando executa de facto (confirmado por
instrumentação directa). Por isso `isolarCacheParalelo()` foi extraído para um método nomeado
`public static` — chamado directamente por um teste (`AppServiceProviderCacheIsolamentoTest.php`) —
em vez de viver dentro do closure inline. O registo em `setUpTestCase()` usa ainda um callable-array
(`[self::class, 'isolarCacheParalelo']`), não uma closure, porque o `pcov` também falha a atribuir
cobertura à _linha_ de definição de uma closure passada como argumento quando invocada indirectamente
via `Container::call()` (reflexão) — o callable-array evita esse problema por não ser um objecto
`Closure` com bytecode próprio a rastrear.

---

## ArchTest — classes não-final a excluir

Em `tests/ArchTest.php`, adicionar ao `ignoring` do `arch('actions are final')`:

- **Enums** — PHP não aceita `final enum`.
- **FormRequests não-final** — mockáveis em testes unitários de DTO (`fromRequest()`).
- **Traits** — PHP não aceita `final trait`.
- **Actions internas mockáveis** — ex. `RemoverMarcacaoEmpresaMaeAction` (mockada em testes de regra de unicidade).

---

## Testes de concorrência real (duas conexões MySQL)

Primeiro padrão do género no projecto (`tests/Feature/Features/Documento/ReivindicarDocumentoPendenteConcorrenciaTest.php`),
usado para provar exclusão mútua de `lockForUpdate()` entre dois "workers" reais.

**Problema:** a conexão de teste por omissão (`mysql`) é embrulhada numa transacção pelo
`RefreshDatabase` (`connectionsToTransact()` só inclui `database.default`) que **nunca é commitada
de facto** — é sempre revertida no fim do teste. Se se usar essa conexão como um dos dois "workers",
`beginTransaction()`/`commit()` explícitos dentro do teste tornam-se `SAVEPOINT`s aninhados: o
`commit()` não liberta o lock ao nível do motor, e o teste nunca observa a segunda conexão a
desbloquear.

**Padrão:** clonar a config da conexão `mysql` (já com o sufixo `_test_N` do paralelo aplicado) para
duas conexões novas em runtime, **nenhuma delas `mysql`**:

```php
config([
    'database.connections.mysql_teste_concorrente_a' => config('database.connections.mysql'),
    'database.connections.mysql_teste_concorrente_b' => config('database.connections.mysql'),
]);
DB::purge('mysql_teste_concorrente_a');
DB::purge('mysql_teste_concorrente_b');

$conexaoA = DB::connection('mysql_teste_concorrente_a');
$conexaoB = DB::connection('mysql_teste_concorrente_b');
```

Como nenhuma das duas está em `connectionsToTransact()`, `beginTransaction()`/`commit()` são reais.

**Dados de teste:** o registo tem de ser criado numa das conexões não-embrulhadas (ex.:
`$model->setConnection('mysql_teste_concorrente_a')->save()`), nunca via factory na conexão por
omissão — um registo criado dentro da transacção nunca commitada de `mysql` é invisível a outras
conexões (isolamento transaccional). Cuidado com FKs: relações resolvidas via `Model::factory()`
(ex.: `id_responsavel: User::factory()`) resolvem sempre na conexão por omissão — se ficarem por
commitar, bloqueiam o `FK check` da tabela dependente (`lock wait timeout`) na conexão isolada.
Definir esses campos a `null` (se nullable) evita a dependência.

**Limpeza:** dados criados fora do wrapper do `RefreshDatabase` não são revertidos automaticamente —
apagar manualmente no fim do teste (`try`/`finally`).

**Confirmar exclusão mútua:** `SET SESSION innodb_lock_wait_timeout = 1` na conexão B antes de
tentar `lockForUpdate()` sobre a mesma linha que A já bloqueou (sem commit) — B lança
`QueryException` (lock wait timeout). Depois do `commit()` de A, B consegue obter o lock.

# System Spec — Testing: Pest 5 (convenções, TIA, plugins) e pipeline de qualidade

> Convenções de configuração do Pest 5 e o gate `composer test` que corre no CI e localmente.

## Pest 5 — convenção `pest()->use()`, TIA e plugins

**Registo de traits e extensão de `TestCase`:** usar sempre a API fluente `pest()`, nunca a função
global `uses()` (idioma pré-Pest 3):

```php
// tests/Pest.php
pest()->extend(TestCase::class)->in('Feature', 'Unit');

// num ficheiro de teste
pest()->use(RefreshDatabase::class);
```

**TIA (Test Impact Analysis)** — configurado em `tests/Pest.php` com `pest()->tia()->locally()`:
reproduz de cache os testes não afectados pela última alteração, acelerando o loop local
(`pest`, `pest --filter`). Requer um driver de cobertura (Xdebug/PCOV); a baseline vive em
`~/.pest/tia/<project-key>/` (fora do repositório). `->locally()` garante que **nunca** corre no CI.

> **Os gates de `composer test` passam `--no-tia`** (`test:arch`, `test:type-coverage`,
> `test:coverage`). Sem isto, o TIA reproduz testes de cache em vez de os executar e o driver de
> cobertura não regista essas linhas — a medição de `--min=100` cai artificialmente (falso negativo).
> Regra: `composer test` é determinístico (idêntico local e CI); o TIA acelera só o `pest` directo.

**Plugins Pest 5 activos:**

| Plugin | Ligação | Efeito |
| --- | --- | --- |
| `pest-plugin-rector` | `rector.php` → `PestSetList::CODING_STYLE` | Moderniza testes e aplica matchers expressivos (`expect()` encadeado, `toBe*` dedicados). Aplicado via `composer refactor`; `test:lint` falha se houver pendências. |
| `pest-plugin-phpstan` | `phpstan.neon` → `includes: .../extension.neon` | Ensina o PHPStan a API funcional do Pest (`it()`/`test()`/`expect()`/closures). Os `tests/` **estão** em `paths` e são analisados ao nível 9 (ver "PHPStan sobre `tests/`"). |
| `pest-plugin-agent` | Auto-registada (flag `--agent`) | Canal de verificação IA↔suite: `pest --agent="<snippet>"` embrulha e corre o snippet contra a app real. Sem wiring de config. |

### PHPStan sobre `tests/`

Os testes são analisados ao **nível 9** (mesmo rigor do `app/`). Idiomas a seguir para
escrever testes que passam sem supressões:

- **Nunca aceder a `Model|null` sem garantia.** Usar `firstOrFail()`/`findOrFail()`/`sole()` (não
  `first()`/`find()`) quando a linha é esperada; `refresh()` (devolve `$this`) em vez de `fresh()`
  (devolve `?Model`) para reler; `?->` no acesso a relações opcionais (`$doc->fornecedor?->id`).
- **Tipos concretos de terceiros.** `Role::create()`/`findByName()` do spatie devolvem
  `Contracts\Role`; usar `Role::query()->…->firstOrFail()` para obter `Models\Role`.
- **Helpers tipados em `tests/Pest.php`** eliminam `mixed` recorrente: `jsonLista`/`jsonListaStrings`/
  `cursorSeguinte`/`itemPorId` (acesso a JSON de `TestResponse`), `propriedadesAtividade` (Collection
  `properties` do activitylog), `utilizadorAutenticado` (`User` em vez de `?Authenticatable`).
  Helpers de payload/DTO declaram `@param` com *array shape* (não `array` cru).
- **`ignoreErrors` restritos a `tests/`** cobrem apenas fricção de framework irredutível (não código
  de app): Mockery fluente + mocks de FormRequest, `artisan()` `PendingCommand|int`, facades em
  spy/fake, higher-order proxy do Pest (`test()->post()`), `env()` nos E2E. Scripts CLI de fixtures
  (`tests/Support/fake_clamd.php`) ficam em `excludePaths`. **Não** alargar estes ignores a novas
  categorias sem justificação — a regra é corrigir, não suprimir.

## Pipeline de qualidade

100% code coverage e 100% type coverage exigidos. Executar `composer test` (corre preflight + lint + arch + types + type-coverage + coverage em MySQL) antes de finalizar qualquer alteração. A suite corre exclusivamente em MySQL (`findocprocessor_testing`) — requer Docker a correr (`docker compose up -d`). Convenções de teste resumidas também em `CLAUDE.md`.

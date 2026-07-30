# Debrief: Analisar `tests/` no PHPStan ao nível 9

**Issue:** — (seguimento do upgrade Pest 5, sem issue dedicada)
**Branch:** chore/phpstan-analisa-tests
**Data:** 2026-07-30
**Commits:** 1 commit

## O que foi implementado

Os `tests/` passam a estar em `paths` do PHPStan e são analisados ao **nível 9** (mesmo rigor do
`app/`), aproveitando a fundo o `pest-plugin-phpstan` instalado no upgrade Pest 5. A adição fez
aparecer **287 erros**, todos resolvidos — a esmagadora maioria por correção genuína, não supressão.

Padrões de correção aplicados:

- **Nulabilidade:** `fresh()→refresh()` (devolve `$this`) e `first()→firstOrFail()`/`sole()` onde a
  linha é sempre esperada; `?->` no acesso a relações/ids opcionais.
- **Tipos concretos de terceiros:** `Role::create()`/`findByName()` do spatie devolvem
  `Contracts\Role`; passaram a `Role::query()->…->firstOrFail()` para obter `Models\Role`.
- **Eliminação de `mixed`:** helpers tipados novos em `tests/Pest.php` — `jsonLista`/`jsonListaStrings`/
  `cursorSeguinte`/`itemPorId` (JSON de `TestResponse`), `propriedadesAtividade` (Collection
  `properties` do activitylog), `utilizadorAutenticado` (`User` em vez de `?Authenticatable`); helpers
  de payload/DTO com *array shape* no `@param`.
- **Expectations redundantes:** removidas ou trocadas por asserções de **valor** (`toBeInstanceOf(X)`
  → `toBe(X::Caso)`, `toBeInt()->toBe(3)` → `toBe(3)`), que exercitam o cast e ainda verificam o valor.
- **Listagens:** acesso a JSON `mixed` tipado; casts `mixed` eliminados via `config()->string/integer`.

`ignoreErrors` restritos a `tests/` apenas para fricção de framework irredutível (Mockery fluente +
mocks de FormRequest, `artisan()` `PendingCommand|int`, facades em spy/fake, higher-order proxy do
Pest `test()->post()`, `env()` nos E2E). Script CLI de fixtures `tests/Support/fake_clamd.php` em
`excludePaths`.

## Ficheiros alterados

| Ficheiro | Tipo de alteração | Notas |
| -------- | ----------------- | ----- |
| `phpstan.neon` | alterado | +`tests` em `paths`; `excludePaths` (fake_clamd); `ignoreErrors` scoped à fricção de framework |
| `tests/Pest.php` | alterado | 6 helpers tipados novos (JSON/atividade/utilizador autenticado) |
| `tests/{Unit,Feature,E2E}/**` (67) | alterado | correções caso-a-caso (nulabilidade, tipos concretos, shapes, expectations) |
| `docs/system_spec/07-testing.md` | alterado | secção "PHPStan sobre `tests/`" + tabela de plugins actualizada |

## Decisões tomadas

| Decisão | Alternativa considerada | Porquê esta |
| ------- | ----------------------- | ----------- |
| Corrigir os 287 ao nível 9 | Baixar o nível dos tests (ex. 6) ou baseline dos erros | Utilizador escolheu rigor máximo — apanha bugs reais de tipo nos testes; baseline/nível-baixo adiam o problema |
| `toBeInstanceOf(X)`/`toBeInt()` → `toBe(valorExacto)` | Manter e suprimir `pest.expectation.redundant` | `toBe` estrito subsume a asserção de tipo (cast partido → `===` falha) **e** verifica o valor — mais forte, sem supressão |
| `ignoreErrors` só p/ Mockery/artisan/facade-spy/proxy-Pest/env-E2E | Reescrever esses testes ou instalar mais deps | Fricção irredutível de stubs de framework (não código de app); reescrever era desproporcionado e proibido mexer em deps |
| `excludePaths` do `fake_clamd.php` (mas não `gera_pdf_imagem.php`) | Excluir todo o `tests/Support` | `fake_clamd` corre como subprocesso (sem referências de tipo); `gera_pdf_imagem` define função usada por testes — excluí-lo partia-os |
| `Role::query()->firstOrFail()` p/ obter `Models\Role` | Alterar assinatura das Actions p/ aceitar `Contracts\Role` | A tarefa é sobre testes; mudar app-code era fora de âmbito e com efeitos a jusante |
| Guard `if ($x === '') throw` antes de `toStartWith` | Cast ou `str_starts_with` | Além de satisfazer `non-empty-string`, corrige um falso-positivo real: `toStartWith('')` passa sempre |

## Desvios ao Plano

Não houve plano formal (`/planeia-issue`) — seguimento directo do upgrade Pest 5 a pedido do
utilizador. A estratégia ("corrigir tudo" vs. baseline/nível-baixo) foi decidida por pergunta de
decisão a meio. O progresso foi guardado num commit WIP intermédio (a pedido), consolidado no fim num
único commit limpo.

## Aprendizagens

1. **Nível 9 sobre testes é sobretudo um exercício de nulabilidade e tipos concretos**, não de lógica.
   O grosso dos 287 eram `Model|null` (de `first()`/`fresh()`/relações opcionais) e `mixed`
   (de `TestResponse::json()`, `properties` do activitylog, `auth()->user()`). A lição transponível
   para o `app/`: os mesmos idiomas — `firstOrFail`/`refresh`, `?->`, helpers tipados que encapsulam o
   `mixed` numa fronteira — são o que mantém o nível 9 sustentável em qualquer camada.

2. **`toBe(valorExacto)` é estritamente superior a `toBeInstanceOf`/`toBeInt` para verificar casts.**
   A asserção de tipo é redundante quando o `@property`/cast já a declara (o PHPStan prova-a), mas o
   comportamento *runtime* do cast continua a precisar de teste — e `toBe` com `===` fá-lo melhor
   (tipo + valor). Corrigir a redundância acabou por *fortalecer* os testes, não enfraquecê-los.

3. **Rector e PHPStan podem colidir e é preciso uma forma que ambos aceitem.** O
   `UseStrictEqualityMatchersRector`/`UseToStartWithRector` desfaziam os meus workarounds
   (`===`↔`toBe`, `str_starts_with`↔`toStartWith`). A solução não é desligar regras, mas encontrar a
   expressão estável: trocar a ordem do `expect()` para o lado tipado, ou introduzir um guard que dá
   ao PHPStan o tipo estreitado que ele precisa. Os gates só valem se forem simultaneamente verdes e
   idempotentes.

4. **A disciplina "corrigir, não suprimir" precisa de uma fronteira explícita.** Distinguir fricção de
   framework irredutível (Mockery/artisan/facade-spy — que legitimamente merece `ignoreErrors`
   scoped) de erro genuíno (que se corrige) foi o juízo central. Documentar essa fronteira no
   `07-testing.md` evita que futuros `ignoreErrors` cresçam sem justificação.

## SYSTEM_SPEC a actualizar

- `docs/system_spec/07-testing.md` — já actualizado neste commit: nova secção "PHPStan sobre `tests/`"
  (idiomas obrigatórios + política de `ignoreErrors`) e correção da linha do `pest-plugin-phpstan` (os
  `tests/` deixaram de estar "fora de `paths`"). Sem novos ficheiros de spec (nenhuma Action, Model,
  rota ou enum tocado), pelo que `00-index.md` não precisa de nova linha.

## Verificação final
- [x] Linter a verde (Pint + Rector dry-run sem pendências, estável)
- [x] Testes a verde no Docker (1175 testes, PHPStan nível 9 zero erros incl. `tests/`, type-coverage 100%, cobertura 100%)
- [x] Nenhum dado sensível em logs
- [x] Nenhum segredo em código

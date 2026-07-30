# Debrief: Upgrade Pest 4 → 5 (TIA + plugins Rector/PHPStan/Agent)

**Issue:** — (upgrade de tooling, sem issue dedicada)
**Branch:** chore/upgrade-pest-5-tia
**Data:** 2026-07-30
**Commits:** 1 commit

## O que foi implementado

Upgrade do framework de testes de Pest 4.7.5 para **Pest 5.0.2** (PHPUnit 12 → 13), com
adopção das três capacidades novas relevantes para a stack:

- **TIA (Test Impact Analysis)** configurado em `tests/Pest.php` com `pest()->tia()->locally()`
  — reproduz de cache os testes não afectados, acelerando o loop local (`pest`, `pest --filter`);
  `->locally()` desliga-o no CI. Baseline em `~/.pest/tia/<project-key>/` (fora do repo).
- **`pest-plugin-rector`** — set `PestSetList::CODING_STYLE` em `rector.php`. A aplicação converteu
  todo o `tests/` de `uses(...)` para `pest()->use()`/`pest()->extend()` (150 ficheiros) e aplicou
  ~11 melhorias de expressividade (encadear `expect()`, matchers dedicados, simplificar booleanos).
- **`pest-plugin-phpstan`** — `extension.neon` incluído em `phpstan.neon`. Ensina o PHPStan a API
  funcional do Pest; `test:types` continua a **0 erros**. Os `tests/` ainda não estão em `paths` do
  PHPStan (extensão futura possível, deixada fora deste âmbito por gerar superfície de erros nova).
- **`pest-plugin-agent`** — auto-registada (flag `--agent`). Canal de verificação IA↔suite:
  `pest --agent="<snippet>"` embrulha e corre o snippet contra a app real (smoke confirmado).

**Gates determinísticos:** os scripts `test:arch`, `test:type-coverage` e `test:coverage` passaram a
incluir `--no-tia`. Sem isto, o TIA reproduzia testes de cache em vez de os executar e a cobertura
media 99.6% em vez de 100% (falso negativo — o driver de cobertura não regista linhas de testes
reproduzidos). `composer test` fica idêntico local e no CI; o TIA só acelera o `pest` directo.

## Ficheiros alterados

| Ficheiro | Tipo de alteração | Notas |
| -------- | ----------------- | ----- |
| `composer.json` | alterado | +3 plugins (`agent`/`phpstan`/`rector`); `pest*` → `^5.0`; `--no-tia` nos 3 gates |
| `composer.lock` | alterado | Pest 5.0.2, PHPUnit 13.2.6, plugins e transitivas |
| `tests/Pest.php` | alterado | `pest()->extend()`; `pest()->tia()->locally()` |
| `rector.php` | alterado | `->withSets([PestSetList::CODING_STYLE])` |
| `phpstan.neon` | alterado | `include` do `pest-plugin-phpstan/extension.neon` |
| `tests/{Feature,Unit,E2E}/**` (153) | alterado | `uses()` → `pest()->use()` + matchers expressivos (via Rector) |
| `CLAUDE.md` | alterado | STACK TÉCNICO: Pest 5; nota dos plugins e da convenção `pest()->use()` |
| `docs/system_spec/07-testing.md` | alterado | Nova secção Pest 5 (convenção, TIA, plugins); stack Pest 5 |

## Decisões tomadas

| Decisão | Alternativa considerada | Porquê esta |
| ------- | ----------------------- | ----------- |
| TIA `->locally()` (nunca no CI) | Activar TIA também no CI com baseline partilhada | O gate `--min=100` colide com o replay de cache; o CI quer a suite completa e determinística. Baseline partilhada é trabalho de infra à parte, não pré-requisito |
| `--no-tia` nos gates de `composer test` | Deixar o TIA activo em toda a pipeline | O replay falseava a cobertura (99.6% vs 100%). Gates determinísticos, TIA só no loop `pest` |
| Aplicar o set Rector completo (incl. `UsesToExtendRector`, 150 ficheiros) | Excluir `UsesToExtendRector` e manter `uses()` | Decisão do utilizador: adoptar `pest()->use()` como idioma do projecto. `test:lint` exige Rector sem pendências, logo o set tem de ser aplicado por inteiro |
| Não pôr `tests/` em `paths` do PHPStan | Analisar já os testes ao nível 9 | O plugin só ensina a API; incluir `tests/` gera superfície de erros nova a dosear — issue própria |

## Desvios ao Plano

Não houve plano formal (`/planeia-issue`) — upgrade iniciado a pedido directo. Âmbito e a decisão da
convenção `pest()->use()` acordados com o utilizador via perguntas de decisão. A validação inicial no
container correu por engano contra o vendor **Pest 4** baked na imagem (o `vendor/` do container é um
volume anónimo, não o do host — ver Aprendizagens); resolvido com `composer install` dentro do
container e revalidado contra o Pest 5 real.

## Aprendizagens

Duas lições, ambas fora de Vertical Slice mas centrais à **fiabilidade da verificação**:

1. **Paridade de ambiente vs. onde o `composer` escreve.** O `compose.yaml` monta o código por bind
   mount mas o `vendor/` como **volume anónimo populado pela imagem** — por isso um `composer update`
   no host não toca no vendor que os testes do container usam. As primeiras corridas "verdes" de
   `composer test` no container estavam a validar o Pest 4 baked, não o upgrade. A fonte de verdade é
   o `composer.lock` (committado); para o container reflectir o lock é preciso `composer install`
   dentro dele ou `docker compose build` (o `Dockerfile:37` corre `composer install` no build). Lição:
   num setup docker-parity, confirmar sempre a versão *dentro* do container (`vendor/bin/pest
   --version`) antes de dar um upgrade por validado.

2. **Ferramentas de aceleração não podem contaminar os gates de qualidade.** O TIA e o gate de
   cobertura 100% são directamente antagónicos: o TIA ganha tempo *não* executando testes, e a
   cobertura precisa que executem para os contar. A configuração fluente do Pest aplica-se a *todas*
   as invocações, por isso a separação tem de ser explícita (`--no-tia` nos gates). O padrão geral:
   optimizações baseadas em cache/replay pertencem ao loop de desenvolvimento, nunca à barreira que
   decide se o código entra.

## SYSTEM_SPEC a actualizar

- `docs/system_spec/07-testing.md` — já actualizado neste commit: stack Pest 5 e nova secção
  "Pest 5 — convenção `pest()->use()`, TIA e plugins". Sem novos ficheiros de spec (nenhuma Action,
  Model, rota ou enum tocado), pelo que `00-index.md` não precisa de nova linha.

## Verificação final
- [x] Linter a verde (`composer test` — Pint + Rector dry-run sem pendências)
- [x] Testes a verde no Docker contra Pest 5 real (1175 testes, PHPStan 9 zero erros, type-coverage 100%, cobertura 100%)
- [x] Plugins validados (Rector aplicado idempotente; PHPStan `No errors` com extensão; Agent `--agent` smoke a passar)
- [x] Nenhum dado sensível em logs; nenhuma alteração de segredos
- [ ] **Pendente (heads-up):** `docker compose build` para bakar o Pest 5 na imagem — senão um `down -v` reverte o vendor do container ao Pest 4 baked. Não bloqueia o CI (instala do lock)

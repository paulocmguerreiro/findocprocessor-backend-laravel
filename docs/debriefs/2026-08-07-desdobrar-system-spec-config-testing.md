# Debrief: Desdobrar `06-config.md` e `07-testing.md` em subpastas

**Issue:** — (ajuste de workflow, sem issue dedicada — via `/ajusta-workflow`)
**Branch:** docs/desdobrar-system-spec-config-testing
**Data:** 2026-08-07
**Commits:** 1 commit

## O que foi implementado

`docs/system_spec/06-config.md` (237 linhas) e `07-testing.md` (415 linhas) tinham ultrapassado
o limiar de ~200 linhas sinalizado pela checklist de `actualiza-spec.md`. Ambos passam a subpasta,
seguindo o mesmo padrão já usado por `01-features/`, `02-shared/`, `03-models/`, `04-infra/` e
`05-routes/` — ficheiros-irmãos por tema, indexados directamente no `00-index.md` (sem ficheiro
apontador dentro da subpasta):

- `06-config/` — 6 ficheiros: `01-env.md`, `02-storage.md`, `03-extracao.md`,
  `04-pipeline-malware.md`, `05-scramble.md`, `06-verificar-producao.md`. Scramble e
  `verificar:producao` começaram por sair juntos num único ficheiro e foram desdobrados a pedido
  do utilizador — são temas distintos (config do gerador OpenAPI vs. checklist de deploy).
- `07-testing/` — 5 ficheiros: `01-padrao-dual.md`, `02-autorizacao.md`,
  `03-paralelismo-concorrencia.md`, `04-pest-config-qualidade.md`, `05-e2e.md`. Divididos por
  fronteira de `##` do ficheiro original, sem cortar nenhuma secção a meio.
- `00-index.md` — secção "Rotas e Configuração" dividida em "## Rotas" (inalterada) + nova
  "## Configuração" (6 linhas); "## Testes" expandida de 1 para 5 linhas.
- `CLAUDE.md` (`SYSTEM_SPEC_MAP`) — as linhas de config/testes passam a apontar para
  `06-config/<tema>.md` / `07-testing/<tema>.md` (ver `00-index.md`) em vez do ficheiro único.
- Todas as cross-referências activas actualizadas: `README.md`, 4 ficheiros `.claude/commands|skills`
  e 9 ficheiros `docs/system_spec/**/*.md` que apontavam para os dois ficheiros antigos.
- **Não tocados, deliberadamente:** `CHANGELOG.md`, `docs/WORKFLOW.md` (exemplo ilustrativo) e todo
  o `docs/{briefs,specs,plans,debriefs}/*.md` — são registos históricos ponto-no-tempo, a
  system_spec regista o que existe, não o histórico de como lá chegou.

## Ficheiros alterados

| Ficheiro | Tipo de alteração | Notas |
| -------- | ----------------- | ----- |
| `docs/system_spec/06-config.md` | removido | substituído por `06-config/` |
| `docs/system_spec/06-config/*.md` (6 ficheiros) | novo | um por tema |
| `docs/system_spec/07-testing.md` | removido | substituído por `07-testing/` |
| `docs/system_spec/07-testing/*.md` (5 ficheiros) | novo | um por tema, por fronteira `##` |
| `docs/system_spec/00-index.md` | alterado | "Configuração" nova secção; "Testes" expandida |
| `CLAUDE.md` | alterado | `SYSTEM_SPEC_MAP` aponta para as subpastas |
| `README.md` | alterado | tabela de ficheiros-chave + `composer test:e2e` |
| `.claude/commands/{ajusta-workflow,cria-issue-logica,cria-issue-modelo}.md`, `.claude/skills/executa-triagem-semantica.md` | alterado | referências ao ficheiro certo dentro da subpasta |
| 9 ficheiros `docs/system_spec/**/*.md` | alterado | cross-referências activas (ver diff) |

## Decisões tomadas

| Decisão | Alternativa considerada | Porquê esta |
| ------- | ----------------------- | ----------- |
| Subpasta + linhas directas no `00-index.md` (sem ficheiro apontador) | Subpasta com ficheiro-índice próprio dentro dela | É o padrão já usado por todas as outras secções do system_spec (`01-features/` … `05-routes/`) — introduzir um segundo padrão só para estes dois ficheiros criaria inconsistência sem ganho |
| Dividir por fronteira de `##` original em vez de reagrupar conteúdo | Reorganizar o conteúdo por tema ideal, ignorando as secções existentes | Minimiza o risco de mover texto a meio de um raciocínio; cada ficheiro novo é um corte limpo do original |
| Desdobrar `05-scramble-producao.md` em dois após feedback do utilizador | Manter os dois temas juntos (config OpenAPI + checklist de deploy) | São preocupações genuinamente distintas — o critério é temático, não só tamanho |
| Não tocar `docs/{briefs,specs,plans,debriefs}/*.md` nem `CHANGELOG.md` | Actualizar todas as ~50 ocorrências encontradas por grep | São registos históricos (o que aconteceu numa Issue passada); só `system_spec` e ficheiros vivos (`.claude/`, `README.md`) precisam de apontar para o caminho actual |

## Desvios ao Plano

Não houve Plano formal — ajuste de workflow via `/ajusta-workflow`, sem `/planeia-issue`. O âmbito
foi decidido com o utilizador em duas perguntas: (1) padrão de desdobramento (subpasta + linhas no
índice, não ficheiro apontador) e (2) desdobrar ainda mais `05-scramble-producao.md`.

## Aprendizagens

O ponto mais claro não foi de Vertical Slice mas de **como uma convenção de documentação já
prevista evita decisões ad-hoc**: a checklist de `actualiza-spec.md` já sinalizava ficheiros >200
linhas com a instrução explícita "desdobrar é uma reorganização estrutural que passa sempre por
`/ajusta-workflow`" — quando a situação chegou, o comando certo já sabia o que fazer, só faltava
executá-lo. Também ficou mais nítido o valor de perguntar antes de assumir um padrão novo: a minha
primeira proposta (ficheiro apontador dentro da subpasta) introduzia uma segunda convenção só para
estes dois ficheiros; o padrão que já existia no repo (`01-features/`, `04-infra/`, …) — subpasta
com ficheiros-irmãos indexados directamente no `00-index.md` — já resolvia o problema sem
inconsistência. E separar "documentação viva" (system_spec, commands, skills, README) de "registos
históricos" (briefs/specs/plans/debriefs, CHANGELOG) foi o que manteve o âmbito da actualização de
referências controlável — sem essa distinção, a lista de ficheiros a tocar teria ultrapassado 50.

## SYSTEM_SPEC a actualizar

Nenhum — esta alteração é a própria reorganização do `system_spec`, já reflectida nos ficheiros
listados acima.

## Verificação final
- [x] Nenhum código PHP alterado — alteração só de documentação (`.md`)
- [x] `00-index.md` coerente com as subpastas novas
- [x] Nenhuma referência activa (`system_spec`, `.claude/`, `README.md`) a apontar para os dois
      ficheiros removidos (confirmado por `grep -rl` excluindo `docs/{briefs,specs,plans,debriefs}`
      e `CHANGELOG.md`)
- [x] Nenhum dado sensível envolvido

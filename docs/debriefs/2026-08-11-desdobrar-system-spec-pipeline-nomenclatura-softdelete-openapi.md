# Debrief: Desdobrar 4 ficheiros de `system_spec` acima de 200 linhas + alinhar Pest 5 no README

**Issue:** — (ajuste de workflow, sem issue dedicada — via `/ajusta-workflow`)
**Branch:** — (commitado directamente em `main`, sem branch/PR)
**Data:** 2026-08-11
**Commits:** 1 commit (`61172e7`)

## O que foi implementado

Pedido do utilizador: comparar `README.md` e `docs/system_spec/` quanto à versão de Pest/Mockery
declarada, e procurar inconsistências no `system_spec` — nomeadamente casos a "quebrar regras" como
dimensão (colunas `string()`) e limite de linhas.

- **`README.md`** — "Pest 4 + Mockery" corrigido para "Pest 5 + Mockery": `composer.json` já
  declarava `pestphp/pest: ^5.0` e todo o `07-testing/` já documentava Pest 5; o README era o único
  ficheiro desalinhado.
- **Dimensões de coluna (`string()`)** — comparadas todas as dimensões documentadas em
  `03-models/*.md` com as migrations reais (`categoria-documento`, `documento`, `etapa-documento`,
  `entidade`, `user`, `tipo-documento`, `activity_log`/`role`). Nenhuma inconsistência encontrada.
- **4 ficheiros acima do limiar de ~200 linhas** (`actualiza-spec.md`) desdobrados, cada um cedendo
  uma secção coesa a um ficheiro-irmão novo, indexado directamente em `00-index.md` (mesmo padrão já
  usado por `01-features/` … `05-routes/` e pelo desdobramento anterior de `06-config`/`07-testing`):
  - `01-features/documento-pipeline.md` (305→202) cede recorder de extracção, reivindicação por
    lease e os 4 orquestradores de etapa (incl. Actions partilhadas e reconciliação por NIF) a
    `01-features/documento-extracao-automatica.md` (117).
  - `02-shared/convencoes-nomenclatura.md` (270→166) cede os sufixos estruturais (Interfaces,
    Classes abstractas, Events) a `02-shared/convencoes-nomenclatura-estruturas.md` (79); a secção
    "Nomes no contrato OpenAPI" é absorvida em `02-shared/contratos-por-camada.md` (que já tinha um
    ponteiro para lá, agora com o conteúdo real).
  - `02-shared/soft-delete.md` (266→127) cede o enum `FiltroEstadoRegisto` + trait, o acesso a
    registos inactivos em `update`/`destroy` e o endpoint `RestaurarAction` a
    `02-shared/soft-delete-listagem-restauro.md` (149).
  - `04-infra/contrato-openapi.md` (217→164) cede as classes de nomeação de envelope/paginação
    (`EnvelopeDados`, `TransformadorEnvelopePaginado`, `CatalogoParametrosListagem` +
    `NormalizadorParametrosListagem`) a `04-infra/contrato-openapi-envelopes.md` (70).
- **`00-index.md`** actualizado com os 4 ficheiros novos (linhas próprias nas tabelas "Padrões e
  convenções", "Infra" e na linha da feature Documento).
- **~20 cross-referências activas corrigidas** para a secção que efectivamente ficou com o conteúdo
  apontado: `01-features/documento.md`, `04-infra/queue-jobs.md`, `04-infra/extracao-ia.md`,
  `04-infra/extracao-texto.md`, `06-config/03-extracao.md`, `02-shared/enums.md`,
  `02-shared/regras-negocio.md`, `03-models/{etapa-documento,extracao-documento,tipo-documento}.md`,
  `01-features/{entidade,utilizador}.md`, `05-routes/{entidades,role}.md`,
  `07-testing/01-padrao-dual.md`, `.claude/commands/cria-issue-modelo.md`,
  `.claude/skills/executa-triagem-semantica.md`.
- **Corrigido de caminho um ponteiro já quebrado antes desta tarefa:** `01-features/documento.md`
  apontava "Dimensão de extracção" para `documento-pipeline.md`, mas essa secção sempre viveu em
  `documento-reconciliacao.md` — não relacionado com o desdobramento actual, apanhado durante a
  verificação de referências.
- **Não tocados, deliberadamente:** `CLAUDE.md` (`SYSTEM_SPEC_MAP` não precisa de granularidade de
  subsecção) e todo o `docs/{briefs,specs,plans,debriefs}/*.md` — registos históricos ponto-no-tempo.

## Ficheiros alterados

| Ficheiro | Tipo de alteração | Notas |
| -------- | ----------------- | ----- |
| `README.md` | alterado | "Pest 4" → "Pest 5" |
| `docs/system_spec/00-index.md` | alterado | 4 linhas novas (ficheiros criados) |
| `docs/system_spec/01-features/documento-pipeline.md` | alterado | 305→202 linhas |
| `docs/system_spec/01-features/documento-extracao-automatica.md` | novo | recorder, lease, orquestradores |
| `docs/system_spec/02-shared/convencoes-nomenclatura.md` | alterado | 270→166 linhas |
| `docs/system_spec/02-shared/convencoes-nomenclatura-estruturas.md` | novo | Interfaces, Abstracts, Events |
| `docs/system_spec/02-shared/contratos-por-camada.md` | alterado | absorve "Nomes no contrato" |
| `docs/system_spec/02-shared/soft-delete.md` | alterado | 266→127 linhas |
| `docs/system_spec/02-shared/soft-delete-listagem-restauro.md` | novo | FiltroEstadoRegisto, inactivos, RestaurarAction |
| `docs/system_spec/04-infra/contrato-openapi.md` | alterado | 217→164 linhas |
| `docs/system_spec/04-infra/contrato-openapi-envelopes.md` | novo | envelopes e parâmetros de listagem |
| 13 ficheiros `docs/system_spec/**/*.md` + `.claude/commands|skills/*.md` | alterado | cross-referências activas |
| `CHANGELOG.md` | alterado | entrada em `[Unreleased] → Changed` |

## Decisões tomadas

| Decisão | Alternativa considerada | Porquê esta |
| ------- | ----------------------- | ----------- |
| Ficheiro-irmão indexado directamente em `00-index.md` para cada secção extraída | Ficheiro apontador dentro de uma subpasta nova | Mesmo padrão já validado no desdobramento anterior (`06-config/`, `07-testing/`) — consistência sem inventar uma terceira convenção |
| Corte por fronteira de secção coesa (recorder+lease+orquestradores; sufixos estruturais; listagem+restauro; envelopes) em vez de divisão mecânica por linha | Dividir a meio de uma secção só para acertar a contagem de linhas | Preserva o raciocínio de cada bloco intacto; o critério é temático, o tamanho é a gatilho, não o critério |
| `documento-pipeline.md` aceite em 202 linhas (2 acima do limiar) | Forçar mais um corte só para ficar exactamente ≤200 | O limiar é indicativo ("~200"); as secções remanescentes (transição, triagem, executor, mapa De→Para, transições de sistema) formam um bloco coeso sem fronteira natural adicional |
| Verificação de dimensões de coluna feita e reportada como "sem inconsistências" (não ignorada) | Saltar a verificação por não ter encontrado nada à partida | O pedido do utilizador foi explícito ("dimensão"); confirmar negativo é tão informativo como encontrar um positivo |
| Commit directo em `main`, sem branch/PR | Seguir o padrão do desdobramento anterior (branch `docs/...` + PR) | O utilizador pediu directamente "commit this", sem indicar branch; tratado como pedido explícito de commit local, não como pedido implícito de abrir PR |

## Desvios ao Plano

Não houve Plano formal — ajuste de workflow via `/ajusta-workflow`, sem `/planeia-issue`. Desvio ao
precedente mais próximo (desdobramento de `06-config`/`07-testing`, Issue via PR #126): aquele passou
por branch + PR; este ficou directo em `main` porque o utilizador não pediu branch, só "commit this".

## Aprendizagens

O ponto mais claro foi sobre **quando um ponteiro de cross-referência é "generic" vs. "específico"**
ao desdobrar um ficheiro: uma frase como "ver `X.md`" continua válida depois de `X.md` perder
conteúdo, desde que o assunto referido não tenha sido o que saiu; mas assim que o texto nomeia algo
concreto que mudou de sítio (uma secção, uma classe, um enum), o ponteiro parte-se silenciosamente —
continua a "resolver" para um ficheiro que existe, só que sem o conteúdo prometido. Isto tornou a
tarefa de correcção de referências menos sobre "que ficheiros mencionam X.md" e mais sobre "que
frases prometem algo que já não está lá", o que só aparece lendo o contexto de cada ocorrência, não
só o grep. Foi também assim que apareceu o ponteiro pré-existente já quebrado em `documento.md`
("Dimensão de extracção") — não fazia parte do pedido original, mas ficou visível pela mesma
verificação linha-a-linha.

## SYSTEM_SPEC a actualizar

Nenhum — esta alteração é a própria reorganização do `system_spec`, já reflectida nos ficheiros
listados acima.

## Verificação final
- [x] Nenhum código PHP alterado — alteração só de documentação (`.md`)
- [x] `00-index.md` coerente com os 4 ficheiros novos
- [x] Todos os ficheiros de `docs/system_spec/` confirmados ≤ ~200 linhas (`wc -l`), excepto
      `documento-pipeline.md` em 202 (aceite, ver Decisões)
- [x] Nenhuma referência activa (`system_spec`, `.claude/`, `README.md`) a apontar para uma secção
      que já não está no ficheiro de destino (confirmado por `grep -rn` + leitura de contexto)
- [x] Dimensões de coluna (`string()`) verificadas entre migrations e `03-models/*.md` — sem
      inconsistências
- [x] Nenhum dado sensível envolvido

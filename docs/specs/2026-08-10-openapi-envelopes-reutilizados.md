# Spec: extrair envelopes de resposta e query params reutilizados para `components` do `openapi.yaml`

**Issue:** #127
**Brief:** docs/briefs/2026-08-10-openapi-envelopes-reutilizados.md
**Data:** 2026-08-10

## Requisitos funcionais

- **RF-01:** O envelope de sucesso `{ data: <Recurso> }` sai como `$ref` para um schema nomeado
  `Envelope<Recurso>` nas 23 respostas cujo `data` é hoje um `$ref` puro
  (`EnvelopeCategoriaDocumento`, `EnvelopeDocumento`, `EnvelopeEntidade`, `EnvelopeRole`,
  `EnvelopeTipoDocumento`, `EnvelopeToken`, `EnvelopeUtilizador`). O mesmo schema é reutilizado por
  todas as operações que devolvem a mesma forma, independentemente do código de estado (200 e 201
  partilham o envelope — o código de estado vive na operação, não no schema).

- **RF-02:** As 4 respostas cujo `data` é uma variante de eager-load
  (`allOf[<$ref Recurso>, { required: [...] }]`) saem como `$ref` para um schema nomeado próprio,
  com discriminador de variante: `EnvelopeDocumentoComRelacoes` (`documentos.show`,
  `documentos.update`, `documentos.store`) e `EnvelopeTipoDocumentoComRelacoes`
  (`tipos-documento.store`). O discriminador é atribuído por catálogo explícito indexado pelo
  conjunto de campos obrigatórios extra — não é inferido por heurística.

- **RF-03:** O envelope paginado sai como `$ref` para um schema nomeado completo por recurso,
  `EnvelopePaginado<Recurso>`, nas 6 operações `*.index` (`EnvelopePaginadoCategoriaDocumento`,
  `EnvelopePaginadoDocumento`, `EnvelopePaginadoEntidade`, `EnvelopePaginadoRole`,
  `EnvelopePaginadoTipoDocumento`, `EnvelopePaginadoUtilizador`).

- **RF-04:** Dentro desses 6 schemas, `links` e `meta` são `$ref` para dois schemas nomeados únicos,
  `LinksPaginacao` e `MetaPaginacao`, partilhados pelos 6. `data` mantém-se `array` de `$ref` ao
  recurso.

- **RF-05:** `per_page`, `direction` e `cursor` saem para `components.parameters` como
  `ParametroPorPagina`, `ParametroDirecao` e `ParametroCursor`, referenciados por `$ref` nas 6
  operações `*.index`.

- **RF-06:** O `estado` tipado como `FiltroEstadoRegisto` sai para `components.parameters` como
  `ParametroEstadoRegisto`, referenciado por `$ref` em `categorias-documento.index`,
  `entidades.index` e `utilizadores.index`.

- **RF-07:** Ficam inline, por não haver reutilização: `sort` (enum próprio por recurso — decisão
  da issue), `estado` de `documentos.index` (tipado `EstadoDocumento`, ocorrência única) e
  `id_categoria` de `tipos-documento.index` (ocorrência única).

- **RF-08:** `InferidorRespostasApiResponse::construirEnvelopeDeDados()` deixa de devolver um
  `KeyedArrayType` anónimo e passa a devolver um tipo próprio que uma `TypeToSchemaExtension`
  registada em `Scramble::registerExtensions` sabe nomear via `reference()`.

- **RF-09:** A paginação (RF-03, RF-04) e os query params (RF-05, RF-06) são resolvidos por um
  `DocumentTransformer` novo, registado em `withDocumentTransformers` a seguir a
  `TransformadorRespostasErro`.

- **RF-10:** `openapi.yaml` é regenerado e commitado no mesmo commit que altera o gerador.

## Requisitos não funcionais

- **RNF-01 (determinismo):** a geração é reprodutível byte a byte —
  `php artisan openapi:gerar --verificar` passa em execuções sucessivas e em CI. Nenhum nome de
  schema ou de parâmetro pode depender da ordem de travessia de `paths` ou do registo de rotas.

- **RNF-02 (nomenclatura de contrato):** todos os nomes novos respeitam
  `^[A-Za-z][A-Za-z0-9]*$` (requisito 5 de `02-shared/contratos-por-camada.md`), estão em PT com
  grafia AO90, não começam por `Error` (reservado ao `gen-models.mjs` do frontend) e não colidem com
  schemas existentes.

- **RNF-03 (falha ruidosa):** uma variante de recurso sem entrada no catálogo, ou um nome de schema
  reclamado por duas formas diferentes, lança excepção durante a geração. `Scramble::throwOnError()`
  já está ligado; o modo de falha proibido é a substituição silenciosa (ver risco 1 do Brief).

- **RNF-04 (qualidade):** `composer test` verde — Larastan nível 9 sem erros, type-coverage 100%,
  cobertura 100% das classes novas, Pint e Rector limpos.

- **RNF-05 (código):** `strict_types=1`, classes `final`, nomenclatura PT conforme
  `02-shared/convencoes-nomenclatura.md`; as classes novas vivem em `app/Shared/OpenApi/`.

- **RNF-06 (runtime inalterado):** nenhum teste de endpoint existente (`tests/Feature/Features/`)
  muda. O JSON devolvido em runtime é idêntico ao de hoje.

## Contratos de API

Nenhuma rota, request ou corpo de resposta muda em runtime. Muda a **representação** no contrato:

| Operações                                                                     | Antes                                   | Depois                              |
| ----------------------------------------------------------------------------- | --------------------------------------- | ----------------------------------- |
| 23 respostas 2xx (`auth.*`, `*.show`, `*.update`, `*.store`, `*.restaurar`, …) | `{ data: $ref }` inline                 | `$ref Envelope<Recurso>`            |
| `documentos.show`, `documentos.update`, `documentos.store`                    | `{ data: allOf[...] }` inline           | `$ref EnvelopeDocumentoComRelacoes` |
| `tipos-documento.store`                                                       | `{ data: allOf[...] }` inline           | `$ref EnvelopeTipoDocumentoComRelacoes` |
| 6 × `*.index` (resposta 200)                                                  | `{ data, links, meta }` inline          | `$ref EnvelopePaginado<Recurso>`    |
| 6 × `*.index` (`per_page`, `direction`, `cursor`)                             | parâmetro inline                        | `$ref` a `components.parameters`    |
| 3 × `*.index` (`estado` = `FiltroEstadoRegisto`)                              | parâmetro inline                        | `$ref ParametroEstadoRegisto`       |

**Schemas novos em `components.schemas`** (11): `EnvelopeCategoriaDocumento`, `EnvelopeDocumento`,
`EnvelopeDocumentoComRelacoes`, `EnvelopeEntidade`, `EnvelopeRole`, `EnvelopeTipoDocumento`,
`EnvelopeTipoDocumentoComRelacoes`, `EnvelopeToken`, `EnvelopeUtilizador`, `LinksPaginacao`,
`MetaPaginacao` — mais os 6 `EnvelopePaginado<Recurso>` (17 no total).

**Parameters novos em `components.parameters`** (4): `ParametroPorPagina`, `ParametroDirecao`,
`ParametroCursor`, `ParametroEstadoRegisto`.

**Breaking change:** não no backend. Para o `gen-models.mjs` do frontend, 21 schemas novos geram 21
ficheiros `.model.ts` extra — tratado em issue separada nesse repo, aberta depois do merge desta.

## Modelo de dados

Não aplicável — nenhuma migration, Model, coluna ou DTO de domínio é tocado.

## Regras de negócio

- **RN-01:** Um schema por **(recurso, variante)**, nunca um schema universal partilhado. O OpenAPI
  não tem generics; um `Envelope` único com `data` polimórfico seria uma mentira no contrato.

- **RN-02:** O nome do envelope deriva do recurso interno e da variante, por catálogo explícito.
  Variante sem entrada no catálogo → excepção, nunca um nome inventado nem o envelope inline.

- **RN-03:** Um query param só é promovido a `components.parameters` quando aparece **idêntico** em
  duas ou mais operações. Ocorrência única fica inline (RF-07) — nomear o que não se reutiliza só
  acrescenta indirecção.

- **RN-04:** O transformer novo só toca em respostas 2xx e em `parameters`; o
  `TransformadorRespostasErro` só toca em 4xx/429. Não há sobreposição de âmbito, e o novo é
  registado **depois** para que a ordem seja explícita e não acidental.

- **RN-05:** `sort` mantém-se por operação. O enum próprio por recurso
  (`CampoOrdenacaoDocumentos`, …) é o que dá exaustividade ao frontend; unificá-lo perderia
  informação.

## Dependências

- Issues bloqueantes: nenhuma.
- Issue de seguimento (outro repo, depois do merge): ajustar `scripts/gen-models.mjs` do
  `findocprocessor-frontend` para dar bucket próprio aos schemas de envelope/paginação.

## Questões resolvidas

| Questão (do Brief)                                    | Decisão                                                                                                                                                                                                                     |
| ----------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Q1 — variantes `allOf`                                | Opção (a): nome com discriminador de variante. Refinamento: o discriminador vem de **catálogo explícito** (`ComRelacoes`), não de concatenação dos campos obrigatórios — mantém nomes legíveis e faz uma variante nova falhar de forma visível (RN-02, RNF-03) |
| Q2 — convenção de nome do envelope de sucesso         | `Envelope<Recurso>`                                                                                                                                                                                                        |
| Q3 — âmbito do CA-03                                  | Envelope paginado **completo** por recurso (`EnvelopePaginado<Recurso>`), com `links`/`meta` também nomeados e partilhados                                                                                                   |
| Q4 — nomes de `components.parameters` e o `estado`    | Nomes em PT (`ParametroPorPagina`, `ParametroDirecao`, `ParametroCursor`). `estado`: só o `FiltroEstadoRegisto` é promovido (`ParametroEstadoRegisto`, 3 operações); o `estado` de `documentos.index` é `EstadoDocumento`, ocorrência única, fica inline (RN-03) |
| Q5 — repartição do mecanismo                          | Sim: envelope de sucesso por `TypeToSchemaExtension` + `reference()`; paginação e query params por `DocumentTransformer`                                                                                                     |

## Critérios de aceitação

> Herdados da issue. CA-02 e CA-04 vêm reformulados: a medição sobre o `openapi.yaml` commitado
> não confirma os números/premissas do texto original (ver Brief, secções "Contagem real" e
> "Query params"). A intenção de cada CA mantém-se intacta.

- [ ] **CA-01** *(issue)*: Confirmado por leitura do código do Scramble — `@schemaName`/
      `#[SchemaName]` **não** serve sozinho (o `ClassBasedReference` só nomeia classes reais, logo
      um DTO com `@template` daria um único schema partilhado). O mecanismo adoptado é
      `TypeToSchemaExtension` com `reference()`, extensão de 1ª classe do Scramble já usada pelo
      projeto — não é o plano B do catálogo + `DocumentTransformer`, que fica reservado à paginação
      e aos query params.
- [ ] **CA-02** *(issue, reformulado)*: `construirEnvelopeDeDados()` deixa de produzir
      `KeyedArrayType` anónimo — o envelope `{ data: <Recurso> }` sai como `$ref` para schema
      nomeado nas **27** respostas afetadas (23 `$ref` puro + 4 variantes `allOf`). *(O original
      dizia 33; 33 é o total de respostas envelopadas, incluindo as 6 paginadas do CA-03.)*
- [ ] **CA-03** *(issue)*: `links`/`meta` do envelope paginado saem como schemas nomeados
      (`LinksPaginacao`, `MetaPaginacao`) reutilizados nas 6 operações `*.index`, dentro de um
      `EnvelopePaginado<Recurso>` nomeado por operação.
- [ ] **CA-04** *(issue, reformulado)*: `per_page`, `direction` e `cursor` saem para
      `components.parameters` e são referenciados por `$ref` nas 6 operações `*.index`; o `estado`
      tipado `FiltroEstadoRegisto` sai para `components.parameters` e é referenciado nas 3
      operações que o têm. `sort` mantém-se por operação. *(O original assumia `estado` idêntico
      nas 6; são dois tipos diferentes e está ausente em duas operações.)*
- [ ] **CA-05** *(issue)*: `composer test:openapi` (`openapi:gerar --verificar`) e `composer test`
      verdes; `openapi.yaml` commitado reflete a regeneração.
- [ ] **CA-06** *(issue)*: `ContratoInvariantesTest` ganha o espelho do teste já existente para
      `requestBody`, agora para respostas 2xx e para query params reutilizados: nenhuma resposta 2xx
      com corpo tem schema inline, e nenhum dos 4 parâmetros promovidos aparece inline em qualquer
      operação.
- [ ] **CA-07** *(spec)*: Nenhum teste de endpoint existente (`tests/Feature/Features/`) é alterado
      — prova de que o runtime não mudou (RNF-06).
- [ ] **CA-08** *(spec)*: Duas execuções seguidas de `php artisan openapi:gerar` produzem ficheiros
      idênticos byte a byte (RNF-01).
- [ ] **CA-09** *(spec)*: Uma variante de recurso sem entrada no catálogo faz a geração lançar
      excepção — coberto por teste unitário (RNF-03).
- [ ] **CA-10** *(spec)*: `openapi.yaml` não contém nenhum schema cujo nome comece por `Error` além
      dos 8 envelopes de erro já existentes, e todos os nomes novos casam
      `^[A-Za-z][A-Za-z0-9]*$` (RNF-02).

## SYSTEM_SPEC a actualizar

- `docs/system_spec/04-infra/contrato-openapi.md` — secção "Classes de `app/Shared/OpenApi/`":
  entradas novas para o tipo de envelope, a `TypeToSchemaExtension` e o `DocumentTransformer` de
  envelopes/paginação/parâmetros; actualizar a descrição de `InferidorRespostasApiResponse`
  (`devolverSucesso`/`devolverCriado`/`devolverPaginado` deixam de produzir estruturas anónimas).
- `docs/system_spec/02-shared/contratos-por-camada.md` — secção "Contrato OpenAPI — 6 requisitos":
  registar que respostas 2xx e query params reutilizados passam a ter guarda automática em
  `ContratoInvariantesTest`.
- `docs/system_spec/02-shared/http.md` — se documentar a forma do envelope de sucesso/paginação,
  apontar para os nomes de schema agora públicos.
- `docs/system_spec/00-index.md` — obrigatório se nascer ficheiro novo em `docs/system_spec/`.
  Nenhum previsto: as classes novas são infra de OpenAPI e cabem em `04-infra/contrato-openapi.md`.

## Verificação RGPD/NIS2

- **Dados pessoais:** nenhum. Alteração puramente estrutural do documento de contrato — sem campos
  novos, sem nova superfície de dados, sem alteração ao que qualquer endpoint devolve.
- **Superfície de ataque:** inalterada. Nenhuma rota, middleware, política de autorização ou regra
  de validação é tocada. O `openapi.yaml` e a UI `/docs` continuam servidos apenas fora de produção
  (`routes/web.php`, condicionado a `! app()->isProduction()`).

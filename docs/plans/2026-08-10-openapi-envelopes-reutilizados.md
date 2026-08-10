# Plano: extrair envelopes de resposta e query params reutilizados para `components` do `openapi.yaml`

**Issue:** #127
**Spec:** docs/specs/2026-08-10-openapi-envelopes-reutilizados.md
**Data:** 2026-08-10

## Descobertas do vendor que condicionam o plano

Leitura de `vendor/dedoc/scramble/src/` feita durante o planeamento. Três factos que mudam o
desenho face ao que a issue assumia:

1. **Nomear um tipo exige `reference()` numa `TypeToSchemaExtension`.**
   `TypeTransformer::handleUsingExtensions()` chama `reference()` antes de `toSchema()`; se a
   referência já existir, `toSchema()` **não é chamado** e a forma nova é descartada em silêncio.
   É o risco 1 do Brief, na sua origem exacta.

2. **`Components` não suporta `components.parameters`.**
   `Support/Generator/Components.php` só tem `schemas`, `responses` e `securitySchemes`, e
   `ensureValidReference()` rejeita qualquer `referenceType` fora de `schemas`/`responses`. **O
   CA-04 não é alcançável por `DocumentTransformer`** — tem de ser um passo sobre o array já
   serializado (`Generator::__invoke()` devolve array; é o que o `GerarOpenApiCommand` passa a
   `Yaml::dump()`). Isto refina a resposta ao Q5: a divisão «schemas por transformer» mantém-se
   (T2), os parâmetros passam a um normalizador de array (T3).

3. **Substituir `Parameter` por `Reference` dentro do documento partiria o `TransformadorRespostasErro`.**
   O `removerValidacaoImpossivel()` decide se há entrada validável com
   `$parametro instanceof Parameter && $parametro->in === 'query'`; parâmetros convertidos em
   referências deixariam de contar e as 6 listagens perderiam o 422. É a segunda razão para o
   CA-04 viver depois de todos os transformers, no array final.

---

## Tarefas

### Tarefa 1 — Envelope de sucesso `{ data: <Recurso> }` como schema nomeado

- **Ficheiros a criar:**
  - `app/Shared/OpenApi/EnvelopeDados.php` — classe marcadora, sem membros. Existe só para dar um
    nome de classe ao `Generic` que representa o envelope no sistema de tipos do gerador (mesmo
    papel que `CursorPaginator::class` tem em `CursorPaginatorTypeToSchema`).
  - `app/Shared/OpenApi/CatalogoEnvelopesSucesso.php` — fonte única dos nomes, à imagem de
    `CatalogoEnvelopesErro`. Dois métodos: nome do envelope simples (`Envelope<Recurso>`) e nome da
    variante, procurado num mapa constante indexado por recurso + campos obrigatórios extra
    ordenados. Variante desconhecida → `\InvalidArgumentException` (RN-02, RNF-03), declarada com
    `@throws` (Regra B de `02-shared/padroes-tipagem.md`).
    Entradas iniciais: `Documento` + `categoria,cliente,fornecedor` → `EnvelopeDocumentoComRelacoes`;
    `TipoDocumento` + `categoria` → `EnvelopeTipoDocumentoComRelacoes`.
  - `app/Shared/OpenApi/EsquematizadorEnvelopeDados.php` — `TypeToSchemaExtension`:
    - `shouldHandle()` → `Generic` cujo `name` é `EnvelopeDados::class`, com um template type.
    - `reference()` → transforma o tipo interno (`$this->openApiTransformer->transform()`, resultado
      em cache) e decide o nome: `Reference` → `Envelope<NomeDoRef>`; `AllOf` cujo primeiro item é
      `Reference` → catálogo de variantes; qualquer outra forma → `null` (envelope fica inline,
      comportamento actual — só existe se algum dia se passar um array não-Resource a
      `devolverSucesso`). Propaga a excepção do catálogo → `@throws \InvalidArgumentException`.
    - `toSchema()` → `ObjectType` com propriedade `data` e `setRequired(['data'])`.
- **Ficheiros a alterar:**
  - `app/Shared/OpenApi/InferidorRespostasApiResponse.php` — `construirEnvelopeDeDados()` devolve
    `Generic(JsonResponse::class, [Generic(EnvelopeDados::class, [$recurso]), <estado>, ArrayType])`
    em vez do `KeyedArrayType` anónimo. Actualizar o docblock da classe.
  - `app/Providers/ScrambleServiceProvider.php` — `EsquematizadorEnvelopeDados::class` em
    `Scramble::registerExtensions()`.
  - `openapi.yaml` — regenerado (`php artisan openapi:gerar`).
- **Testes associados:**
  - `tests/Unit/Shared/OpenApi/CatalogoEnvelopesSucessoTest.php` — nome do envelope simples; nome
    de cada variante conhecida; variante desconhecida lança (CA-09).
  - `tests/Unit/Shared/OpenApi/EsquematizadorEnvelopeDadosTest.php` — `shouldHandle()` aceita/rejeita;
    `reference()` devolve o nome certo para `$ref` puro, para `allOf` e `null` para forma não
    nomeável; `toSchema()` produz `{data}` obrigatório.
  - `tests/Unit/Shared/OpenApi/InferidorRespostasApiResponseTest.php` (se já existir, estender;
    caso contrário criar) — `devolverSucesso`/`devolverCriado` devolvem o `Generic` novo com o
    código de estado certo; `devolverVazio` e `devolverPaginado` inalterados.
- **Commit:** `♻️ refactor(openapi): envelope de sucesso como schema nomeado por recurso`

### Tarefa 2 — Envelope paginado completo + `LinksPaginacao`/`MetaPaginacao`

- **Ficheiros a criar:**
  - `app/Shared/OpenApi/TransformadorEnvelopePaginado.php` — `DocumentTransformer`. Por operação,
    na resposta 200 cujo schema é um objecto com exactamente `data` (array de `$ref`), `links` e
    `meta`: regista `LinksPaginacao` e `MetaPaginacao` uma vez (idempotente, via `hasSchema()`,
    como `TransformadorRespostasErro::registarSchemas()`), regista
    `EnvelopePaginado<Recurso>` com `data`/`links`/`meta` já referenciados, e substitui o schema da
    resposta pela referência. O nome do recurso vem do `$ref` dos items — nunca da ordem de
    travessia (RNF-01).
- **Ficheiros a alterar:**
  - `app/Providers/ScrambleServiceProvider.php` — acrescentar a `withDocumentTransformers()`
    **depois** de `TransformadorRespostasErro` (RN-04).
  - `openapi.yaml` — regenerado.
- **Testes associados:**
  - `tests/Unit/Shared/OpenApi/TransformadorEnvelopePaginadoTest.php` — documento sintético com
    duas operações paginadas de recursos diferentes: produz 2 envelopes + 1 `LinksPaginacao` + 1
    `MetaPaginacao`; uma resposta não paginada fica intacta; correr o transformer duas vezes é
    idempotente.
- **Commit:** `♻️ refactor(openapi): envelope paginado e links/meta como schemas nomeados`

### Tarefa 3 — Query params de listagem em `components.parameters`

- **Ficheiros a criar:**
  - `app/Shared/OpenApi/CatalogoParametrosListagem.php` — mapa constante `nome do query param →
    nome em components.parameters`, restrito ao que se repete: `per_page` → `ParametroPorPagina`,
    `direction` → `ParametroDirecao`, `cursor` → `ParametroCursor`, `estado` tipado
    `$ref FiltroEstadoRegisto` → `ParametroEstadoRegisto`. O `estado` de `documentos.index`
    (`EstadoDocumento`), o `sort` e o `id_categoria` ficam de fora (RN-03, RF-07) — a
    correspondência é feita por nome **e** por schema, não só por nome, senão os dois `estado`
    colidiam.
  - `app/Shared/OpenApi/NormalizadorParametrosListagem.php` — método `normalizarParametros()`:
    recebe o array do documento, devolve o array normalizado. Extrai os parâmetros catalogados para
    `components.parameters`, substitui cada ocorrência por
    `['$ref' => '#/components/parameters/<Nome>']` **na posição original** (não reordena), e ordena
    as chaves de `components.parameters`. Sem correspondência de schema exacta → parâmetro fica
    intacto.
- **Ficheiros a alterar:**
  - `app/Console/Commands/GerarOpenApiCommand.php` — aplicar o normalizador entre
    `$gerador(...)` e `Yaml::dump()`. O `@throws \Throwable` já declarado em `handle()` cobre a
    excepção propagada do catálogo de envelopes (Regra B).
  - `tests/Pest.php` — `contratoOpenApiGerado()` chama o Generator directamente, pelo que tem de
    aplicar o mesmo normalizador; caso contrário as invariantes da T4 avaliam um documento
    diferente do que vai para disco.
  - `openapi.yaml` — regenerado.
- **Testes associados:**
  - `tests/Unit/Shared/OpenApi/CatalogoParametrosListagemTest.php` — resolve os 4 parâmetros
    catalogados; não resolve `sort`, `id_categoria` nem `estado` tipado `EstadoDocumento`.
  - `tests/Unit/Shared/OpenApi/NormalizadorParametrosListagemTest.php` — documento sintético:
    parâmetros substituídos por `$ref`, secção `components.parameters` criada e ordenada, posição
    dos parâmetros preservada, parâmetros não catalogados intactos, idempotência.
- **Commit:** `♻️ refactor(openapi): query params de listagem em components.parameters`

### Tarefa 4 — Invariantes de contrato e determinismo

> Não é uma tarefa "adicionar testes" das anteriores — cada uma traz os seus. Estas são as
> invariantes **do documento**, que por construção só podem passar depois de T1–T3 estarem todas
> aplicadas.

- **Ficheiros a alterar:**
  - `tests/Feature/OpenApi/ContratoInvariantesTest.php`:
    - "não deixa nenhuma resposta 2xx com corpo inline — todas referenciam um schema nomeado"
      (espelho do teste já existente para `requestBody`) — CA-06.
    - "não deixa inline nenhum query param promovido a components.parameters" — CA-06.
    - "não introduz nomes de schema com prefixo `Error` além dos envelopes de erro" — CA-10. (A
      invariante `^[A-Za-z][A-Za-z0-9]*$` já existe e passa a cobrir os nomes novos.)
  - `tests/Feature/OpenApi/GerarOpenApiCommandTest.php`:
    - "gera o mesmo ficheiro byte a byte em duas execuções seguidas" (via `--destino` para ficheiro
      temporário) — CA-08.
- **Verificação final:** `composer test` completo (inclui `test:openapi`), e confirmar que
  `git diff main --stat` não toca em `tests/Feature/Features/` (CA-07).
- **Commit:** `✅ test(openapi): invariantes de envelope, parâmetros e determinismo do contrato`

---

## Ordem de implementação

1. **Tarefa 1** — é a única que muda o sistema de tipos; T2 e T4 assentam nos nomes que ela fixa.
2. **Tarefa 2** — depois de T1 porque partilha a convenção de nomes (`Envelope*`) e porque o
   transformer novo tem de ser registado a seguir ao de erros, cuja ordem T1 não altera.
3. **Tarefa 3** — última das três de código: opera sobre o array final, portanto depois de todos os
   transformers estarem no sítio.
4. **Tarefa 4** — só pode passar com T1–T3 aplicadas.

Cada tarefa de T1–T3 regenera o `openapi.yaml` no seu próprio commit, senão `composer test:openapi`
falha nessa tarefa. Correr `composer lint` e `composer refactor` antes de cada commit.

## Testes a escrever

| Teste                                                        | Tipo    | Ficheiro                                                              | Verifica              |
| ------------------------------------------------------------ | ------- | --------------------------------------------------------------------- | --------------------- |
| Nomes do envelope simples e das variantes; variante desconhecida lança | unit    | `tests/Unit/Shared/OpenApi/CatalogoEnvelopesSucessoTest.php`         | RF-01, RF-02, CA-09   |
| `shouldHandle`/`reference`/`toSchema` da extensão            | unit    | `tests/Unit/Shared/OpenApi/EsquematizadorEnvelopeDadosTest.php`       | RF-01, RF-02, RF-08   |
| `ApiResponse::*` inferidos para o `Generic` novo             | unit    | `tests/Unit/Shared/OpenApi/InferidorRespostasApiResponseTest.php`     | RF-08                 |
| Envelope paginado + `links`/`meta` nomeados, idempotente     | unit    | `tests/Unit/Shared/OpenApi/TransformadorEnvelopePaginadoTest.php`     | RF-03, RF-04          |
| Catálogo resolve só os 4 parâmetros reutilizados             | unit    | `tests/Unit/Shared/OpenApi/CatalogoParametrosListagemTest.php`        | RF-05, RF-06, RF-07   |
| Substituição por `$ref`, secção criada e ordenada, posição preservada | unit    | `tests/Unit/Shared/OpenApi/NormalizadorParametrosListagemTest.php`   | RF-05, RF-06, RNF-01  |
| Nenhuma resposta 2xx com corpo inline                        | feature | `tests/Feature/OpenApi/ContratoInvariantesTest.php`                   | CA-06                 |
| Nenhum parâmetro promovido deixado inline                    | feature | `tests/Feature/OpenApi/ContratoInvariantesTest.php`                   | CA-06                 |
| Nenhum nome novo com prefixo `Error`                         | feature | `tests/Feature/OpenApi/ContratoInvariantesTest.php`                   | CA-10                 |
| Duas gerações seguidas dão ficheiros idênticos               | feature | `tests/Feature/OpenApi/GerarOpenApiCommandTest.php`                   | CA-08, RNF-01         |

## Dependências

- Issues bloqueantes: nenhuma.
- Deve ser implementada após: nenhuma.
- Seguimento noutro repo (depois do merge): `findocprocessor-frontend` — bucket próprio no
  `scripts/gen-models.mjs` para os 17 schemas de envelope/paginação.

## Riscos de implementação

> Consolidados do Brief e da Spec.

1. **Colisão silenciosa de nomes de schema.** Se `reference()` devolver um nome já registado,
   `toSchema()` não corre e a segunda forma desaparece sem erro. Mitigação: o catálogo é a única
   fonte de nomes e lança em variante desconhecida (CA-09); a invariante de resposta 2xx (CA-06)
   apanha o efeito no documento.
2. **Determinismo byte a byte.** `--verificar` compara exactamente; `Components::toArray()` ordena
   os schemas (`sortKeys()`), mas `components.parameters` é construído por nós — tem de ser
   ordenado explicitamente, e a substituição de parâmetros não pode reordenar a lista da operação.
   Guarda: CA-08.
3. **Cache do `TypeTransformer`** (`$type::class.'|'.$type->toString()`). Usar `Generic` em vez de
   um `Type` novo garante que o `toString()` inclui o tipo interno — mas se o tipo interno for
   idêntico para recursos diferentes, o schema seria partilhado. Coberto pelos testes unitários da
   extensão.
4. **`Scramble::throwOnError()` está ligado** — um erro nas classes novas parte `composer test`
   inteiro, não só o contrato. É o comportamento pretendido; conta é saber diagnosticar.
5. **Regressão do 422 nas listagens** se os parâmetros forem convertidos em referências antes de
   `TransformadorRespostasErro` correr (`removerValidacaoImpossivel` testa
   `instanceof Parameter`). Evitado por desenho: T3 opera no array final. Verificar na regeneração
   que as 6 operações `*.index` mantêm o 422.
6. **Cobertura a 100%** — as classes novas precisam de testes unitários próprios. O gap de 99.8% no
   `AppServiceProvider` é pré-existente na `main` (WRN-034), não confundir com regressão desta
   issue.
7. **`checkpoint:scan`** vai muito provavelmente repetir os FAILs de WRN-001/016/032 (CVE npm
   dev-only, Package Freshness). Nenhum ficheiro de dependências é tocado por esta issue.

## O que NÃO fazer nesta issue

- Não alterar `ApiResponse`, Controllers, Actions, Resources, FormRequests ou qualquer código de
  runtime. Se um teste de `tests/Feature/Features/` precisar de mudar, algo correu mal (CA-07).
- Não tocar em `findocprocessor-frontend` — issue separada nesse repo, depois do merge.
- Não refazer `CatalogoEnvelopesErro` / `TransformadorRespostasErro` / `RespostaErroDominio`. Servem
  de referência de padrão, não de âmbito.
- Não promover `sort`, `id_categoria` nem o `estado` de `documentos.index` (RN-03).
- Não unificar os enums `CampoOrdenacao*` num só (RN-05).
- Não editar `openapi.yaml` à mão — só por `php artisan openapi:gerar`.
- Não actualizar `docs/system_spec/` — é da Fase 3a (`/documenta-implementacao`).
- Não editar `.claude/skills/executa-triagem-semantica.md` — ver nota abaixo.

## Notas da triagem semântica (alvo=plano)

Corrigido no Plano antes de fechar a Fase 1: `EsquemaEnvelopeDados` →
`EsquematizadorEnvelopeDados` e `NormalizadorParametrosContrato` →
`NormalizadorParametrosListagem` (os irmãos de `app/Shared/OpenApi/` são todos substantivos de
agente — `Inferidor*`, `Transformador*`, `Catalogo*`); método `normalizar()` →
`normalizarParametros()` (VERBO+Intenção); `@throws` declarado na cadeia do catálogo de envelopes
(Regra B de `02-shared/padroes-tipagem.md`).

Por resolver fora desta issue: a tabela "tipo de ficheiro → specs a consultar" de
`.claude/skills/executa-triagem-semantica.md` não tem linha para extensões do gerador OpenAPI
(`app/Shared/OpenApi/*`), cuja fonte normativa é `04-infra/contrato-openapi.md` +
`02-shared/contratos-por-camada.md`. É alteração de workflow — vai por `/ajusta-workflow`, não por
esta issue.

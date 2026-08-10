# Brief: extrair envelopes de resposta e query params reutilizados para `components` do `openapi.yaml`

**Issue:** #127
**Data:** 2026-08-10
**Branch:** refactor/openapi-envelopes-reutilizados

## Contexto

O `openapi.yaml` é gerado a partir do código (`php artisan openapi:gerar`, `dedoc/scramble`) e
verificado byte a byte em `composer test:openapi`. Os envelopes de **erro** já são schemas nomeados
e reutilizados (`CatalogoEnvelopesErro` + `TransformadorRespostasErro`), mas os envelopes de
**sucesso** nunca ganharam esse tratamento: saem inline, repetidos, em todas as respostas 2xx.

Causa técnica confirmada por leitura do código:

- `InferidorRespostasApiResponse::construirEnvelopeDeDados()`
  (`app/Shared/OpenApi/InferidorRespostasApiResponse.php:52`) devolve um `KeyedArrayType` anónimo.
  O `TypeTransformer` do Scramble só promove um tipo a `components.schemas` quando a extensão que o
  trata expõe um método `reference()` (ver `TypeTransformer::handleUsingExtensions()`,
  `vendor/dedoc/scramble/src/Support/Generator/TypeTransformer.php:427`); um `KeyedArrayType` não
  tem extensão nem nome, logo é sempre serializado inline.
- O envelope paginado (`data`/`links`/`meta`) nasce em `CursorPaginatorTypeToSchema::toSchema()`,
  que resolve `CursorPaginator::toArray()` por inferência — também sem nome de classe a que
  agarrar-se. O `devolverPaginado` do projeto é passthrough (`InferidorRespostasApiResponse.php:44`).
- Os query params de listagem são extraídos dos FormRequests
  (`FormRequestParametersExtractor`) e escritos inline em cada operação; o Scramble não tem
  mecanismo próprio para os promover a `components.parameters`.

Consequência prática: o `gen-models.mjs` do frontend gera um `.model.ts` por schema nomeado — o
tipo do envelope e o da paginação, por não terem nome, ficam espalhados por dezenas de respostas
inline em `api.generated.ts` em vez de serem um tipo reutilizável.

### Contagem real (medida sobre o `openapi.yaml` commitado)

A issue fala em «33 respostas» para o envelope simples. O número medido é outro:

| Forma no contrato                                    | Respostas |
| ---------------------------------------------------- | --------- |
| `{ data: <$ref Recurso> }`                           | 23        |
| `{ data: allOf[<$ref Recurso>, {required: [...]}] }` | 4         |
| `{ data, links, meta }` (paginado)                   | 6         |
| **Total de respostas envelopadas**                   | **33**    |

Ou seja: 33 é o total (27 simples + 6 paginadas), não 33 simples. As 4 respostas em `allOf` são
`documentos.show`, `documentos.update`, `documentos.store` (variante de `Documento` com
`fornecedor`/`cliente`/`categoria` obrigatórios) e `tipos-documento.store` (variante de
`TipoDocumento` com `categoria` obrigatório) — o resultado da análise de eager-load do Scramble
(`JsonResourceVariantMatcher`). **O mesmo Resource produz duas formas diferentes no contrato**:
`documento.upload` e `documento.reprocessar` devolvem `$ref Documento` puro.

### Query params — a premissa do CA-04 não se confirma

| Param          | Onde aparece                                                      | Idêntico? |
| -------------- | ----------------------------------------------------------------- | --------- |
| `per_page`     | 6/6 (`integer`, min 1, max 100)                                    | sim       |
| `direction`    | 6/6 (`$ref DirecaoOrdenacao`)                                      | sim       |
| `cursor`       | 6/6 (`string`)                                                     | sim       |
| `sort`         | 6/6, enum próprio por recurso                                      | por desenho, fica |
| `estado`       | 3× `$ref FiltroEstadoRegisto` (categorias, entidades, utilizadores), 1× `$ref EstadoDocumento` (documentos), ausente em roles e tipos-documento | **não** |
| `id_categoria` | só `tipos-documento.index`                                         | irrelevante (1×) |

O `estado` de `documentos.index` é um filtro de estado do pipeline, não o filtro de SoftDelete —
tem tipo e semântica diferentes. Não pode ser um único `components.parameters` partilhado pelas 6.

## O que muda

**`app/Shared/OpenApi/` (infra de geração do contrato):**

- `InferidorRespostasApiResponse` — `construirEnvelopeDeDados()` deixa de devolver `KeyedArrayType`
  anónimo e passa a devolver um tipo próprio, nomeável.
- Classe(s) nova(s): um tipo `Type` do Infer para o envelope de dados + uma `TypeToSchemaExtension`
  com `reference()` que lhe dá nome e o regista em `components.schemas` (registada em
  `Scramble::registerExtensions`, como as duas extensões já existentes).
- Um `DocumentTransformer` novo (ao lado de `TransformadorRespostasErro`) para o que não é
  alcançável pela via de tipos: extrair `links`/`meta` do envelope paginado e promover os query
  params a `components.parameters`.
- Possivelmente um catálogo (à imagem de `CatalogoEnvelopesErro`) como fonte única dos nomes.

**`app/Providers/ScrambleServiceProvider.php`** — registo das extensões/transformers novos.

**`openapi.yaml`** — regenerado: 33 respostas e 6 conjuntos de query params passam a `$ref`;
`components.schemas` e `components.parameters` ganham entradas novas. **Forma dos dados em runtime
inalterada.**

**Testes** — `tests/Feature/OpenApi/ContratoInvariantesTest.php` ganha o espelho do teste já
existente para `requestBody` («não deixa nenhum requestBody inline»), agora para respostas 2xx e
query params; testes unitários das classes novas em `tests/Unit/Shared/OpenApi/`.

**SYSTEM_SPEC** — `docs/system_spec/04-infra/contrato-openapi.md` (mecanismo de nomeação do
envelope de sucesso e da paginação) e, se nascer ficheiro novo, `00-index.md`.

## O que NÃO muda

- **O JSON devolvido em runtime.** Nenhum Controller, Action, Resource ou `ApiResponse` muda de
  comportamento. `ApiResponse` em si não é tocado.
- `sort` continua parâmetro por operação com enum próprio por recurso (`CampoOrdenacaoDocumentos`,
  …) — é intencional, não duplicação.
- `id_categoria` (`tipos-documento.index`) fica inline: aparece uma única vez, não há dedup a fazer.
- Os envelopes de erro (`CatalogoEnvelopesErro`, `TransformadorRespostasErro`, `RespostaErroDominio`)
  ficam como estão; servem de referência, não são refeitos.
- `devolverVazio` (204, corpo nulo) e `devolverColeccao` (sem utilizadores em código) não são
  afetados.
- `findocprocessor-frontend` — nenhum ficheiro tocado. O ajuste ao `gen-models.mjs` é issue separada
  nesse repo, aberta depois de os nomes ficarem fixados aqui.
- `config/scramble.php` — sem alterações (a configuração do gerador vive no ServiceProvider).

## Riscos identificados

1. **Colisão silenciosa de nomes de schema (o risco central).** Em
   `TypeTransformer::handleUsingExtensions()`, se `reference()` devolver um nome já registado, o
   `toSchema()` **nem chega a ser chamado** e a referência existente é reutilizada. Como
   `DocumentoResource` produz duas formas distintas (com e sem relações obrigatórias), um nome
   derivado só da classe do Resource faria a segunda forma desaparecer sem erro — as respostas de
   `documentos.show`/`update`/`store` passariam a apontar para o schema errado, e o CI não
   distinguiria isso de uma regeneração legítima.

2. **Determinismo byte a byte.** `composer test:openapi` compara o ficheiro exatamente.
   `Reference::getUniqueName()` passa por `Components::uniqueSchemaName()`, que desambigua por
   sufixo consoante a **ordem de registo** — um nome gerado a partir de uma travessia com ordem
   instável (ex.: iteração sobre `paths` dependente da ordem de registo das rotas) produz diffs de
   CI que parecem regressão de contrato e não são.

3. **Cache do `TypeTransformer`.** A chave de cache é `$type::class.'|'.$type->toString()`
   (`TypeTransformer::getCacheKey()`). Um tipo de envelope novo cujo `toString()` não distinga o
   recurso interno devolveria o mesmo schema para recursos diferentes — mesma classe de falha do
   risco 1, por outra via.

4. **`Scramble::throwOnError()` está ligado.** Qualquer erro nas extensões novas rebenta a geração
   em vez de degradar em silêncio — é o comportamento desejado, mas significa que um erro parte
   `composer test` inteiro, não só o contrato.

5. **Prefixo `Error` é significativo** para o `gen-models.mjs` (decide `errors.ts` vs `.model.ts`).
   Os nomes novos não podem começar por `Error`, nem colidir com os schemas já existentes
   (`CategoriaDocumento`, `Documento`, `Entidade`, `Role`, `TipoDocumento`, `Token`, `Utilizador`,
   `Pedido*`, `Campo*`, `Filtro*`, …).

6. **CA-02 e CA-04 assentam em números/premissas que a medição não confirma** (27+6 em vez de 33
   simples; `estado` não é idêntico nas 6 operações). Os critérios têm de ser reescritos na Spec com
   os números reais, ou fecham-se com uma leitura que não corresponde ao contrato.

7. **Cobertura a 100%.** `composer test:coverage` exige 100% — classes novas de infra precisam de
   testes unitários próprios, não basta o contrato regenerado passar. (WRN-034: o gap de 99.8% no
   `AppServiceProvider` é pré-existente na `main`, não confundir.)

## Questões em aberto

**Q1 — Como tratar as 4 respostas cujo `data` é uma variante `allOf`?** (bloqueia o desenho)
   - (a) nome com discriminador de variante (ex.: `EnvelopeDocumentoComRelacoes` a par de
     `EnvelopeDocumento`) — cobre as 33, mas o nome fica dependente da análise de eager-load, que
     muda se um `whenLoaded` mudar;
   - (b) promover só quando `data` é `$ref` puro, deixando as 4 inline — determinístico e simples,
     mas cobre 23 das 27 e falha a leitura literal do CA-02;
   - (c) promover primeiro a própria variante a schema nomeado (`DocumentoComRelacoes`) e envelopar
     depois — mais schemas, contrato mais explícito, mais superfície nova para o frontend.
   Recomendação: **(a)**, com o discriminador derivado do conjunto de campos obrigatórios extra
   (determinístico) — mas é decisão tua.

**Q2 — Convenção de nomes dos schemas do envelope de sucesso.** `EnvelopeDados<Recurso>` (segue a
   issue), `Envelope<Recurso>` (mais curto) ou `<Recurso>Envelopado`? Afeta os nomes de ficheiro que
   o frontend vai gerar.

**Q3 — Âmbito do CA-03.** Nomear só `links` e `meta` (leitura literal do CA), ou também o envelope
   paginado completo por recurso (`EnvelopePaginado<Recurso>`)? Só `links`/`meta` deixa os 6 objetos
   `{data, links, meta}` ainda inline, com dois `$ref` lá dentro.

**Q4 — Nomes de `components.parameters` e tratamento do `estado`.** Nomes em PT
   (`ParametroPorPagina`, `ParametroDirecao`, `ParametroCursor`) ou colados ao nome do param
   (`PerPage`, `Direction`, `Cursor`)? E o `estado`: um `components.parameters` para o
   `FiltroEstadoRegisto` (3 operações) e o de `documentos.index` fica inline, ou dois parâmetros
   nomeados distintos, ou nenhum?

**Q5 — Repartição do mecanismo.** Confirmas a divisão «envelope de sucesso por
   `TypeToSchemaExtension` + `reference()`; paginação e query params por `DocumentTransformer`»? A
   alternativa é fazer tudo em `DocumentTransformer` pós-geração — mais uniforme com o padrão dos
   erros e mais fácil de tornar determinístico, mas deixa o `construirEnvelopeDeDados()` a produzir
   `KeyedArrayType` anónimo, contrariando o CA-02 à letra.
   Nota: a via `@schemaName`/`#[SchemaName]` mencionada no CA-01 **não serve sozinha** — o
   `ClassBasedReference` só sabe nomear **classes reais**, pelo que um DTO `EnvelopeDados` com
   `@template` daria **um único** schema partilhado pelas 27 respostas, exatamente o que a issue
   diz que não se quer.

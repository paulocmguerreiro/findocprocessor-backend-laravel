# System Spec — Infra: Envelopes e parâmetros reutilizados no contrato OpenAPI

> Continuação de `04-infra/contrato-openapi.md` (mecanismo de geração, `ScrambleServiceProvider`,
> classes de erro). Este ficheiro cobre as classes de `app/Shared/OpenApi/` responsáveis por dar
> nome ao envelope de sucesso, à paginação e aos query params de listagem reutilizados em
> `components`.

---

## `EnvelopeDados` + `CatalogoEnvelopesSucesso` + `EsquematizadorEnvelopeDados`

Dão nome ao envelope de sucesso `{ data: <recurso> }`, hoje `$ref Envelope<Recurso>` (ou
`Envelope<Recurso>ComRelacoes` nas variantes de eager-load) em vez de inline em cada resposta 2xx.

- `EnvelopeDados` — classe marcadora, sem membros próprios de domínio; só dá nome de classe ao
  `Generic` que representa o envelope no sistema de tipos do Infer (mesmo papel que
  `CursorPaginator::class` tem para o gerador nativo do Scramble). Define `MARCA_SEM_CACHE`: um
  atributo fora da lista que `TypeTransformer::shouldCache()` tolera
  (`docNode`/`format`/`file`/`line`). É necessário porque `shouldCache()` exclui `JsonResource` da
  cache — a forma de um Resource depende da análise de eager-load, que não aparece no `toString()`
  do tipo — mas o `Generic` do envelope embrulha um Resource sem herdar essa exclusão por si só; sem
  `MARCA_SEM_CACHE`, as respostas de variantes diferentes do mesmo Resource (ex.: `Documento` puro
  vs. `Documento` com `categoria`/`cliente`/`fornecedor`) colapsam **silenciosamente** no mesmo
  schema.
- `CatalogoEnvelopesSucesso` — fonte única dos nomes: `Envelope<Recurso>` para o `$ref` puro,
  `Envelope<Recurso>ComRelacoes` para a variante de eager-load, resolvida por um mapa constante
  indexado por recurso + campos obrigatórios extra. O discriminador `ComRelacoes` vem de catálogo
  explícito, não de concatenar os nomes dos campos — mantém-se legível e não muda sozinho quando um
  `whenLoaded()` muda. Variante sem entrada no catálogo → `\InvalidArgumentException`.
- `EsquematizadorEnvelopeDados` — `TypeToSchemaExtension`: `shouldHandle()` aceita o `Generic` de
  `EnvelopeDados`; `reference()` transforma o tipo interno e decide o nome via
  `CatalogoEnvelopesSucesso` (`$ref` puro → nome simples; `allOf` cujo primeiro item é `$ref` →
  variante; qualquer outra forma → `null`, o envelope fica inline); `toSchema()` produz
  `{ data: <recurso> } ` com `data` obrigatório.

---

## `TransformadorEnvelopePaginado`

`DocumentTransformer`, registado depois de `TransformadorRespostasErro`. Por operação, na resposta
200 cujo schema é `{ data (array de $ref), links, meta }`: regista `LinksPaginacao` e
`MetaPaginacao` uma vez cada (idempotente, via `hasSchema()`), regista `EnvelopePaginado<Recurso>`
com os três campos já referenciados, e substitui o schema da resposta pela referência. O nome do
recurso vem do `$ref` dos items de `data` — nunca da ordem de travessia do documento, para não
quebrar o determinismo byte a byte (`--verificar`).

---

## `CatalogoParametrosListagem` + `NormalizadorParametrosListagem`

Promovem a `components.parameters` os query params de listagem que se repetem **tal e qual** em
duas ou mais operações — nunca por via de `DocumentTransformer`/`Components`: o gerador do Scramble
só suporta `schemas`, `responses` e `securitySchemes` em `components` (`Support/Generator/Components.php`),
e `TransformadorRespostasErro::removerValidacaoImpossivel()` decide se há 422 testando
`$parametro instanceof Parameter && $parametro->in === 'query'` — trocar por referência antes desse
passo correr faria as 6 listagens perderem o 422. Por isso o normalizador opera sobre o **array já
serializado** do documento, depois de todos os `DocumentTransformer` (incluindo o de erros).

- `CatalogoParametrosListagem` — mapa constante nome do query param → nome em
  `components.parameters`: `per_page` → `ParametroPorPagina`, `direction` → `ParametroDirecao`,
  `cursor` → `ParametroCursor`, `estado` tipado `$ref FiltroEstadoRegisto` → `ParametroEstadoRegisto`.
  A correspondência é por nome **e** por schema — o `estado` de `documentos.index`
  (tipado `EstadoDocumento`, ocorrência única) não coincide com o `FiltroEstadoRegisto` das outras 3
  listagens, apesar do mesmo nome de parâmetro, e fica inline sem qualquer caso especial no código.
  `sort` (enum próprio por recurso) e `id_categoria` (ocorrência única) ficam de fora por desenho.
- `NormalizadorParametrosListagem::normalizarParametros()` — recebe o array do documento, extrai os
  parâmetros catalogados para `components.parameters`, substitui cada ocorrência por
  `$ref` **na posição original** (nunca reordena a lista de parâmetros da operação) e ordena as
  chaves de `components.parameters` (o `Components::toArray()` nativo só ordena `schemas`). Sem
  correspondência exacta de nome + schema, o parâmetro fica intacto.

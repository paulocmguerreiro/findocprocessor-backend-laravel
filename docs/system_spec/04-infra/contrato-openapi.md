# System Spec — Infra: Geração do contrato OpenAPI

> `app/Shared/OpenApi/`, `app/Console/Commands/GerarOpenApiCommand.php`,
> `app/Providers/ScrambleServiceProvider.php`, `config/scramble.php`

O `openapi.yaml` na raiz **nunca é escrito ou editado à mão** — é gerado a partir do código com
`dedoc/scramble ^0.13.39` (`require-dev`). `composer test:openapi` (`openapi:gerar --verificar`)
corre na pipeline `composer test` e falha quando o ficheiro em disco diverge do que o código
produz: uma alteração de contrato sem regeneração parte o CI.

> Os 6 requisitos que toda a feature com endpoints tem de cumprir para sair bem representada no
> contrato (nomes de schema, descrições, `Rule::enum`, erros de domínio) estão em
> `02-shared/contratos-por-camada.md`, não aqui — este ficheiro documenta o **mecanismo** de
> geração, não os requisitos que o código anota.

---

## Comando `openapi:gerar`

```bash
php artisan openapi:gerar               # escreve openapi.yaml
php artisan openapi:gerar --verificar   # não escreve; exit 1 se divergir do código
php artisan openapi:gerar --destino=... # caminho alternativo (testes)
```

`Dedoc\Scramble\Generator` produz a estrutura em memória; o comando serializa-a em YAML via
`Symfony\Component\Yaml\Yaml::dump()` (o `scramble:export` nativo só escreve JSON, e o contrato é
consumido pelo frontend em YAML). `--verificar` compara **byte a byte** — qualquer diferença de
ordenação ou de versão do `dedoc/scramble` falha `composer test` com um diff que parece regressão
de contrato e não é; um bump de dependência tem sempre de trazer a regeneração no mesmo commit.

`GeradorContratoOpenApi` é o seam único entre `Generator` e a normalização de query params
(`NormalizadorParametrosListagem::normalizarParametros()`, ver abaixo): tanto o comando como
`tests/Pest.php` (`contratoOpenApiGerado()`) passam por ele. Um segundo ponto de invocação do
normalizador avaliaria um documento diferente do que é escrito em disco.

---

## `ScrambleServiceProvider`

Regista, no `boot()`:

- **`Scramble::throwOnError()`** — sem isto o gerador engole em silêncio qualquer erro de análise e
  produz um documento incompleto; inaceitável para um artefacto verificado em CI.
- **`Scramble::ignoreDefaultRoutes()`** — impede o registo de `/docs/api`/`/docs/api.json` (UI e
  JSON gerados em runtime pelo próprio pacote). O projeto já serve `/docs` e `/openapi.yaml` a
  partir do ficheiro commitado (`routes/web.php`, condicionado a `! app()->isProduction()`); um
  segundo documento gerado em runtime podia divergir do que o CI verifica.
- **Extensões** — `InferidorRespostasApiResponse`, `InferidorCasesEnum`, `EsquematizadorEnvelopeDados`
  (ver abaixo).
- **`security_strategy`** — `MiddlewareAuthSecurityStrategy` deriva o requisito de autenticação do
  middleware da rota (`auth`, `auth:*`); scheme `SecurityScheme::http('bearer')`, sem
  `bearerFormat` (os tokens Sanctum são `{id}|{aleatório}`, não JWT).
- **`withDocumentTransformers(TransformadorRespostasErro::class, TransformadorEnvelopePaginado::class)`**
  — lista explícita e ordenada: `TransformadorEnvelopePaginado` corre **depois** do de erros porque
  não há sobreposição de âmbito entre os dois (um só toca em 2xx e em `parameters`, o outro só em
  4xx/429), e a ordem deve continuar a ser decisão, não acidente.

---

## Classes de `app/Shared/OpenApi/`

### `InferidorRespostasApiResponse`

`StaticMethodReturnTypeExtension` que ensina o gerador a ler `ApiResponse::devolverSucesso/
devolverCriado/devolverVazio/devolverPaginado`. Sem ela os Controllers só expõem o tipo de retorno
declarado (`JsonResponse`) e todas as respostas saem sem schema — os Controllers nunca devolvem
Resources directamente, sempre embrulhados em `ApiResponse`.

- `devolverSucesso`/`devolverCriado` → envelope `{ data: <recurso> }`, 200/201. `construirEnvelopeDeDados()`
  devolve um `Generic` de `EnvelopeDados` (não um `KeyedArrayType` anónimo) — é o tipo com nome de
  classe que `EsquematizadorEnvelopeDados` sabe reconhecer e nomear (ver abaixo). O recurso nunca é
  nulo: `getArg()` do Scramble devolve sempre um `Type` (o seu próprio `UnknownType` por omissão),
  logo o método recebe `Type $recurso`, não `?Type`.
- `devolverVazio` → 204, corpo `null`.
- `devolverPaginado` → o tipo do argumento `coleccao` é devolvido tal qual: o gerador já sabe
  transformar `AnonymousResourceCollection` no envelope `data`/`links`/`meta`; o nome do schema
  paginado é dado depois, por `TransformadorEnvelopePaginado` (ver abaixo).
- `devolverColeccao` → sem caso (`default => null`): não tem utilizadores em código hoje; a
  primeira feature que a use faz este `match` falhar de forma visível (schema sem tipo), não em
  silêncio.

### `EnvelopeDados` + `CatalogoEnvelopesSucesso` + `EsquematizadorEnvelopeDados`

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

### `TransformadorEnvelopePaginado`

`DocumentTransformer`, registado depois de `TransformadorRespostasErro`. Por operação, na resposta
200 cujo schema é `{ data (array de $ref), links, meta }`: regista `LinksPaginacao` e
`MetaPaginacao` uma vez cada (idempotente, via `hasSchema()`), regista `EnvelopePaginado<Recurso>`
com os três campos já referenciados, e substitui o schema da resposta pela referência. O nome do
recurso vem do `$ref` dos items de `data` — nunca da ordem de travessia do documento, para não
quebrar o determinismo byte a byte (`--verificar`).

### `CatalogoParametrosListagem` + `NormalizadorParametrosListagem`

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

### `InferidorCasesEnum`

`StaticMethodReturnTypeExtension` que ensina o gerador que `<Enum>::from()` devolve o **enum**, não
o seu valor de suporte (`string`). Sem esta extensão, `Permissao::from($permissao->name)` no
`RoleResource` saía como `string` em vez de `$ref` ao enum — o frontend perdia a verificação de
exaustividade. Cobre apenas `from()` — o projecto nunca usa `tryFrom()` para converter valores do
domínio (RN-02) e o caso nulo seria código sem utilizador.

**Só a chamada directa é inferida.** Um docblock `@return list<Permissao>`, um método privado
tipado, `array_map(Permissao::from(...), ...)` ou `Collection::map()` com closure explícito
continuam a inferir `string` — o analisador segue o tipo de retorno da função de mais alto nível
que vê. Só um case literal (`Permissao::X`) ou uma chamada directa a `::from()` sai como `$ref`; é
por isso que `RoleResource::toArray()` chama `Permissao::from()` dentro de um `map()` cujo retorno é
o próprio valor da chamada, sem passar por uma função intermédia.

### `CatalogoEnvelopesErro`

Fonte única dos **8 envelopes de erro** do contrato (5 genéricos + 3 de domínio) — o corpo
`{status, detail[, errors]}` nasce do handler de excepções em `bootstrap/app.php` e não corresponde
a nenhuma classe PHP, logo não é inferível a partir do código. Detalhe completo (schemas, mapeamento
de excepção → envelope): `02-shared/http.md`.

### `RespostaErroDominio` (atributo)

```php
#[RespostaErroDominio(TransicaoInvalidaException::class)]
```

`#[Attribute(TARGET_METHOD | IS_REPEATABLE)]` colocado no método do Controller. Existe porque o
`#[Response]` nativo do Scramble resolve o `type` como tipo PHP, e os envelopes `Error*` não são
classes — o atributo próprio é lido pelo `TransformadorRespostasErro`, que liga a excepção ao
envelope nomeado do `CatalogoEnvelopesErro`. Repetível: um endpoint que lance mais do que uma
excepção de domínio declara-as todas.

### `TransformadorRespostasErro`

`DocumentTransformer` (`withDocumentTransformers`), aplicado depois do documento gerado, por
operação:

1. Substitui as respostas de erro inferidas do Laravel pelos 5 envelopes genéricos reais.
2. Remove respostas de erro órfãs de `components.responses` (as que ficaram sem operação a
   referenciá-las depois do passo 1).
3. `removerValidacaoImpossivel` — remove o 422 sobre-declarado nas operações cujo `rules()` está
   vazio (nada a validar, logo nunca pode devolver 422 de validação).
4. `declararErrosDeDominio` — lê `#[RespostaErroDominio]` do método do Controller e acrescenta o
   422 com o envelope de domínio certo. **Corre sempre depois do passo 3, nunca antes** (RN-04): o
   `POST /entidades/{principal}/agrupar-com/{secundaria}` não tem `requestBody` nem query
   parameters, logo o passo 3 remove-lhe o 422 — declarar o erro de domínio antes fá-lo-ia
   desaparecer outra vez, que é exactamente a regressão que motivou o Bloco 1-bis.
5. `acrescentar429SeHouverThrottle` — toda a rota com middleware `throttle:*` ganha o 429
   (`ErrorDemasiadosPedidos`) na resposta.

---

## Requisito 6 — exceções de domínio declaradas (verificação)

`tests/Feature/OpenApi/ExcecoesDeclaradasTest.php` percorre `app/` por reflexão, recolhe toda a
subclasse de `DomainException`, e falha se alguma não aparecer em pelo menos uma declaração
`#[RespostaErroDominio]` de um Controller. É a formulação **fraca-mas-robusta** (Spec, questão 4):
seguir o `@throws` de uma Action até ao Controller que a invoca não é expressável no DSL de
`arch()` e seria frágil ao ponto de acabar desligada; esta verificação apanha exactamente o modo de
falha observado — uma excepção que existe e não está declarada no contrato.

---

## Testes (excepção documentada ao padrão dual)

Ver `07-testing/01-padrao-dual.md` — as classes deste ficheiro são infra partilhada, não Actions de uma feature
slice, pelo que o padrão dual (`tests/Unit/Features/` + `tests/Feature/Features/` por Action) não
se aplica tal qual.

---

## Config (`config/scramble.php`)

Publicado do pacote, sem alterações estruturais — ver `06-config/05-scramble.md` para as chaves relevantes
(`api_path`, `info`, `ui`).

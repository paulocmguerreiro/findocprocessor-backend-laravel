# System Spec — Shared: HTTP

> `app/Shared/Http/`

---

## `ApiResponse` — `App\Shared\Http\ApiResponse`

Factory estática `final` para respostas de sucesso. Único ponto de saída de respostas nos controllers.

| Método | HTTP | Estrutura |
|---|---|---|
| `devolverSucesso(JsonResource $recurso): JsonResponse` | 200 | `{ "data": { ... } }` |
| `devolverCriado(JsonResource $recurso): JsonResponse` | 201 | `{ "data": { ... } }` |
| `devolverVazio(): JsonResponse` | 204 | body vazio |
| `devolverPaginado(AnonymousResourceCollection $coleccao): JsonResponse` | 200 | `{ "data": [...], "links": {...}, "meta": {...} }` — cursor pagination |
| `devolverColeccao(ResourceCollection $coleccao, array $meta = []): JsonResponse` | 200 | `{ "data": [...], "meta": { ... } }` |

- `devolverPaginado` delega em `$coleccao->response()` — o Laravel resolve automaticamente `links` e `meta` do `CursorPaginator`
- `$meta` de `devolverColeccao` é fornecido explicitamente pelo caller (uso para colecções não paginadas)
- Não injectable — formatação pura sem lógica de negócio
- Classe `final` — não extensível

### Payloads completos por método

**`devolverSucesso` / `devolverCriado`** (200 / 201):
```json
{
  "data": {
    "id": "019741b2-...",
    "nome": "Fatura de Fornecedor",
    "slug": "fatura-de-fornecedor",
    "tipo_movimento": "debito"
  }
}
```

**`devolverVazio`** (204): body vazio, sem conteúdo.

**`devolverPaginado`** (200 — cursor pagination):
```json
{
  "data": [
    { "id": "019741b2-...", "nome": "Fatura", "slug": "fatura", "tipo_movimento": "debito" }
  ],
  "links": {
    "first": null,
    "last": null,
    "prev": "https://.../api/categorias-documento?cursor=eyJpZCI6...",
    "next": "https://.../api/categorias-documento?cursor=eyJpZCI6..."
  },
  "meta": {
    "path": "https://.../api/categorias-documento",
    "per_page": 15,
    "next_cursor": "eyJpZCI6...",
    "prev_cursor": null
  }
}
```

**`devolverColeccao`** (200 — colecção não paginada):
```json
{
  "data": [ { "id": "...", "nome": "..." } ],
  "meta": { "total": 3 }
}
```

---

## Cursor pagination — convenção obrigatória

Todas as listagens da API usam **cursor pagination (keyset)** — `cursorPaginate()`. **Nunca** `paginate()` com OFFSET.

| Aspecto | Regra |
|---|---|
| Método de paginação | `cursorPaginate()` — keyset, estável sob inserções concorrentes |
| OFFSET (`paginate()`, `simplePaginate()`) | **Proibido** — degrada em datasets grandes e produz duplicados/saltos |
| Tamanho de página | parâmetro `per_page` no request; valor máximo validado (≤ 100) no FormRequest |
| Ordenação | campo de ordenação exposto como **enum** (nunca string livre) + direcção via `DirecaoOrdenacao` |
| Cursor | opaco, base64 — o cliente nunca o constrói; segue `links.next` / `links.prev` |

Razões: o keyset não usa `OFFSET N`, logo não relê N linhas a cada página, e mantém-se correcto mesmo que registos sejam inseridos/removidos entre pedidos.

A resposta de uma listagem é sempre produzida por `ApiResponse::devolverPaginado()`.

---

## Exception Handler (`bootstrap/app.php`)

Configurado via `withExceptions()`. Cinco closures `render()` por ordem de especificidade.

Todos os handlers verificam `$request->expectsJson()` — devolvem `null` para requests HTML.

**Payload de erro (Problem Details RFC 7807 simplificado):**

```json
{ "status": <int>, "detail": "<string PT>" }
// 422 inclui também: "errors": { "campo": ["mensagem"] }
```

**Mapeamento de excepções:**

| Excepção no closure | HTTP | `detail` |
|---|---|---|
| `ValidationException` | 422 | "Os dados fornecidos são inválidos." + `errors` por campo |
| `NotFoundHttpException` | 404 | "Recurso não encontrado." |
| `AccessDeniedHttpException` | 403 | "Sem permissão para aceder a este recurso." |
| `AuthenticationException` | 401 | "Não autenticado." |
| `Throwable` (fallback) | 500 | "Ocorreu um erro interno. Tente novamente mais tarde." |

> **Nota:** O Laravel converte `ModelNotFoundException` → `NotFoundHttpException` e `AuthorizationException` → `AccessDeniedHttpException` antes de invocar os callbacks (`prepareException()`). Os closures usam os tipos Symfony convertidos.

Stack traces nunca incluídos na resposta.

---

## Rate limiting (named limiters)

Limiters definidos em `App\Providers\AppServiceProvider::configurarRateLimiters()`. O grupo
`api` aplica `throttle:api` a **todas** as rotas da API (`$middleware->throttleApi()` em
`bootstrap/app.php`); limiters mais estritos são aplicados por rota.

| Limiter | Limite | Chave | Aplicação |
|---|---|---|---|
| `api` | 60/min | utilizador (id) ou IP | grupo `api` (global) |
| `login` | 5/min | email + IP | `POST /auth/login` (`throttle:login`) — anti brute-force |
| `upload` | 20/min | utilizador (id) ou IP | `POST /documentos/upload` (`throttle:upload`) — protege o `hash_file` de ficheiros até 10 MB |

Exceder qualquer limite devolve **429** com o payload Problem Details
(`detail: "Demasiados pedidos. Tente novamente mais tarde."`), tratado pelo closure
`HttpExceptionInterface` em `bootstrap/app.php`.

> Nota de testes: `ThrottleRequests` está **desligado por omissão** na suite; um teste que
> queira exercitar um limiter reactiva-o com `$this->withMiddleware(ThrottleRequests::class)`
> (ver `LoginThrottleTest`, `ReceberUploadDocumentoTest`).

---

## Exceptions (`app/Shared/Exceptions/`)

### `TransicaoInvalidaException`

**Ficheiro:** `app/Shared/Exceptions/TransicaoInvalidaException.php`

Lançada por `RegraTransicaoEstado` quando o par De→Para não consta do mapa central de transições.
Mapeada para `422` no exception handler (`bootstrap/app.php`) via o closure `render()` de
`ValidationException` — foi registada como um tipo distinto mas com o mesmo payload Problem Details.

**Payload 422:**
```json
{ "status": 422, "detail": "Transição de estado inválida: <De> → <Para>." }
```

**Nota:** A mensagem inclui os valores dos estados para facilitar o diagnóstico de clientes da API.
Não expõe stack traces.

---

## Envelopes de erro no contrato OpenAPI

O corpo dos erros (`{status, detail[, errors]}`) nasce dos closures acima e não corresponde a
nenhuma classe PHP, pelo que não é inferível pelo gerador do contrato (`04-infra/contrato-openapi.md`).
`App\Shared\OpenApi\CatalogoEnvelopesErro` é a fonte única dos **8 envelopes** que saem em
`components.schemas` do `openapi.yaml` — o prefixo `Error` é o que faz o gerador de tipos do
frontend construir a união `ApiError`.

| Schema | HTTP | `detail` | `errors`? |
|---|---|---|---|
| `ErrorNaoAutenticado` | 401 | "Não autenticado." | não |
| `ErrorSemPermissao` | 403 | "Sem permissão para aceder a este recurso." | não |
| `ErrorNaoEncontrado` | 404 | "Recurso não encontrado." | não |
| `ErrorValidacao` | 422 | "Os dados fornecidos são inválidos." | sim, por campo |
| `ErrorDemasiadosPedidos` | 429 | "Demasiados pedidos. Tente novamente mais tarde." | não |
| `ErrorTransicaoInvalida` | 422 | "Transição de estado inválida: de \<De\> para \<Para\>." | não |
| `ErrorDocumentoDuplicado` | 422 | "Já existe um documento com o mesmo conteúdo (…)." | não |
| `ErrorAgrupamentoInvalido` | 422 | "A entidade principal e a secundária têm de ser distintas." | não |

Os 3 últimos são as `DomainException` do projecto (`TransicaoInvalidaException`,
`DocumentoDuplicadoException`, `AgrupamentoInvalidoException`) — o handler de `DomainException` em
`bootstrap/app.php` devolve `{status, detail}` **sem** `errors`; declarar `ErrorValidacao` nestes
endpoints (como o contrato à mão fazia) prometia ao cliente um campo que nunca chega.

**Declaração por endpoint:** `#[RespostaErroDominio(<Excecao>::class)]` no método do Controller —
não automático, porque a análise estática do gerador não segue uma excepção lançada dentro de uma
Action até ao Controller que a invoca. Toda a subclasse de `DomainException` tem de aparecer em
pelo menos uma declaração, verificado por `tests/Feature/OpenApi/ExcecoesDeclaradasTest.php`
(requisito 6 de `02-shared/contratos-por-camada.md`). O 429 é automático — qualquer rota com
middleware `throttle:*` ganha `ErrorDemasiadosPedidos` sem anotação.

Mecanismo completo (`CatalogoEnvelopesErro`, `RespostaErroDominio`, `TransformadorRespostasErro`):
`04-infra/contrato-openapi.md`.

# System Spec — Shared: Contratos por Camada

> Checklist arquitectural por camada de uma feature slice. Cada item é uma invariante verificável (tipicamente por teste ou Larastan).

As features são construídas em três camadas implementadas em issues separadas: **modelo**, **persistência** e **lógica**. Cada camada tem um contrato próprio.

---

## Camada de Modelo

`migration + model + factory + policy + DTOs + resource + testes`

1. `HasUuids` como PK — nunca ID incremental.
2. Casts correctos para enums e tipos especiais (via método `casts()`).
3. `#[Table]`, `#[Fillable]` (e `#[Hidden]` quando há campos sensíveis) — atributos, não arrays.
4. `@property-read` para todas as colunas (tipagem completa para Larastan e IA).
5. Factory produz instâncias válidas para cada state definido.
6. DTOs: `final readonly class`; construtor valida invariantes e lança `\InvalidArgumentException`; Resource `final` em `app/Features/<Entidade>/` com `@mixin Model` e array shape em `toArray()`.

> Detalhe de Models em `03-models/00-convencoes-models.md`; de DTOs em `02-shared/padroes-dtos.md`.

---

## Camada de Persistência

`interface + repository + services + service provider + testes`

1. Interface do repositório declara todos os métodos com tipos completos (sem `mixed`, sem `array` não tipado).
2. Implementação (`<Nome>Interface` / `<Nome>`, sem prefixo `Eloquent`) é `final class` (não `readonly`) e satisfaz a interface (Larastan nível 9).
3. Implementação injecta o Model via construtor — nunca Facade nem `new Model()`.
4. Paginação usa `cursorPaginate()` — nunca `paginate()` com OFFSET.
5. Binding `interface → implementação` registado em `AppServiceProvider`.
6. Actions injectam a **interface**, nunca a implementação concreta.
7. Services com interface têm binding; services concretos têm justificação documentada.

> Critérios de quando usar Repository em `04-infra/repositories.md`.

---

## Camada de Lógica

`actions + controller + formrequests + jobs + events + observers + testes`

1. Cada operação tem a sua Action com método `handle()` único.
2. Controller não contém lógica de negócio — apenas dispatch.
3. Actions injectam interface do repositório (se existe) ou Eloquent directo apenas em CRUD simples (≤ 1 query, sem lógica partilhada).
4. `FormRequest::authorize()` chama a Policy — nunca `return true` hardcoded sem justificação.
5. Autorização dupla camada: `Gate::authorize()` no FormRequest **e** na Action (ver `02-shared/padroes-acoes.md`).
6. `fromRequest()` implementado nos DTOs correspondentes (quando existem FormRequests).
7. Events disparados **dentro** das Actions — nunca no Controller nem no Model.
8. Actions de escrita usam `DB::transaction()` com `@throws \Throwable` no `handle()` (ver `04-infra/transactions.md`).
9. Jobs assíncronos: `final class implements ShouldQueue`; `$tries` e `$timeout` declarados; queue definida; `ShouldQueueAfterCommit` se disparados dentro de transações (ArchTest garante isto para todo `Job` em `app/Jobs/`, ver `04-infra/queue-jobs.md`).

---

## Contrato OpenAPI — 6 requisitos

O `openapi.yaml` da raiz é **gerado a partir do código** (`php artisan openapi:gerar`) e nunca
escrito ou editado à mão. `composer test:openapi` corre na pipeline e falha quando o ficheiro
em disco diverge do que o código produz — uma alteração de contrato sem regeneração parte o CI.

Toda a feature que exponha endpoints cumpre os 6 requisitos abaixo. Nenhum é conselho: cada um
tem guarda automática, e a coluna diz qual.

| # | Requisito | Guarda automática |
| --- | --- | --- |
| 1 | `#[SchemaName]` em Resources e em FormRequests expostos no contrato | `tests/ArchTest.php` (Resources) + invariante "nenhum nome de schema herdado do basename" (FormRequests) |
| 2 | `<Acao><Feature>Request` no código, `Pedido<Acao><Feature>` no contrato | `tests/ArchTest.php` (sufixo) + invariante "prefixa com Pedido todo o schema de corpo de pedido" |
| 3 | Toda a operação tem descrição, em AO90, escrita como docblock no método do Controller | invariante "não deixa nenhuma operação sem descrição" |
| 4 | `Rule::enum(X::class)` em vez de `Rule::in(array_column(X::cases(), 'value'))` | `tests/ArchTest.php` |
| 5 | Nomes de schema em `^[A-Za-z][A-Za-z0-9]*$` | invariante "nomeia todos os schemas em ^[A-Za-z]…" |
| 6 | Toda a subclasse de `DomainException` declarada em pelo menos um Controller, via `#[RespostaErroDominio]` | `tests/Feature/OpenApi/ExcecoesDeclaradasTest.php`, por reflexão |

As invariantes do documento vivem em `tests/Feature/OpenApi/ContratoInvariantesTest.php` e correm
sobre o documento gerado em memória, não sobre o ficheiro commitado. Além dos 6 requisitos por
feature, esse ficheiro guarda o mecanismo de reutilização em `components` (ver
`04-infra/contrato-openapi-envelopes.md`): nenhuma resposta 2xx com corpo fica com schema inline (espelho da
invariante já existente para `requestBody`), nenhum dos 4 query params promovidos a
`components.parameters` fica inline em qualquer operação, as variantes de eager-load do mesmo
recurso mantêm-se distintas (guarda contra o colapso silencioso de `EnvelopeDados`), e nenhum nome
de schema novo começa por `Error` fora dos 8 envelopes de erro já existentes.

**Porquê cada um:**

- **1 e 2** separam o nome interno do nome público. Sem `#[SchemaName]`, o schema herda o
  `class_basename()` e o contrato promete `CategoriaDocumentoResource` em vez de `CategoriaDocumento`
  — nome de implementação a vazar para o cliente.
- **4** é o que faz um enum sair **nomeado** no contrato em vez de repetido inline em cada uso;
  é a condição para o gerador de tipos do cliente produzir constantes com exaustividade verificada.
- **5** é a única defesa contra colisão de basename entre schemas, cuja falha é silenciosa.
- **6** garante que uma exceção de domínio nova não fica por declarar. A verificação é deliberadamente
  fraca — presença em *algum* Controller, não rastreio do `@throws` até à Action — porque a estrita
  seria frágil ao ponto de acabar desligada.

### Nomes no contrato — classe (interno) vs. schema (público)

O nome de uma classe é interno; o nome que aparece no contrato é público e é lido por clientes que
não conhecem o código. São coisas distintas e nomeiam-se separadamente, com `#[SchemaName]`.

| Classe (interno)               | Schema (público)             |
| ------------------------------ | ----------------------------- |
| `CriarCategoriaRequest`        | `PedidoCriarCategoria`       |
| `ActualizarCategoriaRequest`   | `PedidoAtualizarCategoria`   |
| `CategoriaDocumentoResource`   | `CategoriaDocumento`         |
| `RoleResource`                 | `Role`                       |

- **FormRequests** — `<Acao><Feature>Request` no código, `Pedido<Acao><Feature>` no contrato.
  Só os que produzem corpo de pedido levam `#[SchemaName]`; os de listagem, leitura e eliminação
  têm `rules()` vazio ou só parâmetros de query e não geram schema.
- **Resources** — o nome do recurso, sem o sufixo `Resource`. Levam `#[SchemaName]` sempre.
- **Nomes de schema** batem `^[A-Za-z][A-Za-z0-9]*$` — sem `_`, `-` ou `.`.

```php
#[SchemaName('PedidoCriarCategoria')]
final class CriarCategoriaRequest extends FormRequest { /* ... */ }

#[SchemaName('CategoriaDocumento')]
final class CategoriaDocumentoResource extends JsonResource { /* ... */ }
```

**Enums na validação:** `Rule::enum(X::class)`, nunca `Rule::in(array_column(X::cases(), 'value'))`
— só a primeira forma faz o enum sair nomeado no contrato em vez de inline em cada uso. A chave da
mensagem PT correspondente é `.enum`, não `.in`.

---

## Transversal a todas as camadas

- `declare(strict_types=1)` em todos os ficheiros.
- Nomenclatura PT (ver `02-shared/convencoes-nomenclatura.md`).
- Tipagem sem `mixed` (ver `02-shared/padroes-tipagem.md`).
- 100% code coverage e 100% type coverage (`composer test`).
- Padrão dual de testes — Unit (programático) + Feature (HTTP) (ver `07-testing/01-padrao-dual.md`).

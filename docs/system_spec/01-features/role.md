# System Spec — Feature: Role

> `App\Features\Role\`

CRUD completo de roles (gestão de roles do sistema via Spatie Permission). Permite listar, ver, criar, actualizar e eliminar roles, com protecção de roles de sistema.

**Fluxo de dados:**
```
HTTP Request → FormRequest (autoriza + valida) → Controller (constrói DTO ou passa Role via RMB) → Action (autoriza + persiste) → Controller (formata com RoleResource) → ApiResponse
```

**Decisão arquitectural:** Sem Repository — Eloquent directo nas Actions (CRUD simples). Roles de sistema (`admin`, `utilizador`) são protegidos por `DomainException` na `EliminarRoleAction`.

**Autorização:** dupla verificação — FormRequest + Action. Policy: `RolePolicy` registada via `Gate::policy(Role::class, RolePolicy::class)` no `AppServiceProvider` (Spatie Role não é modelo da aplicação — não suporta `#[UsePolicy]`).

---

## Actions

| Classe | Namespace | Assinatura `handle()` | Descrição |
|---|---|---|---|
| `ListarRolesAction` | `App\Features\Role\Listar` | `handle(int $perPage, CampoOrdenacaoRoles $campoOrdenacao, DirecaoOrdenacao $direcaoOrdenacao): CursorPaginator<int, Role>` | Devolve página via cursor pagination com permissions eager-loaded |
| `VerRoleAction` | `App\Features\Role\Ver` | `handle(Role): Role` | Devolve role com permissions carregadas via `load('permissions')` |
| `CriarRoleAction` | `App\Features\Role\Criar` | `handle(CriarRoleDto): Role` | Cria role + syncPermissions; devolve com permissions carregadas |
| `ActualizarRoleAction` | `App\Features\Role\Actualizar` | `handle(Role, ActualizarRoleDto): Role` | Actualiza nome (se presente) + syncPermissions (substitui todas) |
| `EliminarRoleAction` | `App\Features\Role\Eliminar` | `handle(Role): void` | Elimina role; lança `DomainException` para roles de sistema |

---

## Enum de ordenação

`CampoOrdenacaoRoles` (`App\Features\Role\Listar`) — enum backed string:

| Case | Value | Descrição |
|---|---|---|
| `Nome` | `'name'` | Ordenar por nome do role |

---

## DTOs

Ambos `final readonly` com `fromRequest()`. `permissoes` é `array<int, string>` — os slugs vêm do
pedido como strings (validados por `Rule::enum(Permissao::class)`); a conversão para
`App\Shared\Enums\Permissao` acontece na Action, não no DTO.

| DTO | Namespace | Campos (tipo) | Invariantes (construtor) |
|---|---|---|---|
| `CriarRoleDto` | `Role\Criar` | `nome:string`, `permissoes:array<int,string>` | `nome` não-vazio (`\InvalidArgumentException`) |
| `ActualizarRoleDto` | `Role\Actualizar` | `nome:?string`, `permissoes:array<int,string>` | `nome` opcional — se `null`, o nome não é alterado (update parcial) |

`CriarRoleAction`/`ActualizarRoleAction` chamam
`$role->syncPermissions(array_map(Permissao::from(...), $dados->permissoes))` — `from()`, nunca
`tryFrom()` (RN-02): um slug fora do catálogo é um defeito e tem de falhar alto.

---

## FormRequests — validação de `permissoes` e nomes de schema

`CriarRoleRequest`/`ActualizarRoleRequest`: `permissoes.*` valida com
`[Rule::enum(Permissao::class), Rule::exists(Permission::class, 'name')]` — **os dois acumulados**,
não um a substituir o outro. O `enum` valida contra o catálogo fechado; o `exists` continua a apanhar
uma BD de desenvolvimento por migrar (slugs `*.actualizar` pré-AO90 ainda em BD). A chave de mensagem
PT correspondente ao `enum` é `permissoes.*.enum`.

`#[SchemaName]` no contrato: `CriarRoleRequest` → `PedidoCriarRole`, `ActualizarRoleRequest` →
`PedidoAtualizarRole` (`ListarRolesRequest` não gera schema — só parâmetros de query).

---

## Resource

`RoleResource` (`App\Features\Role\`) — serializa `id`, `nome`, `permissoes` (ordenadas
alfabeticamente). `#[SchemaName('Role')]` no contrato.

```php
/** @return array{id: int|string, nome: string, permissoes: array<int, Permissao>} */
public function toArray(Request $request): array
```

`permissoes` devolve `Permissao::from($permissao->name)` por elemento — cases do enum, não
`->value` — para o contrato referenciar o enum nomeado (`$ref`) em vez de `string`. `id` mantém-se
`int|string` (tipo inferido do modelo Spatie); `nome` mantém-se `string` — os roles são criados em
runtime com nome livre, logo o conjunto é aberto e prometer um enum ali seria mentir ao cliente
(`02-shared/enums.md`, secção `Permissao`).

---

## Roles de sistema protegidos

`EliminarRoleAction::ROLES_SISTEMA = ['admin', 'utilizador']` — constante privada. Lança `\DomainException('Não é possível eliminar um role de sistema.')` → handler converte para 422.

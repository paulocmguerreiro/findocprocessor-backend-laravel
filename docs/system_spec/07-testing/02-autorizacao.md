# System Spec — Testing: Autorização (helpers, describe(), matriz)

> Helpers globais de autenticação e a matriz de 3 estados obrigatória em qualquer Action/endpoint com `Gate::authorize`. Complementa `07-testing/01-padrao-dual.md`.

## Helpers globais de autenticação

Definidos em `tests/Pest.php`. Disponíveis em todos os ficheiros de teste (Unit e Feature).

| Helper                               | O que faz                                                       | Quando usar                                                                                                                             |
| ------------------------------------ | ----------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| `criarAdmin(): User`                 | Cria utilizador com role `admin`                                | Unit tests — `$this->actingAs(criarAdmin())`                                                                                            |
| `criarUtilizador(): User`            | Cria utilizador com role `utilizador`                           | Unit tests — `$this->actingAs(criarUtilizador())`                                                                                       |
| `criarEAutenticarAdmin(): User`      | Cria admin + `Sanctum::actingAs($u, ['api'])`                   | Feature tests — `beforeEach(fn(): User => criarEAutenticarAdmin())`                                                                     |
| `criarEAutenticarUtilizador(): User` | Cria utilizador + `Sanctum::actingAs($u, ['api'])`              | Feature tests — testes 403 fora do `describe`                                                                                           |
| `criarEAutenticarSemRole(): User`    | Cria utilizador **sem role** + `Sanctum::actingAs($u, ['api'])` | Feature tests — estado "SEM permissão → 403" nas **leituras** (`utilizador` tem `*.ver`, logo o 403 de leitura exige um actor sem role) |

O `beforeEach` global em `Pest.php` invoca `forgetCachedPermissions()` antes de cada teste — não é necessário repeti-lo nos ficheiros individuais.

### Padrão `describe()` por role — Unit tests

```php
describe('como admin', function (): void {
    beforeEach(fn () => $this->actingAs(criarAdmin()));

    it('happy path...', function (): void { ... });
    it('rollback...', function (): void { ... });
});

describe('sem permissão de escrita', function (): void {   // ou 'leitura' para Ver/Listar
    beforeEach(fn () => $this->actingAs(criarUtilizador())); // ou User::factory()->create() se sem role
    it('lança AuthorizationException...', function (): void { ... });
});
```

Ordem obrigatória: `'como admin'` primeiro, `'sem permissão'` depois.

Para actions sem Gate (ex: `RemoverMarcacaoEmpresaMaeAction`) — não usar `describe()`, sem setup de autenticação.

### Padrão `describe()` por role — Feature tests

```php
describe('autenticado', function (): void {
    beforeEach(fn (): User => criarEAutenticarAdmin());
    // testes happy path e validações — sem alteração
});

it('utilizador sem permissão recebe 403', function (): void {
    criarEAutenticarUtilizador();
    $this->postJson(...)->assertForbidden();
});

it('guest sem token recebe 401', function (): void {
    $this->postJson(...)->assertUnauthorized();
});
```

Para endpoints com acesso de leitura ao role `utilizador`, usar `criarEAutenticarUtilizador()` no teste 200.

---

## Matriz de autorização obrigatória (3 estados)

A autorização não tem "papéis" como actores. `admin` e `utilizador` são apenas **configurações de permissões** (conjuntos de abilities) e só existem como actor quando há login efectuado. O que distingue o resultado de uma operação são **três estados**, definidos pela relação entre o utilizador e a **permissão daquela operação**:

| Estado                          | Como reproduzir                                                   | HTTP                 | Action (`Gate::authorize`) |
| -------------------------------- | ----------------------------------------------------------------- | --------------------- | --------------------------- |
| **Sem autenticação** (guest)    | sem token (HTTP) / `auth()->logout()` (Action)                    | **401**              | `AuthorizationException`   |
| **Autenticado COM a permissão** | utilizador cuja config de permissões inclui a ability da operação | **2xx** (happy path) | executa                    |
| **Autenticado SEM a permissão** | utilizador cuja config **não** inclui a ability da operação       | **403**              | `AuthorizationException`   |

Pontos a reter:

- **`admin` e `utilizador` não são actores distintos** — são configs de permissões. O _mesmo_ `utilizador` está "COM a permissão" numa leitura (`documentos.ver`) → 200, e "SEM a permissão" numa escrita → 403. O estado depende da **operação**, não da identidade. Por isso o teste escolhe a config que produz cada estado: hoje `admin` materializa "COM" em tudo; `utilizador` materializa "COM" nas leituras e "SEM" nas escritas; um utilizador sem role nenhuma materializa "SEM" até nas leituras.
- **Guest não acede a nada da API exceto `login`.** `POST /api/auth/login` é a única rota pública; todas as outras exigem token e devolvem **401** sem ele. O teste de guest confirma exactamente isso.
- **As duas camadas (HTTP e Action)** cobrem-se independentemente — a dupla camada de autorização exige testar ambas. Na camada Action não existe "401" (não há HTTP): tanto o guest como o autenticado-sem-permissão resultam em `AuthorizationException`.
- **Actions de sistema (background, sem `Gate`)** ficam **fora** desta matriz — não há autorização a testar. Correm sem utilizador autenticado; o teste verifica que executam sem login e que a `EtapaDocumento` fica como passo de sistema (`id_utilizador = null`). Ex.: as transições `Marcar*` do Documento (ver `02-shared/padroes-acoes.md`).

> **Falha sempre que falte autorização real.** Se a Policy devolver `true` incondicionalmente, os estados "sem permissão" e "guest" passam por engano e a lacuna fica mascarada. A Policy tem de usar `hasPermissionTo(...)` — ver checklist em `04-infra/autorizacao.md`.

**Distinção 403 vs 401:** `403` é utilizador autenticado **sem** a permissão (a Policy nega); `401` é ausência de autenticação (middleware Sanctum bloqueia antes da Policy). Na camada Action o guest dá `AuthorizationException` (não 401) — o primeiro parâmetro do método de Policy ser `User` (não `?User`) faz o Laravel negar guests automaticamente.

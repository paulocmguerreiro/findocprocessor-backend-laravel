# System Spec — Testing: Padrão dual (Unit + Feature)

> Padrão dual obrigatório por feature slice. Stack: Pest 5 (PHPUnit 13) + Mockery.

Cada Action tem testes em **dois locais distintos** com responsabilidades separadas. Não são redundantes — cobrem dois contextos de invocação diferentes.

```
tests/Unit/Features/<Feature>/<Nome>ActionTest.php   ← programático/interno
tests/Feature/Features/<Feature>/<Operação>Test.php  ← HTTP/externo
```

---

## BD partilhada — proibido reconstruir a meio de um teste

Todos os workers Pest em paralelo partilham a **mesma** BD MySQL (`findocprocessor_testing`); o
isolamento entre testes é o wrapper transaccional do `RefreshDatabase` (rollback no fim de cada teste),
**não** uma BD por worker.

**Nunca** usar o trait `DatabaseMigrations`, `RefreshDatabase` com `migrate:fresh`, nem chamar
`Artisan::call('migrate:fresh'|'migrate:refresh')` dentro de um teste ou do seu setup: largar/recriar
tabelas na BD partilhada parte os testes concorrentes de outros workers (flake não-determinístico).
Estado de esquema/dados incompatível com o wrapper transaccional isola-se por **interface + fake**
(substituir a dependência), nunca reconstruindo a BD.

---

## `tests/Unit/Features/<Feature>/` — programático (sem HTTP)

**O que testa:** a Action directamente, fora do contexto HTTP — porque as Actions são invocadas em Jobs, Events, Artisan e testes de integração, não só via HTTP.

**Como instanciar:**

```php
// Action sem dependências
$resultado = (new VerEntidadeAction())->handle($entidade);

// Action com dependências — app() para injecção automática
$resultado = app(CriarEntidadeAction::class)->handle($dto);
```

**Cobertura obrigatória:**

- Happy path — devolve o valor esperado.
- Ambos os overloads quando a assinatura é `Model|string` (objecto **e** UUID string).
- Rollback: model event (`creating`, `saved`, `deleting`) lança excepção dentro da transação e o teste verifica que o estado não foi alterado na BD.
- Regras de negócio (ex: unicidade de Empresa Mãe, invariantes de domínio).
- 404: `findOrFail` com UUID inexistente → `ModelNotFoundException`.
- Autorização (Actions com `Gate::authorize`): utilizador sem a permissão **e** guest → `AuthorizationException` (ver `07-testing/02-autorizacao.md`).

**Exemplo de rollback:**

```php
it('faz rollback se falhar a meio', function (): void {
    Entidade::creating(fn () => throw new \RuntimeException('falha simulada'));

    expect(fn () => app(CriarEntidadeAction::class)->handle($dto))
        ->toThrow(\RuntimeException::class);

    expect(Entidade::count())->toBe(0);
});
```

---

## `tests/Feature/Features/<Feature>/` — HTTP (sem acesso directo à Action)

**O que testa:** o endpoint de fora, como um cliente da API. Valida a integração completa — rota, FormRequest (validação + autorização), Controller, Action e Resource.

**Regra:** **nunca** chamar Actions directamente nestes ficheiros.

**Cobertura obrigatória por endpoint:**

| Endpoint                               | Cenários mínimos                                                                                            | Autorização (ver matriz)                                                |
| -------------------------------------- | ----------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------- |
| `GET /api/...` (listar)                | lista vazia, estrutura correcta, `per_page`, cursor sem duplicados, 422 `per_page>100`, 422 `sort` inválido | utilizador COM leitura → 200; utilizador SEM leitura → 403; guest → 401 |
| `POST /api/...` (criar)                | 201 com recurso, 422 campos obrigatórios em falta                                                           | utilizador sem permissão → 403; guest → 401                             |
| `GET /api/.../{id}` (ver)              | 200 com recurso, 404 UUID inexistente                                                                       | utilizador COM leitura → 200; utilizador SEM leitura → 403; guest → 401 |
| `PUT/PATCH /api/.../{id}` (actualizar) | 200 actualizado, 404, 422 campos obrigatórios em falta                                                      | utilizador sem permissão → 403; guest → 401                             |
| `DELETE /api/.../{id}` (eliminar)      | 204, 404                                                                                                    | utilizador sem permissão → 403; guest → 401                             |
| Endpoints especiais                    | happy path + 404                                                                                            | conforme a ability exigida                                              |

**Campos populados via `whenLoaded()`:** todo o campo de um Resource que usa
`whenLoaded('relacao')` tem de ter, no teste do(s) endpoint(s) onde é suposto
aparecer, uma asserção do **conteúdo** do campo (não basta 200/estrutura genérica)
— só isso prova que o Controller/Action fez o eager-load (`->with()`/`->load()`)
necessário. `whenLoaded()` não lança excepção nem faz query quando a relação não
está carregada: devolve `MissingValue` e a chave desaparece do JSON em silêncio,
mesmo que o PHPDoc do Resource a declare como sempre presente.

Nos endpoints onde o campo é **deliberadamente omitido** (ex.: listagens leves
que não fazem eager-load de relações pesadas), o teste tem de assertar
explicitamente a **ausência** da chave — para distinguir "omissão deliberada,
coberta por teste" de "esquecimento não detectado".

---

## Estrutura de ficheiros por feature slice completa

```
tests/
  Unit/Features/<Feature>/
    CriarXxxActionTest.php
    VerXxxActionTest.php
    ActualizarXxxActionTest.php
    EliminarXxxActionTest.php
    ListarXxxActionTest.php
    [OutrasActionTest.php — uma por Action interna relevante]
  Feature/Features/<Feature>/
    CriarXxxTest.php         ← POST /api/...
    ListarXxxTest.php        ← GET /api/...
    VerXxxTest.php           ← GET /api/.../{id}
    ActualizarXxxTest.php    ← PUT/PATCH /api/.../{id}
    EliminarXxxTest.php      ← DELETE /api/.../{id}
    [EndpointEspecialTest.php — um por endpoint extra]
```

---

## Excepção documentada ao padrão dual — infra do gerador OpenAPI

O padrão dual acima (`tests/Unit/Features/<Feature>/` + `tests/Feature/Features/<Feature>/`) é por
**Action de uma feature slice**. As classes de `app/Shared/OpenApi/` (`04-infra/contrato-openapi.md`
+ `04-infra/contrato-openapi-envelopes.md`) são infra partilhada, não Actions, e os testes que as
cobrem não seguem essa estrutura:

```
tests/Unit/Shared/OpenApi/
  CatalogoEnvelopesErroTest.php        ← catálogo dos 8 envelopes (schemas, mapeamento)
  RespostaErroDominioTest.php          ← atributo (repetível, aceita class-string<DomainException>)
  InferidorCasesEnumTest.php           ← extensão de inferência (from() → $ref)
  TransformadorRespostasErroTest.php   ← transformer isolado (unidades pequenas, sem gerar o documento inteiro)
tests/Feature/OpenApi/
  ContratoInvariantesTest.php  ← gera o documento inteiro em memória e verifica os invariantes (zero
                                  requestBody inline, zero 2xx sem schema, 8 envelopes presentes,
                                  429 em toda a rota throttle:, enums nomeados, zero op. sem descrição)
  ErrosDominioTest.php         ← os 4 endpoints com #[RespostaErroDominio] declaram o 422 certo
  ExcecoesDeclaradasTest.php   ← requisito 6, por reflexão (ver 02-shared/contratos-por-camada.md)
  PermissaoNoContratoTest.php  ← Permissao sai nomeada no contrato (via InferidorCasesEnum)
  GerarOpenApiCommandTest.php  ← comando `openapi:gerar` (escreve, `--verificar` alinhado/desalinhado)
```

`ContratoInvariantesTest.php` vive em `Feature/` apesar de não fazer pedidos HTTP — gerar o
documento inteiro é mais próximo de um teste de integração do que de unidade, e é essa a fronteira
usada para decidir Unit vs. Feature nesta excepção (não "toca HTTP" vs. "não toca").

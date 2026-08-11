# System Spec — Shared: SoftDelete (Padrão B)

> Referência cruzada: `03-models/00-convencoes-models.md`, `02-shared/enums.md`

---

## Quando usar SoftDelete

SoftDelete **só faz sentido em tabelas pai/transversais** — tabelas que são referenciadas
por FK de outras tabelas. O objectivo é preservar a integridade referencial sem destruir
dados históricos quando o registo "pai" é eliminado.

**Usar SoftDelete:**
- `entidades` — referenciada por `documentos.id_fornecedor` e `documentos.id_cliente`
- `categorias_documento` — referenciada por `documentos.id_categoria`
- `users` — referenciada por `documentos.id_responsavel` e `etapas_documento.id_utilizador`

**Não usar SoftDelete:**
- Tabelas folha sem FKs apontando para elas (ex: `etapas_documento` — ninguém referencia as etapas)
- Registos de auditoria (append-only por natureza)
- Tabelas pivot / associativas
- `documentos` — **não** pelo critério genérico acima: `documentos` **é** referenciada por
  `etapas_documento.id_documento` via `cascadeOnDelete()`. A exclusão é uma decisão de negócio
  distinta: um documento incorrecto é eliminado directamente e re-submetido via re-upload —
  nunca corrigido "in place" nem precisa de ficar visível como registo inactivo. O histórico
  (`EtapaDocumento`) cai com o documento por design (cascade, não FK protegida); `EliminarDocumentoAction`
  faz hard delete + apaga o ficheiro do disco pós-commit.
- `tipos_documento` — critério genérico já existente (tabela sem FKs a apontar para ela,
  confirmado por grep a `database/migrations/*.php`), registado aqui explicitamente para não
  ser confundido com omissão: é um modelo de domínio com Policy CRUD completa, não um registo
  de auditoria ou pivot como os outros exemplos desta lista.

---

## Padrão B — hard delete com fallback para soft delete (try/catch)

O comportamento padrão de eliminação em todas as tabelas com SoftDelete: tenta
hard delete; se a BD rejeitar por violação de FK, faz soft delete (fallback).
A decisão é tomada pela própria BD via `restrictOnDelete` — o código apenas
reage ao `QueryException`:

```php
DB::transaction(function () use ($registo): void {
    try {
        $registo->forceDelete();           // tenta hard delete
    } catch (\Illuminate\Database\QueryException) {
        // forceDelete() deixa o modelo com forceDeleting=true ao lançar; uma
        // instância fresca garante que o fallback é um soft delete real.
        $registo->fresh()?->delete();      // FK constraint → fallback soft delete
    }
    $this->cache->invalidarCache(TagCache::Xxx);
});
```

> **Armadilha:** o fallback **tem de usar uma instância fresca** (`fresh()`).
> Ao lançar, `forceDelete()` não repõe a flag interna `forceDeleting`, pelo que um
> `$registo->delete()` no `catch` sobre a **mesma** instância voltaria a fazer hard
> delete e relançaria a excepção — o soft delete nunca aconteceria (erro 500).

### Porquê try/catch e não pré-verificação

Uma abordagem alternativa seria pré-verificar com `Filho::where('id_pai', $id)->exists()`
antes de decidir. O problema: o método `estaReferenciado()` tem de ser actualizado
**manualmente** sempre que uma nova relação FK é adicionada ao modelo — é uma
dependência implícita fácil de esquecer. Com try/catch, a própria restrição
`restrictOnDelete` na BD actua como salvaguarda automática: qualquer FK nova que
proteja o pai dispara o catch sem necessidade de alterar o código da Action.

> **Requisito:** FKs declaradas `restrictOnDelete` em todas as tabelas filhas — a restrição na BD actua como salvaguarda automática.

### Comportamento resultante

| Situação | Resultado | Efeito |
|---|---|---|
| Sem referências | `forceDelete()` | Registo eliminado permanentemente |
| Com referências | `delete()` (catch) | Registo soft-deleted (`deleted_at` preenchido) |

### Invariante obrigatória

As FKs das tabelas filhas **devem** ser `restrictOnDelete` (nunca `nullOnDelete`,
nunca `cascadeOnDelete`) — sem esta restrição o `forceDelete()` teria sucesso mesmo
com referências, o catch nunca seria atingido e dados históricos seriam destruídos.

> **Actualizado:** `Entidade` é o segundo modelo a usar Padrão B. `User`
> actualizado para try/catch na mesma revisão.

---

> Filtro de listagem (enum `FiltroEstadoRegisto` + trait), acesso a registos inactivos em
> `update`/`destroy` e o endpoint `RestaurarAction` estão em
> `02-shared/soft-delete-listagem-restauro.md`.

---

## User — padrão adicional (RGPD) — **adiado**

O modelo `User` deverá, no ramo soft delete (catch), **anonimizar os dados pessoais**
(`name`, `email`, `password`) — passo de conformidade RGPD.

```
try { forceDelete() }           → sem referências: registo eliminado permanentemente
catch (QueryException) {
    [anonimizar]                ← anonimização (dívida técnica adiada)
    delete()                    → com referências: soft-deleted
}
```

**Estado:** `EliminarUtilizadorAction` actualizada para try/catch (Padrão B);
a **anonimização** do ramo catch fica **adiada** (dívida técnica).

---

## Checklist de implementação

Para cada modelo com SoftDelete:

- [ ] Migration `add_softdeletes_to_<tabela>_table` — `$table->softDeletes()`
- [ ] Migration para FKs das tabelas filhas — `nullOnDelete` → `restrictOnDelete`
- [ ] Trait `SoftDeletes` + `FiltravelPorEstadoRegisto` no model + `@property-read ?Carbon $deleted_at`
- [ ] Factory state `inativo` com `deleted_at` preenchido
- [ ] Resource expõe `deleted_at` (null ou ISO 8601)
- [ ] `EliminarAction` — Padrão B (`forceDelete` + `QueryException` catch + `delete`)
- [ ] `RestaurarAction` + `RestaurarRequest` + Policy `restore()` + rota `PATCH /restaurar`
- [ ] `ListarAction` aceita `FiltroEstadoRegisto $filtroEstado` (default `SomenteAtivos`) via scope `filtrarPorEstadoRegisto()`
- [ ] Rota de recurso com `->withTrashed(['show', 'update', 'destroy'])` (acesso a inactivos)
- [ ] Relações nas tabelas filhas usam `withTrashed()`
- [ ] Testes: branch hard delete (sem refs) + branch soft delete (com refs) + restaurar

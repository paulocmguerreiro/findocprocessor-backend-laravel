# System Spec — Shared: SoftDelete — listagem, acesso a inactivos e restauro

> Continuação de `02-shared/soft-delete.md` (quando usar, Padrão B de eliminação). Este ficheiro
> cobre o filtro de listagem, o acesso a registos inactivos e o endpoint de restauro.

---

## Enum `FiltroEstadoRegisto`

Todos os endpoints de listagem de modelos com SoftDelete aceitam o parâmetro
`estado` com este enum:

```php
// app/Shared/Enums/FiltroEstadoRegisto.php
enum FiltroEstadoRegisto: string
{
    case Todos          = 'todos';
    case SomenteAtivos  = 'somente_ativos';
    case SomenteInativos = 'somente_inativos';
}
```

- Valor por omissão: `SomenteAtivos` (comportamento pre-SoftDelete — sem regressão)
- Valores na query string: `todos`, `somente_ativos`, `somente_inativos`
- Validação no `FormRequest`: `Rule::in(array_column(FiltroEstadoRegisto::cases(), 'value'))`

### Aplicação na Action — via trait `FiltravelPorEstadoRegisto`

A tradução enum → scope de SoftDeletes **não é repetida em cada Action**. Vive num
trait transversal `App\Models\Concerns\FiltravelPorEstadoRegisto`, usado por todos os
modelos com SoftDeletes (a par do trait `SoftDeletes`). Expõe o scope
`filtrarPorEstadoRegisto(FiltroEstadoRegisto $filtro)`:

```php
// app/Models/Concerns/FiltravelPorEstadoRegisto.php
public function scopeFiltrarPorEstadoRegisto(Builder $query, FiltroEstadoRegisto $filtro): void
{
    match ($filtro) {
        FiltroEstadoRegisto::SomenteAtivos   => $query->withoutTrashed(),
        FiltroEstadoRegisto::SomenteInativos => $query->onlyTrashed(),
        FiltroEstadoRegisto::Todos           => $query->withTrashed(),
    };
}
```

A Action de listagem apenas encadeia o scope:

```php
User::with('roles')
    ->filtrarPorEstadoRegisto($filtroEstado)
    ->orderBy($campo->value, $direcao->value)
    ->cursorPaginate($porPagina);
```

> Decisão: preferir sempre o scope do trait a chamadas dispersas de
> `withTrashed()`/`onlyTrashed()`/`withoutTrashed()` no código de domínio.

---

## Acesso a `update`/`delete` em registos inactivos

O acesso às operações de **leitura individual, actualização e eliminação tem de contemplar
sempre todos os registos**, incluindo os já soft-deleted (caso contrário o route model
binding devolveria 404 para um registo inactivo, impedindo, por exemplo, abrir o seu
detalhe ou a sua eliminação definitiva).

O binding inclui os registos inactivos declarando-o na rota de recurso:

```php
Route::apiResource('<recurso>', <Recurso>Controller::class)
    ->withTrashed(['show', 'update', 'destroy']);
```

- `withTrashed()` sem argumentos cobre apenas `show`/`edit`/`update` — **`destroy` exige
  o array explícito**. Como não há `edit` numa API, fica `['show', 'update', 'destroy']`.
- **`show` é incluído por coerência com `index`:** se a listagem expõe inactivos via
  `?estado=somente_inativos|todos`, o detalhe desses registos tem de abrir (senão a lista
  mostra-os mas o GET individual devolvia 404).
- O `FormRequest` (`authorize()` via `$this->route('<recurso>')`) e a Action recebem o
  modelo já resolvido com o registo inactivo, mantendo a autorização dupla camada intacta.
- Listagem (`index`) mantém o default `SomenteAtivos`; quem quiser inactivos usa `?estado=`.

> Decisão: `show`/`update`/`destroy` resolvem com registos inactivos incluídos;
> `index` permanece activo-por-omissão (filtra via `?estado=`).

---

## Endpoint `RestaurarAction`

Todos os modelos com SoftDelete têm um endpoint de restauro (reactivação):

| Método HTTP | Rota | Policy method |
|---|---|---|
| `PATCH` | `/api/<recurso>/{id}/restaurar` | `restore()` — reutiliza permissão `eliminar` |

### Resolução no endpoint — **preferir sempre Route Model Binding**

O RMB implícito exclui soft-deleted por defeito, mas o alvo do restauro é precisamente
um registo inactivo. A solução é marcar a **rota** `/restaurar` com `->withTrashed()` para
o binding incluir soft-deleted — assim o controller e o `FormRequest` recebem o modelo
já resolvido, sem resolução manual:

```php
Route::patch('<recurso>/{<recurso>}/restaurar', [<Recurso>Controller::class, 'restaurar'])
    ->withTrashed();
```

```php
// Controller — type-hint do modelo (consistente com show/update/destroy)
public function restaurar(Restaurar<Recurso>Request $pedido, <Recurso> $<recurso>, Restaurar<Recurso>Action $accao): JsonResponse

// FormRequest — reutiliza o modelo já ligado (igual a Eliminar<Recurso>Request)
Gate::authorize('restore', $this->route('<recurso>'));
```

> **Convenção:** preferir **sempre** RMB nos controllers/FormRequests. **Só as Actions**
> aceitam `<Recurso>|string` (o modelo já ligado, ou o UUID em invocação programática) —
> o ramo `string` resolve com `Model::withTrashed()->findOrFail($id)`. O `->withTrashed()`
> na rota só se aplica a modelos com `SoftDeletes`.

### Policy `restore()`

```php
public function restore(User $utilizador, Model $registo): bool
{
    return $utilizador->hasPermissionTo('<recurso>.eliminar');
}
```

Reutiliza a permissão `eliminar` — quem pode inactivar pode reactivar.
Não são necessárias permissões novas.

---

## Relações em modelos filhos

Modelos filhos que referem um pai com SoftDelete devem usar `withTrashed()`
nas relações para que registos históricos carreguem correctamente:

```php
// Documento.php
public function fornecedor(): BelongsTo
{
    return $this->belongsTo(Entidade::class, 'id_fornecedor')->withTrashed();
}
```

Sem `withTrashed()`, documentos que referenciam entidades inactivas retornam
`null` na relação — perda silenciosa de informação.

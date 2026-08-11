# System Spec — Shared: Convenções de Nomenclatura

> Aplicável a todo o código de domínio. Língua: Português de Portugal, excepto onde o framework impõe o nome.

---

## Língua — PT vs EN

- **Português de Portugal** em todo o código de domínio — classes, métodos, variáveis, enums, propriedades, constantes.
- **Inglês** apenas quando o framework/linguagem impõe o nome. Critério: _"o framework vai chamar isto pelo nome?"_

### Grafia — Acordo Ortográfico de 1990 (AO90)

O Português de Portugal do projeto segue a grafia **AO90** (norma em vigor): `projeto`, `ação`,
`correção`, `atualizar`, `diretamente`, `exceção`, `coleção` — nunca as formas pré-AO90
(`projecto`/`acção`/`correcção`/`actualizar`) nem grafias do Português do Brasil. Aplica-se a **toda** a
escrita em português: identificadores de domínio, comentários, documentação (`docs/`, system_spec),
Briefs, Debriefs, Changelog e mensagens de commit/PR.

**Texto novo é sempre AO90 — sem exceção de vizinhança.** Toda a escrita nova é AO90-atual,
independentemente da grafia do ficheiro onde entra: acrescentar uma secção, um comentário, uma linha de
Changelog ou uma entrada de Debrief a um ficheiro legado pré-AO90 **não** autoriza copiar a grafia
antiga desse ficheiro. Nunca se produz grafia pré-AO90 em conteúdo novo, em nenhuma tarefa nem
artefacto.

**Migração do legado:** o texto e os identificadores existentes em pré-AO90 (ver WRN-041) convertem-se
numa **tarefa dedicada** — não incidentalmente pela regra do escuteiro. Isto trata só da reescrita do
legado *já existente*; não abre exceção para escrever texto novo em pré-AO90.

| Fica em inglês (framework impõe)                           | Exemplo                                                                                                                                                |
| ---------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Métodos de ciclo de vida                                   | `handle()`, `boot()`, `register()`, `store()`, `update()`, `destroy()`, `index()`, `rules()`, `messages()`, `authorize()`, `toArray()`, `definition()` |
| Sufixos de padrão estrutural                               | `Builder`, `Interface`, `Controller`, `Factory`, `Provider`, `Job`                                                                                     |
| Métodos Eloquent / Query Builder                           | `->where()`, `->create()`, `->find()`, `->get()`                                                                                                       |
| Atributos PHP nativos                                      | `#[Override]`, `#[Fillable]`, `#[Hidden]`                                                                                                              |
| Propriedades/atributos de Model reconhecidos pelo Eloquent | `#[Table]`, `#[Fillable]`, `#[Casts]` (ou `$table`/`$fillable`/`$casts` sem o atributo PHP 8)                                                          |

---

## Métodos — VERBO + Intenção/Contexto

```php
// correcto
public function criarCategoria(CriarCategoriaDto $dados): Categoria {}
public function validarMovimento(TipoMovimento $tipo): bool {}
public function processarDocumento(string $idDocumento): void {}

// incorrecto
public function create(array $data): Categoria {}
public function validate(): bool {}
```

Excepção: métodos impostos pelo framework (ver tabela acima) — não traduzir.

---

## Métodos booleanos — prefixo `e`/`esta`/`validar`

Métodos que devolvem `bool` usam sempre prefixo `e`, `esta` ou `validar` — nunca a forma
Substantivo+Adjectivo (`nifValido()`, `dataValida()`). Substantivo+Adjectivo é ambíguo: não fica claro,
só pelo nome, se o método é booleano ou se devolve o próprio valor interpretado/validado.

Critério de escolha entre os três prefixos, pelo tipo de pergunta que o método responde:

| Prefixo   | Quando usar                                       | Exemplo                                                    |
| --------- | ------------------------------------------------- | ---------------------------------------------------------- |
| `e`       | Classificação/natureza da entidade — "é isto?"    | `eCliente()`, `eFornecedorEfectivo()`                      |
| `esta`    | Estado/condição transitória — "está assim agora?" | `estaConfigurado()`, `estaLimpo()`, `estaEmFalhaTecnica()` |
| `validar` | Acção de validação activa                         | `validarNif()`                                             |

```php
// correcto
public function validarNif(string $nif): bool {}
public function eDocumentoValido(Documento $documento): bool {}
public function estaConfigurado(): bool {}

public function nifValido(string $nif): bool {}

public function foiConfigurado(): bool {}     // correcto: estaConfigurado()
public function falhouTecnicamente(): bool {} // correcto: estaEmFalhaTecnica()
```

O inverso também é violação: um método que **não** devolve `bool` mas usa a forma
Substantivo+Adjectivo sugere erradamente um booleano. O nome deve reflectir a acção real (verbo +
intenção), mesmo quando o resultado parece uma validação.

```php
// correcto — interpreta e devolve DateTimeImmutable, o nome não sugere boolean
public function interpretarDataDocumento(string $dataDocumentoTexto): ?DateTimeImmutable {}

public function dataDocumentoValida(string $data): ?DateTimeImmutable {}
```

Nenhuma ferramenta automática (Pint, Rector, Larastan) detecta este tipo de violação — exige leitura
de intenção método a método.

---

## Variáveis e propriedades — NOME + Intenção [+ Escala]

- Entidade singular: `$categoriaDocumento`, `$idCategoria`
- Colecção: plural simples (`$categorias`, `$documentos`) — sem prefixo `lista`
- Agregados: prefixo de escala (`$totalFaturas`, `$contadorErros`, `$mediaValorDocumentos`)

```php
$categoriaDocumento = $this->repositorioCategorias->obterPorId($idCategoria);
$categorias         = $this->repositorioCategorias->listarActivas();
$totalDocumentos    = $categorias->sum('contadorDocumentos');
```

Nomes genéricos como `$data`, `$result`, `$validated`, `$campos`, `$response` são **violação** — substituir por `$dadosValidados`, `$camposParaActualizar`, etc.

**O critério é o conceito, não a língua.** As traduções PT directas destes termos são a mesma
violação: `$dados` e `$resultado` são tão genéricos quanto `$data` e `$result` — o problema nunca foi
a palavra ser inglesa, foi não dizer nada sobre o conteúdo. `$dados` → `$dadosValidados`,
`$resultado` → nome que descreva o que contém (`$categoria`, `$paginaDocumentos`, etc.), consoante o
contexto.

**Regra do escuteiro:** ao editar um ficheiro por qualquer motivo, corrigir também os identificadores
pré-existentes desse ficheiro que violem esta convenção — âmbito local (o ficheiro tocado), sem
obrigação de propagar a outros ficheiros da mesma Feature. Renomear uma slice inteira só por
consistência é refactor dedicado, não se faz incidentalmente numa tarefa.

Isto **não** se aplica a nomes impostos pelo framework — `$table`, `$fillable`, `$casts` (ou os
atributos equivalentes `#[Table]`/`#[Fillable]`) ficam em inglês porque é o Eloquent que os reconhece
pelo nome, tal como a tabela "Fica em inglês" acima já estabelece para métodos.

---

## Enums — TitleCase PT nos cases

```php
enum TipoMovimento: string
{
    case Debito  = 'debito';
    case Credito = 'credito';
    case Neutro  = 'neutro';   // sem movimento (ex: aviso)
}
```

Cases em TitleCase PT; values backed conforme o que vai para BD / query string.

---

> Sufixos estruturais (Interfaces, Classes abstractas, Events): `02-shared/convencoes-nomenclatura-estruturas.md`.
> Nomes no contrato OpenAPI (classe interna vs. schema público, `#[SchemaName]`): `02-shared/contratos-por-camada.md`, secção "Nomes no contrato".

---

## Chaves primárias e estrangeiras

- **Sempre UUID** via `HasUuids` — nunca IDs incrementais.
- Colunas FK seguem o padrão `id_<entidade>` (ex: `id_categoria`, `id_documento`).

---

## snake_case vs camelCase

| Contexto                               | Convenção                                                  |
| -------------------------------------- | ---------------------------------------------------------- |
| Propriedades / variáveis / métodos PHP | camelCase PT (`$tipoMovimento`, `criarCategoria()`)        |
| Colunas de base de dados               | snake_case (`tipo_movimento`) — convenção Laravel/Eloquent |
| Chaves de `fill()` / array de criação  | snake_case (correspondem a colunas)                        |
| Parâmetros de route model binding      | snake_case — impostos pela rota (não renomear)             |

Uma propriedade de DTO é `$tipoMovimento` mesmo que a chave do `fill()` seja `'tipo_movimento'`.

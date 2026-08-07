# Debrief: contrato OpenAPI gerado a partir do código + enum `Permissao` + critério de workflow

**Issue:** #124
**Branch:** chore/openapi-gerado-enums-permissoes
**Data:** 2026-08-07
**Commits:** 13 commits

## O que foi implementado

O `openapi.yaml` da raiz deixa de ser escrito à mão e passa a ser **gerado a partir do código**
(`php artisan openapi:gerar`) com `dedoc/scramble`, com `composer test:openapi` (`--verificar`) a
falhar a pipeline sempre que o ficheiro em disco diverge do que o código produz. O documento passa
de 1786 para ~4080 linhas: 43 schemas nomeados (eram 16), zero `requestBody` inline (eram 17), 13
enums nomeados (eram 3), zero operações sem descrição.

Infra nova em `app/Shared/OpenApi/` — `InferidorRespostasApiResponse` (ensina o Scramble a ler
`ApiResponse::devolverSucesso/Criado/Vazio/Paginado`), `CatalogoEnvelopesErro` (fonte única dos 8
envelopes `Error*`, incl. os 3 de domínio), `TransformadorRespostasErro` (substitui as respostas de
erro inferidas pelos envelopes reais, remove respostas órfãs e adiciona o 429 em rotas `throttle:`)
e `InferidorCasesEnum` (faz `Permissao::from($nome)` sair como `$ref` ao enum, não como `string`) —
mais o comando `openapi:gerar` e o `ScrambleServiceProvider`.

**Bloco 1-bis** declara as três `DomainException` do projecto (`TransicaoInvalidaException`,
`DocumentoDuplicadoException`, `AgrupamentoInvalidoException`) no contrato via
`#[RespostaErroDominio(...)]` nos Controllers — antes invisíveis ao gerador (e ao contrato à mão,
que também não as tinha). O `POST /entidades/{principal}/agrupar-com/{secundaria}` recupera o 422
que tinha perdido.

**Bloco 2** cria `App\Shared\Enums\Permissao` (27 cases, catálogo fechado das permissões) e
substitui as 40 literais `hasPermissionTo('...')`/`syncPermissions([...])` pelo enum nas 6 policies,
Actions de Role e testes. Os slugs de permissão mudam de grafia pré-AO90 para AO90
(`*.actualizar` → `*.atualizar`) nas 5 migrations de seed que os continham. `Rule::enum(Permissao::class)`
acumula com `Rule::exists(Permission::class, 'name')` em `CriarRoleRequest`/`ActualizarRoleRequest`
(RN-03); `RoleResource::permissoes` devolve os cases do enum via `from()`, não `->value` (RN-02: uma
permissão em BD fora do catálogo falha alto, não é filtrada em silêncio). **O enum `Papel` não foi
criado** — os roles são criados em runtime com nome livre (`POST /roles`), não são catálogo.

**Bloco 3** fecha 6 requisitos de contrato por camada com guarda automática (ArchTest ou teste por
reflexão): `#[SchemaName]` em Resources/FormRequests expostos, nomenclatura `Pedido<Acao><Feature>`,
descrição AO90 em toda a operação, `Rule::enum` em vez de `Rule::in(array_column(...))`, nomes de
schema em `^[A-Za-z][A-Za-z0-9]*$`, e toda a subclasse de `DomainException` declarada em pelo menos
um Controller. Escrito via `/ajusta-workflow` em `docs/system_spec/02-shared/contratos-por-camada.md`
e `convencoes-nomenclatura.md`, e nas tabelas de `/cria-issue-logica` e `/cria-issue-modelo`.

## Ficheiros alterados

| Ficheiro | Tipo de alteração | Notas |
| -------- | ----------------- | ----- |
| `app/Shared/OpenApi/{InferidorRespostasApiResponse,CatalogoEnvelopesErro,TransformadorRespostasErro,InferidorCasesEnum,RespostaErroDominio}.php` | criados | infra do gerador; testados em `tests/Unit/Shared/OpenApi/` |
| `app/Console/Commands/GerarOpenApiCommand.php` | criado | `openapi:gerar [--verificar]` |
| `app/Providers/ScrambleServiceProvider.php` + `bootstrap/providers.php` + `config/scramble.php` | criados | `Scramble::throwOnError()`, `ignoreDefaultRoutes()`, registo da extensão |
| `app/Shared/Enums/Permissao.php` | criado | 27 cases, catálogo fechado |
| `app/Features/Auth/TokenResource.php` | criado | substitui o array literal `['token' => ...]` do `AuthController` |
| 6 `*Policy.php` em `app/Policies/` | alterados | `hasPermissionTo(Permissao::X)` em vez de string |
| `app/Features/Role/{Criar,Actualizar}/*Action.php`, `RoleResource.php`, `*Request.php` | alterados | `syncPermissions` com enum; `Rule::enum` acumulado a `Rule::exists`; Resource devolve `Permissao::from()` |
| 20 `FormRequest`/8 `Resource` em `app/Features/**` | alterados | `#[SchemaName]`; `Rule::enum` em vez de `Rule::in(array_column(...))`; 4 Resources devolvem enum em vez de `->value` |
| 7 `*Controller.php` em `app/Features/**` | alterados | docblocks de descrição AO90 (43 operações) + `#[RespostaErroDominio]` nos 4 endpoints afectados |
| 5 migrations `seed_*_permissions*.php` | alterados | slugs `*.actualizar` → `*.atualizar` (12 linhas) |
| `compose.yaml` | alterado | nota de rebuild não-destrutivo (`build` + `--force-recreate --renew-anon-volumes`, sem `down -v`) |
| `composer.json`/`composer.lock` | alterados | `dedoc/scramble ^0.13.39` em `require-dev`; `test:openapi` na pipeline `test` |
| `openapi.yaml` | regenerado por inteiro | 1786 → ~4080 linhas |
| `tests/ArchTest.php` + 5 ficheiros novos em `tests/{Unit,Feature}/Shared/OpenApi/` e `tests/Feature/OpenApi/` | criados/alterados | guardas dos 6 requisitos + invariantes do documento gerado + `CatalogoPermissoesTest` |
| `tests/Pest.php` | alterado | helpers para os testes de contrato |
| `.claude/commands/{cria-issue-logica,cria-issue-modelo}.md` | alterados | via `/ajusta-workflow` — requisitos 1/2 contemplados ao criar features novas |
| `docs/system_spec/02-shared/{contratos-por-camada,convencoes-nomenclatura}.md` | alterados | via `/ajusta-workflow`, na Fase 2 (não nesta Fase 3a) |

## Decisões tomadas

| Decisão | Alternativa considerada | Porquê esta |
| ------- | ----------------------- | ----------- |
| Um schema de erro nomeado por `DomainException` (`ErrorTransicaoInvalida`, `ErrorDocumentoDuplicado`, `ErrorAgrupamentoInvalido`) | Um único `ErrorDominio` partilhado | Custo baixo (fonte única já existe no `CatalogoEnvelopesErro`); o valor está na `description` de cada um, que é o que um humano lê no contrato |
| Atributo próprio `#[RespostaErroDominio]` lido pelo `TransformadorRespostasErro` | `#[Response]` nativo do Scramble | O `type` do `#[Response]` nativo resolve como tipo PHP; os envelopes `Error*` não são classes PHP, vivem no catálogo |
| `Rule::enum(Permissao::class)` **acumula** com `Rule::exists(Permission::class, 'name')` | Substituir o `exists` pelo `enum` | O `enum` valida contra o catálogo fechado; o `exists` continua a apanhar uma BD por migrar (slugs antigos) — remover perderia essa rede |
| `RoleResource::permissoes` devolve `Permissao::from()`, não `tryFrom()` | `tryFrom()` a filtrar em silêncio | RN-02: uma permissão em BD fora do catálogo é um defeito e tem de falhar alto, não desaparecer da resposta |
| Enum `Papel` **não criado** (Checkpoint B) | Criar `Papel` a par de `Permissao`, como o corpo original da issue previa | Os roles nascem em runtime com nome livre (`POST /roles`) — não são catálogo fechado, logo não são enumeráveis; `hasRole()` nunca ocorre em `app/` |
| Requisito 6 verificado por reflexão (toda a subclasse de `DomainException` aparece em ≥1 Controller) | Seguir o `@throws` da Action até ao Controller | A regra estrita não é expressável no DSL de `arch()`; a fraca-mas-robusta apanha exactamente o modo de falha observado (exceção que existe e não está declarada) sem ficar frágil |
| Bloco 1 → 1-bis → 2 → 3 (ArchTests do Bloco 3 no fim) | Bloco 3 primeiro, como o corpo original da issue pedia | Os ArchTests 1/2/5 dependem de anotações que só existem depois do Bloco 1; escrevê-los antes deixava a suite vermelha vários commits |
| `Scramble::ignoreDefaultRoutes()` | Deixar o Scramble registar `/docs/api` (documentação gerada em runtime) | O repo já serve `/docs` e `/openapi.yaml` a partir do ficheiro commitado e verificado em CI; um segundo documento gerado em runtime podia divergir, e é uma rota exposta a mais |
| Nome da extensão: `InferidorRespostasApiResponse` (não `ApiResponseTypeInfer`, Checkpoint B) | Manter o nome do branch de PoC | Não é imposto pelo framework (só a interface o é); destoava das três classes irmãs, todas nomeadas em PT |
| Um `foreach`/case literal em vez de `array_map`/`Collection::map` para produzir `list<Permissao>` no `RoleResource` | 4 outras formas tentadas (docblocks `@return`, método privado tipado, `array_map`, `Collection::map` com closure) | Só um case literal ou `Permissao::from()` chamado directamente produz `$ref` no schema gerado — o Scramble infere `from()` como o tipo de suporte (`string`), não o enum, para qualquer forma indirecta |

## Desvios ao Plano

Contagens do Plano que não batiam com o código real, apuradas durante a implementação:

- **FormRequests com `#[SchemaName]`:** Plano previa 20, ficaram **17** — os 6 `Listar*Request` só
  têm parâmetros de query (`rules()` vazio ou sem corpo) e não geram schema.
- **Resources a devolver o enum em vez de `->value`:** Plano previa 3, ficaram **4** — o
  `TipoDocumentoResource` também tinha 2 campos com `->value` que o Plano não tinha listado.
- **Migrations de seed com slugs `*.actualizar`:** Plano previa 7, ficaram **5** (12 linhas) — as de
  `utilizadores_anonimizar` e `entidades_agrupar` não continham nenhuma ocorrência.
- **Ordem de "enums nomeados":** o Plano falava em fazê-lo na Tarefa 1; só foi possível na
  **Tarefa 4**, depois das 20 substituições de `Rule::in(array_column(...))` por `Rule::enum` —
  havia 20 enums inline nascidos do `Rule::in` que, na Tarefa 1, ainda não existiam como tal.

Fora das contagens, sem desvio de âmbito ou de arquitectura face ao Plano.

## Aprendizagens

1. **Um enum PHP 8.5 backed só sai *nomeado* (`$ref`) num contrato gerado por análise estática se o
   ponto de produção for directo.** `Permissao::from($nome)` chamado num `foreach`/case literal
   produz `$ref`; a mesma chamada envolvida num `array_map`/`Collection::map` ou só descrita num
   docblock `@return list<Permissao>` infere como `string` (o valor de suporte) — o analisador segue
   o tipo de retorno da função de mais alto nível que vê, não o docblock nem o tipo do closure
   interno. É uma lição sobre onde a fronteira de inferência de tipo realmente está, distinta de
   "o código está correcto e o PHPStan aceita-o".

2. **Catálogo fechado vs. conjunto aberto é a decisão que separa "vira enum" de "fica `string`".**
   `Permissao` é enumerável porque as *policies* — em código — verificam slugs concretos; um role
   (`Papel`) não é, porque nasce em runtime por `POST /roles` com nome livre. A tentação de criar
   `Papel` "a par" de `Permissao" por simetria (o corpo original da issue) escondia essa assimetria —
   só ficou visível ao confirmar, por grep, que `hasRole()` nunca ocorre em `app/`.

3. **Gerar o contrato a partir do código transforma "qualidade do YAML" de trabalho de remediação
   manual em consequência de infra.** As partes A1–A5 do corpo original da issue (schemas sem nome,
   `requestBody` inline, tudo opcional) desapareceram sem serem tocadas directamente — foram
   consequência de adoptar o `dedoc/scramble` mais as 20 anotações `#[SchemaName]`. O que continuou
   a exigir trabalho deliberado foi exactamente o que a análise estática **não vê**: as três
   `DomainException` lançadas dentro de Actions, três níveis abaixo do Controller.

4. **Uma regra "toda a feature futura cumpre X" só sobrevive se estiver na ferramenta que cria a
   feature, não só na guarda que a rejeita depois.** Os requisitos 1 e 2 do Bloco 3 já tinham
   `ArchTest` a falhar quando violados; mesmo assim, ficaram na tabela de `/cria-issue-logica` e
   `/cria-issue-modelo` — é a diferença entre descobrir o erro no `composer test` e nunca o cometer.

## SYSTEM_SPEC a actualizar

- `docs/system_spec/04-infra/contrato-openapi.md` — **ficheiro novo**: como o contrato é gerado, as
  classes envolvidas, o comando, o `--verificar` na pipeline, as rotas do gerador desligadas.
- `docs/system_spec/00-index.md` — linha para o ficheiro novo.
- `docs/system_spec/02-shared/enums.md` — `Permissao` + razão de `Papel` não ter enum.
- `docs/system_spec/02-shared/http.md` — os 8 envelopes de erro e o 429.
- `docs/system_spec/04-infra/autorizacao.md` — permissões como enum, slugs AO90.
- `docs/system_spec/07-testing.md` — excepção ao padrão dual para os testes de infra do gerador.
- `docs/system_spec/06-config.md` — `config/scramble.php`.
- `docs/system_spec/04-infra/ambiente-docker.md` — rebuild não destrutivo do `vendor/` do container.
- `docs/system_spec/02-shared/contratos-por-camada.md` e `convencoes-nomenclatura.md` — **já
  actualizados na Fase 2** via `/ajusta-workflow` (commit `4840647`), não nesta passagem.
- `docs/system_spec/01-features/role.md` — `RoleResource.permissoes` como enum; `Rule::enum`
  acumulado a `Rule::exists` nos FormRequests de Role.
- `docs/system_spec/01-features/auth.md` — `TokenResource` novo.
- `docs/system_spec/03-models/{categoria-documento,tipo-documento,documento-policy-resource}.md` +
  `docs/system_spec/01-features/{categoria-documento,tipo-documento}.md` — não estavam na lista da
  Spec; encontrados no cruzamento `git diff` × `SYSTEM_SPEC_MAP` (passo 2 da checklist de
  `actualiza-spec`): 4 Resources (`CategoriaDocumentoResource`, `DocumentoResource`,
  `EtapaDocumentoResource`, `TipoDocumentoResource`) passaram a devolver o case do enum em vez de
  `->value` (mesmo comportamento na rede, tipo diferente no contrato) e estes 5 ficheiros ainda
  descreviam o campo como `->value`/`string`.

## Verificação cruzada no frontend (CA-09)

Corrida contra o contrato final (pós-Bloco 2), confirmando primeiro que
`http://findocprocessor-backend-laravel.test/openapi.yaml` servia byte a byte o `openapi.yaml`
commitado:

| Verificação | Resultado |
| --- | --- |
| `npm run sync:contract` | corre sem erros |
| `pedido-*.model.ts` gerados | 17 |
| `enums.ts` → `Permissao` + `PERMISSAO_VALUES` | 27 valores, todos `*.atualizar`, `as const satisfies readonly Permissao[]` |
| `errors.ts` → união `ApiError` | 8 envelopes (5 genéricos + 3 de domínio) |
| 12 ficheiros pré-existentes | mantiveram nome, nenhum desapareceu |
| `npx tsc --noEmit` | exit 0 |

A árvore do `findocprocessor-frontend` foi restaurada de seguida (regenera-se com
`npm run sync:contract`; não há commit associado a esta verificação, corre no outro repo).

## Verificação da stack de paridade (CA-02)

Provada por HTTP, não só pelos dados: `docker compose build app` + `up -d --force-recreate
--renew-anon-volumes` (sem `down -v`, que apagaria `mysql-data`/`clamav-data`) + `migrate:fresh` +
`db:seed` no container. Contra `http://localhost:8000`: `dedoc/scramble v0.13.39` presente no
vendor do container; 27 permissões semeadas, 6 em `*.atualizar`, 0 em `*.actualizar`;
`POST /api/auth/login` → 200 com `{"data":{"token":…}}` (forma do `TokenResource`); policies
autorizam como antes (`admin` 27 permissões, `utilizador` 4); `composer test` **dentro** do
container → exit 0. Era exactamente o ponto que a Spec assinalava como "falha total e silenciosa,
invisível aos testes" (BD não migrada fica com slugs antigos e todas as policies negam).

## Observações fora de âmbito (issue de seguimento)

- `Utilizador.roles` sai como `{"type":"array","items":null}` no contrato, não `string[]` — já era
  assim **antes** desta issue (confirmado contra o `openapi.yaml` da `main`) e o Plano proibia tocar
  no `UtilizadorResource`. Corrige-se com o mesmo padrão `Collection::map` com closure tipada usado
  no `RoleResource`; é uma linha.
- O cabeçalho do `compose.yaml` documenta `Login: admin@findocprocessor.test / password` — a
  password real vem de `ADMIN_INITIAL_PASSWORD` no `.env`. Comentário desactualizado, sem relação
  com esta issue.

## Verificação final
- [x] Linter a verde (Pint + Rector `--dry-run` sem pendências)
- [x] Testes a verde (1243 testes, 2963 assertions; PHPStan nível 9 zero erros; type-coverage 100%;
      cobertura 100%; `composer test:openapi --verificar` alinhado)
- [x] Nenhum dado sensível em logs
- [x] Nenhum segredo em código

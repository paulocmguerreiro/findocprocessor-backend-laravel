# Brief: gerar o `openapi.yaml` a partir do código + enums de permissões/papéis + critério no workflow

**Issue:** #124
**Data:** 2026-08-06
**Branch:** chore/openapi-gerado-enums-permissoes

## Contexto

O `openapi.yaml` na raiz é a fonte de verdade única do contrato da API. O frontend Angular
(`findocprocessor-frontend`) não escreve contrato: corre `npm run sync:contract`, que passa o YAML por
`openapi-typescript` e depois por um gerador próprio (`scripts/gen-models.mjs`) que emite **um ficheiro
por schema nomeado** em `components.schemas`. Tudo o que esteja declarado *inline* dentro de `paths:`
não existe do lado do cliente.

O `CLAUDE.md` já obriga a atualizar o contrato na Fase 3a, mas nunca disse **com que qualidade** — e é
por isso que o estado escrito à mão (1786 linhas, 17 `requestBody` inline, quase tudo opcional,
descrições pré-AO90) cumpria formalmente a regra. A issue #12 do frontend (serviço de autenticação)
está em pausa à espera desta.

**O corpo da issue está desatualizado.** Uma prova de conceito no branch `poc/openapi-gerador-scramble`
(4 commits, `62488a1..6d7b147`) provou que gerar o contrato a partir do código com `dedoc/scramble`
resolve as partes A1–A5 e A6-descrições como consequência da infraestrutura, e não como trabalho de
remediação de YAML. Os dois últimos comentários da issue são a fonte de verdade do âmbito. Números da
prova de conceito: 43 schemas nomeados (era 16), zero `requestBody` inline (eram 17), zero objetos sem
`required`, 12 enums nomeados (eram 3), 25 paths e 43 operações inalterados.

O frontend correu a validação real contra o contrato gerado do commit `360e6c2` e **os quatro critérios
de eliminação passam**: nenhum dos 8 recursos perdeu o nome, os 5 envelopes `Error*` saem e a união
`ApiError` é construída, os enums vão de 3 a 13 com `EstadoDocumento`/`ResultadoEtapa`/
`FiltroEstadoRegisto` intactos, e os 43 schemas dão 43 processados — zero ignorados em silêncio.

Essa mesma validação destapou o achado que alarga o âmbito: **as exceções de domínio são invisíveis ao
gerador**. O Scramble só conhece quatro exceções do Laravel (`Validation`, `Authentication`,
`Authorization`, `ModelNotFound`); as três `DomainException` deste projeto são lançadas dentro de Actions,
três níveis abaixo do Controller e através de dependências injetadas, e nenhuma análise estática as
segue. Resultado medível: o `POST /entidades/{principal}/agrupar-com/{secundaria}` perdeu o 422 por
completo, e o `ErrorTransicaoInvalida` desapareceu do contrato.

O branch da prova de conceito **é evidência, não entrega** — foi feito a explorar, sem Brief, Spec, plano
nem checkpoints. O código é reaproveitado ficheiro a ficheiro, mas passa pelo processo normal.

## O que muda

### Bloco 1 — Adotar o gerador (código já existente no branch de PoC, a reaproveitar)

- **Dependência:** `dedoc/scramble ^0.13.39` em `require-dev` (`composer.json`/`composer.lock`).
- **Infra nova** — 4 classes + 1 config, copiadas do branch de PoC:
  - `app/Shared/OpenApi/ApiResponseTypeInfer.php` (renomeado para `InferidorRespostasApiResponse` — ver Spec RF-03) — extensão de inferência que ensina o Scramble a ler
    as respostas de `ApiResponse::devolverSucesso/devolverCriado/devolverVazio/devolverPaginado`; sem
    ela os Controllers só expõem `JsonResponse` e todas as respostas saem sem schema.
  - `app/Shared/OpenApi/CatalogoEnvelopesErro.php` — fonte única dos 5 envelopes `Error*` em PHP
    (o corpo `{status, detail}` nasce no handler de `bootstrap/app.php` e não corresponde a classe nenhuma).
  - `app/Shared/OpenApi/TransformadorRespostasErro.php` — substitui as respostas de erro inferidas do
    Laravel pelos envelopes reais, remove as respostas órfãs de `components.responses`, remove o 422
    sobre-declarado onde o `rules()` é vazio, e acrescenta o 429 em qualquer rota com `throttle:`.
  - `app/Console/Commands/GerarOpenApiCommand.php` — `php artisan openapi:gerar [--verificar]`
    (o `scramble:export` só escreve JSON; o contrato é consumido em YAML).
  - `app/Providers/ScrambleServiceProvider.php` + `bootstrap/providers.php` — `Scramble::throwOnError()`,
    registo da extensão e `security` derivado do middleware `auth:*`.
  - `config/scramble.php`.
- **Testes novos** (não existem no branch de PoC — é o que faz a cobertura voltar a 100%): um teste que
  gera o documento e assevera os invariantes do contrato, mais dois casos para o `--verificar`
  (alinhado e desalinhado).
- **Anotações no código de domínio:** `#[SchemaName]` em 20 FormRequests e 8 Resources; 43 docblocks de
  descrição nos 7 Controllers; `Rule::enum(X::class)` a substituir `Rule::in(array_column(X::cases(), 'value'))`
  (20 ocorrências em `app/`, com a chave da mensagem PT a passar de `.in` para `.enum`); 3 Resources a
  devolver o enum em vez de `->value` (`CategoriaDocumentoResource`, `DocumentoResource`,
  `EtapaDocumentoResource`) — o formato na rede não muda, os backed enums serializam para o valor.
- **`TokenResource` novo** em `app/Features/Auth/` — o `AuthController` devolvia um array literal
  `['token' => $token]`, que fica inline e sem nome; passa a classe tipada, e o schema `Token` passa de
  `{ data?: { token?: string } }` a `{ token: string }` com o envelope na resposta.
- **Pipeline:** `composer test:openapi` (= `openapi:gerar --verificar`) acrescentado a `composer test`.
- **`compose.yaml`:** a nota de rebuild do container passa do destrutivo `docker compose down -v` (que
  apaga `mysql-data` e `clamav-data`) para `build` + `--force-recreate --renew-anon-volumes`.
- **`openapi.yaml`:** regenerado por inteiro (1786 → ~3081 linhas). Os nomes dos parâmetros de caminho
  passam a ser os nomes reais das rotas (`{categorias_documento}`, `{documento}`, `{entidade}`,
  `{role}`, `{tipos_documento}`, `{utilizador}`), em vez da mistura atual de `{id}` (13×),
  `{documento}` (3×) e `{principal}`/`{secundaria}`.

### Bloco 1-bis — Respostas de erro de domínio (âmbito novo, sem código no branch de PoC)

Declaração explícita, por endpoint, das três `DomainException` do projeto — hoje ausentes do contrato:

| Exceção | Onde é lançada | Endpoints afetados |
| --- | --- | --- |
| `TransicaoInvalidaException` | `RegraTransicaoEstado` | `POST /documentos/{documento}/reprocessar` |
| `DocumentoDuplicadoException` | `ReceberUploadDocumentoAction`, `RegistarDocumentoManualAction` | `POST /documentos/upload`, `POST /documentos` |
| `AgrupamentoInvalidoException` | `AgruparEntidadeAction` | `POST /entidades/{principal}/agrupar-com/{secundaria}` |

Todas dão 422 via o handler de `DomainException` em `bootstrap/app.php:78`, com corpo `{status, detail}`
**sem** `errors` — o contrato à mão declarava `ErrorValidacao` nestes endpoints, prometendo um campo que
nunca devolvem. Mecanismo e granularidade em aberto (ver Questões).

### Bloco 2 — Enum `Permissao` (Parte B) + slugs AO90 (Parte A6)

> **Corrigido no Checkpoint B (ver Spec RF-20):** o enum `Papel` **não se cria**. Os roles são criados
> em runtime com nome livre — não são catálogo, logo não são enumeráveis. `hasRole()` não ocorre uma
> única vez em `app/`. A premissa da Parte B da issue sobre roles está incorreta.

- **`app/Shared/Enums/Permissao.php`** — 27 permissões, já em grafia AO90. Vai para `app/Shared/Enums/`
  (onde vivem os 6 enums existentes), **não** para `app/Enums/` como diz o corpo da issue.
- **Substituição das literais:** 36 `hasPermissionTo()` nas 6 policies, 4 nos testes, e `syncPermissions()`
  nas Actions de Role. As 10 asserções `hasRole()` (todas em testes) ficam como estão.
- **Slugs `actualizar` → `atualizar`** editados no lugar nas migrations de seed. **São 7 migrations de
  seed, não 4** — o corpo da issue perdeu `seed_roles_and_permissions`, `seed_tipos_documento_permissions`
  e `seed_entidades_agrupar_permission`. Exige `migrate:fresh` em qualquer BD de desenvolvimento.
- **Superfície de contrato:** para `Permissao` sair como enum nomeado é preciso mexer onde as permissões
  atravessam a API — `CriarRoleRequest`/`ActualizarRoleRequest` (`permissoes.*` usa hoje
  `Rule::exists(Permission::class, 'name')`) e `RoleResource::permissoes` (hoje `array<int, mixed>` de
  nomes). O `Papel` atravessa em `AtribuirRoleRequest::role` e `UtilizadorResource::roles`.

### Bloco 3 — Parte C reformulada: 6 requisitos de workflow + ArchTests

Via `/ajusta-workflow` (o comando classifica o destino: `docs/system_spec/` vs `.claude/commands|skills/`),
com a guarda automática de cada um em `tests/ArchTest.php`:

| # | Requisito | Guarda |
| --- | --- | --- |
| 1 | `#[SchemaName]` em Resources e FormRequests expostos | ArchTest `toHaveAttribute` |
| 2 | `<Acao><Feature>Request` no código, `Pedido<Acao><Feature>` no contrato | ArchTest de nomenclatura |
| 3 | Docblock de descrição AO90 em toda a operação | teste que falha se faltar `summary` |
| 4 | `Rule::enum` em vez de `Rule::in(array_column(...))` | ArchTest |
| 5 | Nomes de schema em `^[A-Za-z][A-Za-z0-9]*$` | ArchTest — única defesa contra a colisão de basename |
| 6 | Action que lança `DomainException` declara a resposta no Controller | teste por reflexão |

Requisitos 1 e 2 têm de ser contemplados por `/cria-issue-modelo` e `/cria-issue-logica`, senão a próxima
feature volta a escapar — que é exatamente como se chegou ao estado atual.

## O que NÃO muda

- **Nenhum path, nome de campo de recurso ou código de estado.** A geração é uma mudança de como o
  contrato é produzido, não do que ele descreve.
- **Nenhum comportamento em runtime**, com uma exceção deliberada: os slugs de permissão da A6 são dados,
  não texto.
- **Nomes de classes e diretórios PHP pré-AO90** (`app/Features/Role/Actualizar/ActualizarRoleRequest.php`,
  `ActualizarCategoriaAction`, …) ficam **fora** — mexem em namespaces e autoload, e não tocam no contrato.
  Fronteira já registada na issue e coerente com o WRN-041 (migração AO90 do legado é tarefa dedicada).
- **`ApiResponse::devolverColeccao()` mantém-se** apesar de não ter utilizadores hoje; a extensão de
  inferência não lhe dá caso, e o teste de invariantes apanha a primeira feature que o use.
- **`operationId`** — o Scramble emite-os e não há opção para desligar. Não parte nada do lado do frontend
  (o alias resolve); se o `index.ts` passa a exportar `operations` é decisão de lá.
- **A issue não é partida.** A #12 do frontend espera por ela completa. Os critérios CA-12 e CA-15 dessa
  issue (200 sem `data.token`, 200 com `token: ""`) deixam de ter objeto — confirmado no código que o
  `LoginAction::handle()` devolve token gerado ou lança `ValidationException` — mas removê-los é
  trabalho do repo do frontend, não deste.
- **`docs/system_spec/`** não é tocado na Fase 2 — é da Fase 3a.

## Riscos identificados

- **O `--verificar` compara ficheiros byte a byte.** Qualquer diferença de ordenação, de versão do
  Scramble ou de dump do YAML faz `composer test` falhar com um diff que parece uma regressão de
  contrato e não é. É o preço de a verificação ser exata — mas obriga a que uma atualização de
  `dedoc/scramble` traga sempre a regeneração no mesmo commit.
- **A extensão de inferência é acoplamento a APIs internas do Scramble.** `StaticMethodReturnTypeExtension`,
  `Generic`, `KeyedArrayType`, `DocumentTransformer`, `OpenApiContext` não são superfície pública
  estabilizada num pacote em `0.13.x`. Um bump menor pode partir a geração — daí `Scramble::throwOnError()`,
  que transforma a falha silenciosa em erro de CI.
- **O `#[Response]` do Scramble resolve o `type` como tipo PHP** (`PhpDocTypeHelper` + `IdentifierTypeNode`,
  verificado em `vendor/dedoc/scramble/src/Attributes/Response.php`). Os envelopes `Error*` **não são
  classes PHP** — vivem no `CatalogoEnvelopesErro`. Ou seja, o `#[Response]` nativo não consegue
  referenciá-los diretamente; a hipótese do atributo próprio é a que encaixa.
- **Interação entre o Bloco 1-bis e o `removerValidacaoImpossivel`.** O
  `POST /entidades/{principal}/agrupar-com/{secundaria}` não tem `requestBody` nem parâmetros de query,
  logo o transformer remove-lhe o 422 — e é precisamente o endpoint onde o 422 de domínio é o único
  possível. A declaração de erro de domínio tem de ser aplicada **depois** desse filtro, senão a
  regressão mantém-se exatamente no caso que a motivou.
- **A A6 é a única parte com efeito em dados.** Editar as migrations de seed no lugar exige `migrate:fresh`
  em todas as BDs de desenvolvimento (host e container). Uma BD que não seja recriada fica com as
  permissões antigas e todas as policies passam a negar — falha total e silenciosa em runtime, invisível
  para os testes (que usam `RefreshDatabase`).
- **Cobertura.** A prova de conceito ficou em 94,5% por as 4 classes do gerador não terem testes; a
  decisão é escrever testes, não excluir. Ao mesmo tempo, o WRN-034 regista um gap pré-existente na
  `main` (99,8%) que não deve ser confundido com falha introduzida por esta issue.
- **Rebuild do container.** `dedoc/scramble` é dependência nova e o `vendor/` do container é volume
  anónimo: sem `build` + `--renew-anon-volumes`, a app entra em crash-loop com `Class ... not found` e
  derruba o pipeline de processamento. Já documentado no `compose.yaml` do branch de PoC.
- **Volume do diff.** ~50 ficheiros de código + `openapi.yaml` regenerado (3976 linhas de diff). A revisão
  útil é a das 4 classes do gerador e dos testes; o resto é anotação mecânica e output gerado. O plano
  tem de separar isso em commits que se possam ler.
- **Requisito 6 é o mais difícil de garantir.** Seguir um `@throws` de uma Action até ao método do
  Controller que a invoca não é expressável no DSL de `arch()`; precisa de um teste por reflexão.
  Escrito de forma demasiado ambiciosa, passa a ser frágil e a ser desligado — que é como as regras
  morrem.

## Questões em aberto

> **Todas resolvidas no Checkpoint A e no Checkpoint B.** As decisões estão em
> `docs/specs/2026-08-06-openapi-gerado-enums-permissoes.md` → `## Questões resolvidas` (12 entradas),
> que é a fonte de verdade. O texto abaixo é o registo de como as perguntas foram postas — em
> particular, a questão 3 pressupõe um enum `Papel` que a decisão 12 eliminou.


1. **Granularidade dos envelopes de erro de domínio.** Um schema nomeado por exceção
   (`ErrorTransicaoInvalida`, `ErrorDocumentoDuplicado`, `ErrorAgrupamentoInvalido`) ou um único
   `ErrorDominio`? O primeiro documenta melhor e restaura o `ErrorTransicaoInvalida` que o frontend deu
   por falta; o segundo evita três schemas que o TypeScript não consegue distinguir (são todos
   `{status, detail}`). **Recomendação: um por exceção** — o custo é baixo (o `CatalogoEnvelopesErro` já
   é a fonte única), e o valor está na `description` de cada um, que é o que um humano lê no contrato.
2. **Mecanismo de declaração.** `#[Response]` do Scramble ou atributo próprio lido pelo
   `TransformadorRespostasErro`? Verificado que o `type` do `#[Response]` nativo só resolve tipos PHP,
   pelo que não referencia os envelopes do catálogo. **Recomendação: atributo próprio** (nome a fixar na
   Spec, algo como `#[RespostaErroDominio(TransicaoInvalidaException::class)]`), que mantém a fonte única
   em PHP e encaixa no transformer existente.
3. **Como é que `Permissao` e `Papel` chegam ao contrato.** Substituir `Rule::exists(Permission::class, 'name')`
   por `Rule::enum(Permissao::class)` em `CriarRoleRequest`/`ActualizarRoleRequest`, ou acumular os dois?
   O `exists` valida que a linha existe na BD; o `enum` valida contra o catálogo. Se o enum passa a ser a
   fonte única dos seeds, o `exists` deixa de acrescentar garantia — mas deixa de apanhar uma BD por
   migrar (ver risco da A6). Mesma pergunta para `AtribuirRoleRequest::role`. E os Resources
   (`RoleResource::permissoes`, `UtilizadorResource::roles`) têm de passar a devolver os cases do enum
   para o `$ref` sair — o que implica mapear os nomes vindos do Spatie de volta para o enum.
4. **Alcance real do requisito 6.** Regra estrita (seguir `@throws` da Action até ao Controller) ou regra
   mais fraca mas robusta (toda a subclasse de `DomainException` aparece em pelo menos uma declaração de
   Controller)? **Recomendação: a segunda**, por ser verificável por reflexão sem análise de fluxo, e
   apanhar exatamente o modo de falha observado — uma exceção que existe e não está no contrato.
5. **`Rule::exists` vs `Rule::enum` muda a chave da mensagem PT** (`.exists` → `.enum`), tal como já
   acontece com as 20 substituições de `.in` → `.enum`. Confirmar se algum teste asserta a mensagem por
   chave e não por texto.
6. **Ordem de implementação.** O corpo da issue mandava fazer a Parte C primeiro, para a remediação se
   fazer sob a regra. Com o gerador adotado, as regras 1, 2 e 5 são ArchTests sobre anotações que só
   passam a existir no Bloco 1 — escrever os ArchTests antes deixa a suite vermelha durante vários
   commits. **Recomendação: Bloco 1 → 1-bis → 2 → 3**, com os ArchTests do Bloco 3 a fechar cada regra
   sobre código que já a cumpre. Contraponto honesto: é exatamente o argumento ("faz-se no fim") que a
   issue queria evitar; a mitigação é o Bloco 3 não ser opcional nem adiável para outra issue.
7. **Onde ficam os testes das classes do gerador.** `tests/Unit/Shared/OpenApi/` acompanha a estrutura de
   `app/`, mas o teste de invariantes gera o documento inteiro e é mais Feature do que Unit. Decidir se
   o padrão dual do `07-testing.md` se aplica aqui ou se é caso de exceção documentada.
8. **Revalidação cruzada no frontend.** O comentário dos critérios diz que "o teste real não é ler o YAML"
   — é correr `npm run sync:contract` no repo do frontend e confirmar que `src/app/contrato/` mantém os
   nomes e o conteúdo. Isso já foi feito contra o contrato do commit `360e6c2`, ou seja, **antes** do
   Bloco 2 existir. Depois de `Permissao` e `Papel` entrarem no contrato, o `enums.ts` muda e passa a ter
   `PERMISSAO_VALUES` — que é precisamente o efeito que a Parte B3 promete e que ninguém verificou ainda.
   Faz parte da definição de pronto desta issue voltar a correr essa validação, ou fica como primeiro
   passo da #12 do frontend? É verificação num repo que não é este, o que a torna fácil de saltar.
9. **`docs/process-warnings.md`.** WRN-041 (grafia AO90) é parcialmente resolvido por esta issue — a A6
   trata os slugs de permissão, mas o legado de identificadores PHP fica de fora. Confirmar se o WRN-041
   se mantém PENDENTE com âmbito reduzido ou se ganha entrada nova.

# Plano: gerar o `openapi.yaml` a partir do código + enums de permissões/papéis + critério no workflow

**Issue:** #124
**Spec:** docs/specs/2026-08-06-openapi-gerado-enums-permissoes.md
**Data:** 2026-08-06

> **Origem do código:** as tarefas 1 a 5 reaproveitam o branch `poc/openapi-gerador-scramble`
> (`62488a1..6d7b147`) **ficheiro a ficheiro** — copiar, não reescrever. Os desvios face à PoC estão
> assinalados em cada tarefa. As tarefas 6 a 12 não têm código na PoC.
>
> Extrair um ficheiro sem fazer checkout do branch:
> `git show poc/openapi-gerador-scramble:<caminho> > <caminho>`
> Ver o conjunto todo: `git diff --stat main...poc/openapi-gerador-scramble`
>
> **Ler antes de começar:** a Spec deste plano — em especial `## Questões resolvidas`, que fixa 12
> decisões, e RF-20, que remove do âmbito o enum de roles que o corpo da issue mandava criar.

## Tarefas

### Tarefa 1 — Dependência e infraestrutura do gerador

- **Ficheiros a criar/alterar:**
  - `composer.json` / `composer.lock` — `dedoc/scramble ^0.13.39` em `require-dev`
  - `config/scramble.php` (da PoC)
  - `app/Shared/OpenApi/InferidorRespostasApiResponse.php` (da PoC, **renomeado** de `ApiResponseTypeInfer`)
  - `app/Shared/OpenApi/CatalogoEnvelopesErro.php` (da PoC)
  - `app/Shared/OpenApi/TransformadorRespostasErro.php` (da PoC)
  - `app/Providers/ScrambleServiceProvider.php` (da PoC) + `bootstrap/providers.php`
  - `app/Console/Commands/GerarOpenApiCommand.php` (da PoC)
  - `compose.yaml` — nota de rebuild não destrutivo (da PoC)
  - `tests/ArchTest.php` — acrescentar `App\Shared\OpenApi` à lista de `ignoring` do preset Laravel, se
    o preset reclamar das classes novas
- **O que implementar:** a infraestrutura completa, sem ainda regenerar o contrato nem ligar a
  verificação ao CI. Dois desvios à PoC: o renomeio acima (RF-03) e `Scramble::ignoreDefaultRoutes()`
  no provider (RF-09), que a PoC não tinha e sem o qual ficam registadas as rotas `/docs/api`.
- **Testes associados:**
  - `tests/Unit/Shared/OpenApi/CatalogoEnvelopesErroTest.php` — os 5 envelopes, forma e `comErros`
  - `tests/Feature/OpenApi/ContratoInvariantesTest.php` — gera o documento e assevera: zero
    `requestBody` inline, zero resposta 2xx com corpo sem schema, os envelopes em
    `components.schemas` (nunca em `components.responses`), 429 em toda a rota com `throttle:`, enums
    nomeados, nomes de schema a bater `^[A-Za-z][A-Za-z0-9]*$`. **Sem** a asserção de descrições —
    essa chega na Tarefa 3, com os docblocks que a satisfazem.
  - `tests/Feature/OpenApi/GerarOpenApiCommandTest.php` — `--verificar` alinhado (exit 0) e
    desalinhado (exit 1), contra ficheiro temporário
- **Atenção:** `dedoc/scramble` é dependência nova e o `vendor/` do container é volume anónimo —
  `docker compose build app` + `up -d --force-recreate --renew-anon-volumes app queue scheduler` antes
  de correr a suite em paridade. Nunca `down -v`.
- **Commit:** `chore(openapi): adotar dedoc/scramble e a infraestrutura de geração`

### Tarefa 2 — Nomes de schema e `TokenResource`

- **Ficheiros a criar/alterar:** `#[SchemaName]` em 20 FormRequests e 8 Resources (da PoC);
  `app/Features/Auth/TokenResource.php` (novo, da PoC); `app/Features/Auth/AuthController.php` —
  `login()` e `criarToken()` devolvem `new TokenResource($token)` em vez de `['token' => $token]`
- **O que implementar:** os nomes do contrato deixam de depender do `class_basename()` das classes PHP.
  É o que garante os critérios 1 e 2 do frontend: `CategoriaDocumento` e não
  `CategoriaDocumentoResource`, `PedidoAtualizarCategoria` e não `ActualizarCategoriaRequest`.
- **Testes associados:** `tests/Unit/Features/Auth/TokenResourceTest.php`; os testes Feature de auth
  existentes têm de passar sem alteração — o formato na rede é idêntico (`{data:{token:…}}`), e se
  algum precisar de mudar é sinal de que a forma mudou e há que parar.
- **Commit:** `refactor(openapi): nomear os schemas do contrato via SchemaName`

### Tarefa 3 — Descrições das operações em AO90

- **Ficheiros a alterar:** 43 docblocks nos 7 Controllers (da PoC);
  `tests/Feature/OpenApi/ContratoInvariantesTest.php` — acrescentar a asserção "zero operações sem
  descrição"
- **O que implementar:** a A6-descrições deixa de ser correção de grafia no YAML e passa a escrita
  nova junto do código, revisível em PR. Grafia AO90 obrigatória.
- **Testes associados:** a asserção acima é o teste.
- **Commit:** `docs(openapi): descrições AO90 das 43 operações`

### Tarefa 4 — `Rule::enum` e Resources a devolver o enum

- **Ficheiros a alterar:** 20 ocorrências de `Rule::in(array_column(X::cases(), 'value'))` → 
  `Rule::enum(X::class)`, com as chaves de mensagem PT a passar de `.in` para `.enum`;
  `CategoriaDocumentoResource`, `DocumentoResource`, `EtapaDocumentoResource` a devolver o case em vez
  de `->value`, com os array shapes atualizados (da PoC)
- **O que implementar:** é o que faz os enums saírem **nomeados** no contrato em vez de inline em cada
  uso — condição para o frontend gerar `*_VALUES` com verificação de exaustividade.
- **Testes associados:** 3 asserções unitárias de Resource a atualizar (da PoC); verificar os 16
  ficheiros de teste com asserções de validação — se algum asserta a chave `.in` e não o texto, corrigir.
- **Commit:** `refactor(validacao): Rule::enum em vez de Rule::in(array_column)`

### Tarefa 5 — Gerar o contrato e ligar a verificação ao CI

- **Ficheiros a alterar:** `openapi.yaml` (regenerado por inteiro); `composer.json` — `test:openapi` nos
  scripts e na pipeline `test`
- **O que implementar:** o momento em que o contrato passa a ser gerado e a divergência passa a partir o
  CI. Só aqui, porque só agora os nomes, descrições e enums estão certos — regenerar antes commitaria um
  contrato com nomes errados e uma porta de qualidade a validar lixo.
- **Verificação manual:** acrescentar um campo a um Resource, correr `composer test:openapi`, confirmar
  exit 1, reverter. É a prova de que a guarda funciona (CA-05).
- **Testes associados:** a suite completa; o diff do `openapi.yaml` é output gerado e revê-se pelos
  números da Spec, não linha a linha.
- **Commit:** `chore(openapi): gerar o contrato a partir do código e ligar test:openapi ao CI`

### Tarefa 6 — Respostas de erro de domínio

- **Ficheiros a criar/alterar:**
  - `app/Shared/OpenApi/RespostaErroDominio.php` — atributo novo, repetível, alvo método
  - `app/Shared/OpenApi/CatalogoEnvelopesErro.php` — mais 3 envelopes (`ErrorTransicaoInvalida`,
    `ErrorDocumentoDuplicado`, `ErrorAgrupamentoInvalido`)
  - `app/Shared/OpenApi/TransformadorRespostasErro.php` — ler o atributo e aplicar a declaração
  - `DocumentoController::store()`, `upload()`, `reprocessar()`; `EntidadeController::agruparCom()`
  - `openapi.yaml` regenerado
- **O que implementar:** RF-16 a RF-18. **A ordem interna do transformer é o ponto crítico** (RN-04): a
  declaração de erro de domínio aplica-se *depois* de `removerValidacaoImpossivel()`, senão o
  `agrupar-com` — que não tem entrada validável — perde o 422 outra vez, que é a regressão que motivou
  o bloco. O envelope é `{status, detail}` **sem** `errors` (RN-05).
- **Testes associados:** teste dedicado aos 4 endpoints em `tests/Feature/OpenApi/`, com o
  `agrupar-com` como caso explícito; teste unitário do atributo; asserção de que os 8 envelopes estão
  em `components.schemas`.
- **Commit:** `feat(openapi): declarar as respostas de erro de domínio`

### Tarefa 7 — Enum `Permissao` e fim das magic strings

- **Ficheiros a criar/alterar:**
  - `app/Shared/Enums/Permissao.php` (27 cases) — **só permissões**; os roles não têm enum (RF-20)
  - 6 policies — 36 `hasPermissionTo()`
  - `CriarRoleAction` e `ActualizarRoleAction` (`syncPermissions`)
  - testes — 4 `hasPermissionTo()`. As 10 asserções `hasRole('admin'|'utilizador')` **ficam como estão**:
    são fixtures de roles semeados, não magic strings de um catálogo
- **O que implementar:** o enum nasce **com os slugs atuais** (`*.actualizar`). A grafia é a Tarefa
  8. Fazer as duas coisas no mesmo commit misturaria uma substituição mecânica sem efeito em runtime com
  a única alteração de dados da issue, e tornaria irreversível uma sem a outra.
  > **Decisão — forma do valor nas migrations, não o seu conteúdo.** Os slugs **são** atualizados nas 7
  > migrations de seed; isso é a Tarefa 8. O que se decide aqui é que continuam escritos como string
  > (`'documentos.atualizar'`) e não passam a referenciar o enum (`Permissao::DocumentosAtualizar->value`).
  >
  > Uma migration é um registo histórico e não deve depender de código que muda depois dela: remover um
  > case do enum no futuro faria as migrations antigas que o referenciassem deixar de carregar — erro
  > fatal de PHP, com o `migrate:fresh` partido por inteiro. São 7 migrations incrementais, o que agrava
  > o risco.
  >
  > A fonte única não se perde. Acoplar as migrations ao enum nem sequer garantiria coincidência —
  > acrescentar um case não cria uma migration de seed, pelo que podia existir uma permissão no enum que
  > nunca chega à BD. O teste abaixo compara os dois conjuntos **nos dois sentidos** e apanha as duas
  > divergências possíveis; o acoplamento só apanharia uma.
- **Testes associados:** teste que assevera que as permissões semeadas na BD e `Permissao::cases()`
  coincidem exatamente nos dois sentidos — nenhuma a mais, nenhuma a menos.
- **Commit:** `refactor(autorizacao): enum Permissao em vez de magic strings`

### Tarefa 8 — Slugs de permissão em AO90

- **Ficheiros a alterar:** `app/Shared/Enums/Permissao.php` — 6 valores `*.actualizar` → `*.atualizar`;
  as **7** migrations de seed — os mesmos 6 slugs, editados no lugar como string literal (ver decisão
  na Tarefa 7)
- **O que implementar:** a A6-slugs. Trivial neste ponto porque o **código de aplicação** já só lhes
  toca através dos cases do enum: fora dele, restam as literais das migrations, que são dados de seed e
  se editam diretamente. São 14 linhas ao todo.
- **Atenção:** exige `migrate:fresh` em **todas** as BDs de desenvolvimento (host e container). Uma BD
  não recriada mantém os slugs antigos, todas as policies passam a negar, e os testes não apanham nada
  porque correm com `RefreshDatabase`. Falha fechada, mas total.
- **Testes associados:** o teste de coincidência da Tarefa 7 passa a ser a guarda; acrescentar asserção
  de que nenhum slug contém `actualizar`.
- **Commit:** `refactor(autorizacao): slugs de permissão em grafia AO90`

### Tarefa 9 — `Permissao` no contrato

- **Ficheiros a alterar:** `CriarRoleRequest` e `ActualizarRoleRequest` (`permissoes.*`) — `Rule::enum`
  **acumulado** com o `Rule::exists` existente (RN-03); `RoleResource::permissoes` a devolver cases via
  `from()` (RN-02); `openapi.yaml` regenerado. `AtribuirRoleRequest` e `UtilizadorResource` **não são
  tocados** — `role`/`roles` mantêm-se `string` (RF-20)
- **O que implementar:** RF-23 — é o que faz `Permissao` sair como enum nomeado e o frontend ganhar
  `PERMISSAO_VALUES`. Sem isto a Parte B fica só no backend.
- **Testes associados:** asserção de que `Permissao` está em `components.schemas` como união de
  strings, e de que `Role.nome`/`Utilizador.roles` continuam `string`; teste de que uma permissão fora do catálogo é rejeitada com 422 e mensagem PT; teste de que
  `RoleResource` falha alto perante uma permissão em BD fora do enum (RN-02).
- **Commit:** `feat(openapi): expor Permissao como enum do contrato`

### Tarefa 10 — ArchTests dos requisitos 1, 2, 4 e 5

- **Ficheiros a alterar:** `tests/ArchTest.php`
- **O que implementar:** `#[SchemaName]` obrigatório em Resources e FormRequests expostos;
  nomenclatura `<Acao><Feature>Request`; `Rule::in(array_column(...))` proibido; nomes de schema em
  `^[A-Za-z][A-Za-z0-9]*$` — esta última é a única defesa contra a colisão de basename, cuja falha é
  silenciosa.
- **Testes associados:** cada regra é verificada por violação deliberada e temporária (CA-10).
- **Commit:** `test(arch): guardas de contrato — SchemaName, nomenclatura, Rule::enum, nomes de schema`

### Tarefa 11 — Guardas dos requisitos 3 e 6

- **Ficheiros a alterar:** `tests/Feature/OpenApi/ContratoInvariantesTest.php` (requisito 3, já lá desde
  a Tarefa 3 — consolidar); teste novo para o requisito 6
- **O que implementar:** o requisito 6 na forma decidida (Spec, questão 4): toda a subclasse de
  `DomainException` aparece em pelo menos uma declaração `#[RespostaErroDominio]` de Controller,
  verificado por reflexão. Não seguir o `@throws` da Action até ao Controller — não é expressável em
  `arch()` e seria frágil ao ponto de acabar desligado.
- **Testes associados:** violação deliberada — acrescentar uma `DomainException` nova sem a declarar e
  confirmar que falha.
- **Commit:** `test(arch): toda a exceção de domínio está declarada no contrato`

### Tarefa 12 — Critério de contrato no workflow

- **Ficheiros a alterar:** determinados por `/ajusta-workflow` — previsivelmente
  `docs/system_spec/02-shared/contratos-por-camada.md` e/ou `convencoes-nomenclatura.md`, mais
  `.claude/commands/cria-issue-modelo.md` e `.claude/commands/cria-issue-logica.md`
- **O que implementar:** os 6 requisitos escritos onde a Fase 3a os lê, e os requisitos 1 e 2
  contemplados automaticamente ao criar features novas — senão a próxima feature volta a escapar, que é
  exatamente como se chegou ao estado atual.
  > **Exceção consciente à regra do `escreve-plan`** ("nunca incluir tarefa de documentação
  > `system_spec`"): essa regra protege a Fase 3a de documentar a implementação antes do tempo. Aqui a
  > escrita da regra **é** a entrega da Parte C, não a documentação do que se fez. Documentar *esta
  > issue* no system_spec continua a ser Fase 3a.
- **Testes associados:** nenhum — as guardas são as Tarefas 10 e 11.
- **Commit:** `docs(process): critério de contrato no workflow — 6 requisitos`

### Tarefa 13 — Revalidação cruzada no frontend

- **Ficheiros a alterar:** nenhum neste repo.
- **O que implementar:** correr `npm run sync:contract` no repo `findocprocessor-frontend` contra o
  contrato final e confirmar que os ficheiros de `src/app/contrato/` mantêm nome e conteúdo, que
  aparecem os 17 `pedido-*.model.ts`, e que `enums.ts` ganha `Permissao` com o respetivo
  `PERMISSAO_VALUES`. A validação anterior foi contra o contrato de `360e6c2`, antes do Bloco 2 existir —
  `PERMISSAO_VALUES` nunca foi verificado por ninguém (CA-09).
- **Commit:** nenhum; o resultado fica registado no Debrief.

## Ordem de implementação

1. **T1** — nada funciona sem a infraestrutura.
2. **T2 → T3 → T4** — as três camadas de anotação. Independentes entre si, mas todas anteriores à T5.
3. **T5** — só aqui o contrato está correto o suficiente para ser commitado e para a guarda fechar
   sobre ele.
4. **T6** — depende do transformer (T1) e de o contrato já ser gerado (T5), para o diff ser legível.
5. **T7 → T8** — a substituição mecânica antes da alteração de dados, para que a segunda seja um commit
   pequeno e reversível.
6. **T9** — depende dos enums (T7) e da grafia final (T8); regenera o contrato pela última vez.
7. **T10 → T11** — as guardas fecham sobre código que já as cumpre. É a inversão consciente da ordem que
   a issue sugeria (Parte C primeiro), justificada na Spec, questão 6: escritas antes, deixariam a suite
   vermelha durante seis commits.
8. **T12** — a regra escrita, depois de provada praticável pelas guardas.
9. **T13** — verificação cruzada, com o contrato já final.

## Testes a escrever

| Teste | Tipo | Ficheiro | Verifica |
| --- | --- | --- | --- |
| Envelopes de erro | unit | `tests/Unit/Shared/OpenApi/CatalogoEnvelopesErroTest.php` | forma e `comErros` dos 8 envelopes |
| Invariantes do contrato | feature | `tests/Feature/OpenApi/ContratoInvariantesTest.php` | requisitos C-bis + 3 + 5 sobre o documento gerado |
| Comando de geração | feature | `tests/Feature/OpenApi/GerarOpenApiCommandTest.php` | `--verificar` alinhado (0) e desalinhado (1) |
| `TokenResource` | unit | `tests/Unit/Features/Auth/TokenResourceTest.php` | `{token: string}` |
| Erros de domínio | feature | `tests/Feature/OpenApi/ErrosDominioTest.php` | 422 nos 4 endpoints, `agrupar-com` incluído |
| Atributo `RespostaErroDominio` | unit | `tests/Unit/Shared/OpenApi/RespostaErroDominioTest.php` | leitura e repetição do atributo |
| Catálogo vs BD | feature | `tests/Feature/Autorizacao/CatalogoPermissoesTest.php` | `Permissao::cases()` ≡ permissões semeadas |
| Enums no contrato | feature | `tests/Feature/OpenApi/ContratoInvariantesTest.php` | `Permissao` como união de strings nomeada |
| Guardas de contrato | arch | `tests/ArchTest.php` | requisitos 1, 2, 4, 5 |
| Exceções declaradas | feature | `tests/Feature/OpenApi/ExcecoesDeclaradasTest.php` | requisito 6, por reflexão |

## Dependências

- Issues bloqueantes: nenhuma.
- Bloqueia: `findocprocessor-frontend#12`.

## Riscos de implementação

> Consolidados do Brief e da Spec.

- **O `--verificar` compara byte a byte.** Uma atualização de `dedoc/scramble` tem de trazer sempre a
  regeneração no mesmo commit, ou o CI parte com um diff que parece regressão de contrato e não é.
- **Acoplamento a APIs internas de um pacote em `0.13.x`.** `StaticMethodReturnTypeExtension`,
  `KeyedArrayType`, `DocumentTransformer` e `OpenApiContext` não são superfície pública estabilizada.
  `Scramble::throwOnError()` transforma a falha silenciosa em erro de CI, mas não a impede.
- **Ordem dentro do transformer (T6).** É o ponto onde a regressão do `agrupar-com` se repete se a
  declaração de erro de domínio for aplicada antes do filtro do 422. Tem teste próprio por isso.
- **`migrate:fresh` esquecido (T8).** Falha fechada, total e invisível aos testes.
- **Cobertura a 100% por tarefa.** Cada tarefa tem de deixar a suite verde, incluindo cobertura — as
  classes novas trazem os seus testes na mesma tarefa, nunca depois. Nota: o WRN-034 regista um gap
  pré-existente na `main` (99,8%, `AppServiceProvider`) que não deve ser confundido com falha desta
  issue.
- **Rebuild do container ao mudar dependências (T1).** Sem `--renew-anon-volumes`, a app entra em
  crash-loop com `Class ... not found` e derruba o pipeline de processamento.
- **Volume do diff.** A revisão útil é a das 4 classes do gerador, do atributo e dos testes. O
  `openapi.yaml` e as ~50 anotações são mecânicos — daí estarem separados em commits próprios.
- **Preset Laravel do ArchTest.** As classes de `App\Shared\OpenApi` podem cair em regras do preset
  (nomes, herança). Resolve-se com `ignoring`, como já se faz para `App\Shared\Enums` e `App\Shared\Cache`.

## O que NÃO fazer nesta issue

- Renomear classes ou diretórios PHP pré-AO90 (`app/Features/Role/Actualizar/`,
  `ActualizarCategoriaAction`, …). Mexe em namespaces e autoload e não toca no contrato — issue dedicada,
  coerente com o WRN-041.
- Criar um enum para os roles. São criados em runtime com nome livre (RF-20).
- Renomear `RoleResource` ou alterar o schema `Role`. O critério 1 do frontend proíbe.
- Escrever ou editar `openapi.yaml` à mão, em qualquer tarefa.
- Acrescentar código especulativo para `ApiResponse::devolverColeccao()`, que não tem utilizadores. O
  teste de invariantes apanha a primeira feature que o use.
- Excluir da cobertura as classes do gerador.
- Actualizar `docs/system_spec/` com a documentação **desta implementação** — é Fase 3a. (A Tarefa 12 é
  outra coisa: é a regra da Parte C, que é entrega.)
- Remover os critérios CA-12/CA-15 da issue #12 do frontend — é trabalho do outro repo.

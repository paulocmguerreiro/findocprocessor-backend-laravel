# Spec: gerar o `openapi.yaml` a partir do código + enums de permissões/papéis + critério no workflow

**Issue:** #124
**Brief:** docs/briefs/2026-08-06-openapi-gerado-enums-permissoes.md
**Data:** 2026-08-06

## Requisitos funcionais

### Bloco 1 — Adoção do gerador

- **RF-01:** O `openapi.yaml` na raiz passa a ser gerado a partir do código por
  `php artisan openapi:gerar`. Deixa de ser escrito ou editado à mão.
- **RF-02:** `php artisan openapi:gerar --verificar` não escreve e devolve exit 1 quando o ficheiro em
  disco diverge do que o código produz. Exposto como `composer test:openapi` e integrado em
  `composer test`.
- **RF-03:** Uma extensão de inferência ensina o gerador a ler as respostas de
  `ApiResponse::devolverSucesso()`, `devolverCriado()`, `devolverVazio()` e `devolverPaginado()`, que
  são a única forma como os Controllers devolvem corpo. A classe chama-se
  `InferidorRespostasApiResponse` — o branch de PoC traz `ApiResponseTypeInfer`, nome em inglês que
  viola as convenções e destoa das três classes irmãs; renomeia-se à entrada.
- **RF-04:** Os 5 envelopes de erro (`ErrorNaoAutenticado`, `ErrorSemPermissao`, `ErrorNaoEncontrado`,
  `ErrorValidacao`, `ErrorDemasiadosPedidos`) têm fonte única em PHP e são injetados em
  `components.schemas` — nunca em `components.responses`, que o gerador de tipos do frontend não lê.
- **RF-05:** Qualquer rota com middleware `throttle:` declara a resposta 429 automaticamente, presente
  ou futura.
- **RF-06:** O 422 não é declarado em operações sem entrada validável (sem `requestBody` e sem
  parâmetros de query) — nesses casos o `rules()` é vazio e o FormRequest só serve a autorização.
- **RF-07:** O `security` é derivado do middleware: rotas com `auth:*` exigem `bearerAuth`;
  `POST /auth/login` fica explicitamente público (`security: []`). Sem `bearerFormat` — os tokens do
  Sanctum são `{id}|{aleatório}`, não JWT.
- **RF-08:** Erros de geração são lançados, nunca engolidos (`Scramble::throwOnError()`).
- **RF-09:** As rotas de documentação próprias do gerador não são registadas
  (`Scramble::ignoreDefaultRoutes()`). A UI do projeto continua a ser a de `routes/web.php`, que serve
  o `openapi.yaml` commitado.
- **RF-10:** Todos os FormRequests e Resources expostos no contrato declaram `#[SchemaName]` com o nome
  a usar no contrato (`Pedido<Acao><Feature>` para requests; nome do recurso para respostas).
- **RF-11:** Todas as 43 operações têm descrição, escrita como docblock no método do Controller, em
  Português de Portugal com grafia AO90.
- **RF-12:** `Rule::enum(X::class)` substitui `Rule::in(array_column(X::cases(), 'value'))` em todas as
  20 ocorrências em `app/` — é o que faz o enum sair nomeado no contrato.
- **RF-13:** `CategoriaDocumentoResource`, `DocumentoResource` e `EtapaDocumentoResource` devolvem o
  case do enum, não `->value`. O formato na rede não muda (backed enums serializam para o valor).
- **RF-14:** O token de autenticação passa a ter classe própria (`TokenResource`), para o schema `Token`
  ser nomeado. Forma final: `Token: { token: string }`, com o envelope na resposta
  (`200 → { data: Token }`), ambos obrigatórios.
- **RF-15:** A nota de rebuild do `compose.yaml` deixa de mandar `docker compose down -v` e passa a
  `build` + `--force-recreate --renew-anon-volumes`.

### Bloco 1-bis — Respostas de erro de domínio

- **RF-16:** As três `DomainException` do projeto passam a estar declaradas no contrato, por endpoint:

  | Exceção | Envelope | Endpoints |
  | --- | --- | --- |
  | `TransicaoInvalidaException` | `ErrorTransicaoInvalida` | `POST /documentos/{documento}/reprocessar` |
  | `DocumentoDuplicadoException` | `ErrorDocumentoDuplicado` | `POST /documentos/upload`, `POST /documentos` |
  | `AgrupamentoInvalidoException` | `ErrorAgrupamentoInvalido` | `POST /entidades/{principal}/agrupar-com/{secundaria}` |

- **RF-17:** A declaração é feita por um atributo próprio no método do Controller, lido pelo transformer
  de respostas de erro. O `#[Response]` nativo do gerador não serve: o seu `type` resolve como tipo PHP
  e os envelopes não são classes.
- **RF-18:** Os três envelopes novos vivem na mesma fonte única dos outros cinco e mantêm o prefixo
  `Error`, que é o que constrói a união `ApiError` no frontend.

### Bloco 2 — Enum `Permissao` + slugs AO90

- **RF-19:** `App\Shared\Enums\Permissao` — backed enum (string) com as 27 permissões, cases em
  TitleCase PT, valores já em grafia AO90.
- **RF-20:** **Não se cria enum para os roles.** Os roles são criados em runtime (`POST /roles`,
  `PUT /roles/{role}`) e o nome é input do utilizador — o conjunto é aberto, não um catálogo. Um enum
  partiria à primeira criação de um role fora dele. `admin` e `utilizador` são dados semeados, não
  vocabulário do domínio. Confirmado no código: `hasRole()` não ocorre nenhuma vez em `app/`; as 10
  ocorrências estão todas em asserções de teste sobre os roles semeados, onde a literal é legítima. A
  premissa da Parte B da issue (*"roles também são magic strings ... entram no mesmo tratamento"*) está
  incorreta e não se executa.
- **RF-21:** As literais de permissão são substituídas pelos cases do enum nas 6 policies, nas Actions
  que sincronizam permissões e nos testes.
- **RF-22:** Os slugs `*.actualizar` passam a `*.atualizar`, editados no lugar nas **7** migrations de
  seed que os contêm.
- **RF-23:** `Permissao` sai como enum nomeado no contrato, por atravessar a API em
  `CriarRoleRequest`/`ActualizarRoleRequest` (`permissoes.*`) e `RoleResource::permissoes`.
  `Role.nome`, `AtribuirRoleRequest::role` e `Utilizador.roles` **mantêm-se `string`** — é a tipagem
  correta para um conjunto aberto, e prometer um enum ali seria mentir ao cliente.

### Bloco 3 — Critério de contrato no workflow

- **RF-24:** Os 6 requisitos abaixo ficam escritos no local que `/ajusta-workflow` determinar, e os
  requisitos 1 e 2 são contemplados por `/cria-issue-modelo` e `/cria-issue-logica` ao criar features
  novas:

  | # | Requisito | Guarda automática |
  | --- | --- | --- |
  | 1 | `#[SchemaName]` em Resources e FormRequests expostos | ArchTest |
  | 2 | `<Acao><Feature>Request` no código, `Pedido<Acao><Feature>` no contrato | ArchTest |
  | 3 | Toda a operação tem descrição AO90 | teste sobre o documento gerado |
  | 4 | `Rule::enum` em vez de `Rule::in(array_column(...))` | ArchTest |
  | 5 | Nomes de schema em `^[A-Za-z][A-Za-z0-9]*$` | ArchTest |
  | 6 | Toda a `DomainException` está declarada em pelo menos um Controller | teste por reflexão |

## Requisitos não funcionais

- **RNF-01:** `composer test` verde na íntegra — Pint, Rector, ArchTest, type-coverage 100%, Larastan
  nível 9 a zero erros, cobertura 100%, `test:openapi` alinhado.
- **RNF-02:** As 4 classes do gerador e o atributo novo ficam cobertos por testes. Não são excluídos da
  cobertura.
- **RNF-03:** A geração é determinística: duas execuções seguidas produzem ficheiros idênticos byte a
  byte, sem o que o `--verificar` é inútil.
- **RNF-04:** Nenhum path, nome de campo de recurso ou código de estado muda. A única alteração
  observável em runtime são os slugs de permissão (RF-22) e os nomes dos parâmetros de caminho.
- **RNF-05:** A dependência `dedoc/scramble` fica em `require-dev` — o gerador é ferramenta de
  desenvolvimento e CI, não código de produção.

## Contratos de API

Nenhum endpoint é acrescentado, removido ou alterado. O que muda é a descrição deles:

| Mudança | Antes | Depois |
| --- | --- | --- |
| Schemas nomeados | 16 | 43 + 3 envelopes de domínio |
| `requestBody` inline | 17 | 0 |
| Objetos sem `required` | quase todos | 0 |
| Enums nomeados | 3 | 12 + `Permissao` |
| Operações sem descrição | várias | 0 |
| `Token` | `{ data?: { token?: string } }` | `{ token: string }`, envelope na resposta |
| 429 declarado | nenhum | toda a rota com `throttle:` |
| `security` | ausente | derivado do middleware; login público |
| 422 de domínio | ausente (o `agrupar-com` não tinha nenhum 422) | declarado nos 4 endpoints |
| Parâmetros de caminho | `{id}` (13×), `{documento}` (3×), `{principal}`/`{secundaria}` | nome real da rota, consistente |

## Modelo de dados

Sem migrations novas nem alterações de esquema. Alteração de **dados** em 7 migrations de seed:

| Slug antes | Slug depois |
| --- | --- |
| `categorias-documento.actualizar` | `categorias-documento.atualizar` |
| `tipos-documento.actualizar` | `tipos-documento.atualizar` |
| `documentos.actualizar` | `documentos.atualizar` |
| `entidades.actualizar` | `entidades.atualizar` |
| `roles.actualizar` | `roles.atualizar` |
| `utilizadores.actualizar` | `utilizadores.atualizar` |

## Regras de negócio

- **RN-01:** O enum `Permissao` é a fonte única do catálogo de permissões. Uma permissão que não exista
  no enum não existe no sistema — o catálogo é fechado porque são as policies, em código, que verificam
  slugs concretos: uma permissão que nenhuma policy verifica não faz nada.
- **RN-02:** Ao converter nomes de permissão vindos do Spatie para o enum usa-se `Permissao::from()`,
  não `tryFrom()`. Uma linha na BD fora do catálogo é um defeito e tem de falhar alto — filtrar em
  silêncio esconderia exatamente a divergência que o enum existe para impedir.
- **RN-03:** A validação de `permissoes.*` acumula `Rule::enum` **e** `Rule::exists`. O primeiro garante
  o catálogo e é o que nomeia o enum no contrato; o segundo apanha uma BD por migrar e transforma um 500
  tardio num 422 imediato. `AtribuirRoleRequest::role` mantém apenas `Rule::exists` — os roles são
  dados, não catálogo.
- **RN-04:** As respostas de erro de domínio são aplicadas **depois** da remoção do 422 sobre-declarado.
  A ordem inversa faz o `POST /entidades/{principal}/agrupar-com/{secundaria}` perder o 422 — que é a
  regressão exata que motivou este bloco.
- **RN-05:** O envelope de erro de domínio é `{status, detail}` **sem** `errors`. O contrato à mão
  declarava `ErrorValidacao` nestes endpoints, prometendo um campo que o handler de `DomainException`
  nunca devolve.
- **RN-06:** O `openapi.yaml` commitado é o contrato de referência. O gerador não expõe UI própria, para
  não existirem dois documentos consultáveis que possam divergir.

## Dependências

- Issues bloqueantes: nenhuma.
- Bloqueia: `findocprocessor-frontend#12` (serviço de autenticação), em pausa à espera desta.
- Dependência nova: `dedoc/scramble ^0.13.39` (`require-dev`), já aprovada na issue.

## Questões resolvidas

| Questão (do Brief) | Decisão |
| --- | --- |
| 1 — Granularidade dos envelopes de erro de domínio | Um schema nomeado por exceção. O custo é baixo (fonte única já existe) e restaura o `ErrorTransicaoInvalida`; o valor está na `description` de cada um. |
| 2 — Mecanismo de declaração | Atributo próprio lido pelo transformer. O `#[Response]` nativo resolve o `type` como tipo PHP e não referencia os envelopes, que não são classes. |
| 3 — Como `Permissao` chega ao contrato | `Rule::enum` **acumula** com `Rule::exists` (RN-03); `RoleResource::permissoes` devolve os cases com `from()` (RN-02). |
| 4 — Alcance do requisito 6 | Regra fraca-mas-robusta: toda a subclasse de `DomainException` aparece em pelo menos uma declaração de Controller, verificada por reflexão. A estrita não é expressável em `arch()` e seria frágil. |
| 5 — Mensagens PT `.in`/`.exists` → `.enum` | Texto das mensagens mantém-se; só a chave muda. Verificação explícita nas tarefas afetadas, não decisão pendente. |
| 6 — Ordem de implementação | Bloco 1 → 1-bis → 2 → 3. Os ArchTests 1/2/5 só passam depois das anotações existirem. O Bloco 3 não é adiável: sem ele a issue não fecha. |
| 7 — Onde ficam os testes do gerador | Exceção documentada ao padrão dual (que é por Action de feature slice, não por infra): `tests/Feature/OpenApi/` para invariantes e `--verificar`; `tests/Unit/Shared/OpenApi/` para o catálogo de envelopes. |
| 8 — Revalidação cruzada no frontend | Entra na definição de pronto (CA-09). A validação existente foi feita contra o contrato de `360e6c2`, antes do Bloco 2 — o `PERMISSAO_VALUES` nunca foi verificado. |
| 9 — WRN-041 | Mantém-se `PENDENTE` com âmbito reduzido e nota de que os slugs foram resolvidos aqui. Sem entrada nova. |
| 10 — Rotas de documentação (achado durante a Spec) | `Scramble::ignoreDefaultRoutes()`. O repo já serve `/docs` e `/openapi.yaml` em `routes/web.php` a partir do ficheiro commitado; registar `/docs/api` criaria um segundo documento consultável, gerado em runtime, que pode divergir do verificado em CI — e uma rota exposta a mais. |
| 11 — Nome da extensão de inferência (Checkpoint B) | `ApiResponseTypeInfer` → `InferidorRespostasApiResponse`. O nome não é imposto pelo framework (só a interface o é) e destoava das três classes irmãs, todas em PT. |
| 12 — Enum `Papel` (Checkpoint B) | **Não se cria.** A questão de nomenclatura (`Papel` vs `Role`) era secundária face ao facto de fundo: os roles são criados em runtime com nome livre, logo não são catálogo e não são enumeráveis. Ver RF-20. `Permissao` mantém-se, por ser catálogo fechado definido pelas policies. |

## Critérios de aceitação

- [ ] **CA-01:** O `openapi.yaml` é válido e a suite completa passa; fora da parte dos slugs, nenhuma
      alteração de comportamento foi necessária. *(issue)*
- [ ] **CA-02:** Após `migrate:fresh` + seeds, as permissões ficam com a grafia nova (`*.atualizar`) e
      as policies autorizam como antes. *(issue)*
- [ ] **CA-03:** No repo do frontend, `npm run sync:contract` produz os `*.model.ts` novos e
      `Permissao` entra em `enums.ts` com o respetivo `PERMISSAO_VALUES`. *(issue)*
- [ ] **CA-04:** Nenhum path, nome de campo de recurso ou código de estado mudou. *(issue)*
- [ ] **CA-05:** `composer test:openapi` falha (exit 1) quando se acrescenta um campo a um Resource sem
      regenerar, e passa depois de `php artisan openapi:gerar`. *(spec)*
- [ ] **CA-06:** O documento gerado satisfaz os invariantes: zero `requestBody` inline, zero respostas
      2xx com corpo sem schema, os 8 envelopes de erro presentes em `components.schemas`, 429 em toda a
      rota com `throttle:`, enums nomeados, zero operações sem descrição. *(spec)*
- [ ] **CA-07:** Os 4 endpoints da RF-16 declaram o 422 de domínio com o envelope correto — em especial
      o `agrupar-com`, que hoje não declara 422 nenhum. *(spec)*
- [ ] **CA-08:** Todos os nomes de schema batem `^[A-Za-z][A-Za-z0-9]*$` e não há colisões de basename.
      *(spec)*
- [ ] **CA-09:** A revalidação cruzada da CA-03 é corrida **depois** do Bloco 2 e o resultado fica
      registado no Debrief. *(spec)*
- [ ] **CA-10:** Os 6 ArchTests/testes do Bloco 3 existem e falham quando a regra é violada — verificado
      por violação deliberada e temporária de cada um. *(spec)*
- [ ] **CA-11:** Cobertura a 100% com as classes do gerador incluídas, sem exclusões. *(spec)*
- [ ] **CA-12:** `grep` por `hasPermissionTo('` com literal string em `app/` e `tests/` devolve zero
      ocorrências. As de `hasRole('` mantêm-se e são legítimas (RF-20). *(spec)*

## SYSTEM_SPEC a atualizar

> Escrita na Fase 3a (`/documenta-implementacao`), não agora.

- `docs/system_spec/04-infra/contrato-openapi.md` — **ficheiro novo**: como o contrato é gerado, as 4
  classes, o comando, o `--verificar` na pipeline, e por que razão as rotas do gerador estão desligadas.
- `docs/system_spec/00-index.md` — linha para o ficheiro novo (obrigatório).
- `docs/system_spec/02-shared/enums.md` — `Permissao`, e a razão de os roles **não** terem enum.
- `docs/system_spec/02-shared/http.md` — os 8 envelopes de erro e o 429.
- `docs/system_spec/04-infra/autorizacao.md` — permissões como enum, slugs AO90.
- `docs/system_spec/02-shared/convencoes-nomenclatura.md` — `#[SchemaName]`, `Pedido<Acao><Feature>`,
  `Rule::enum`.
- `docs/system_spec/02-shared/contratos-por-camada.md` — os 6 requisitos de contrato por camada.
- `docs/system_spec/07-testing.md` — exceção ao padrão dual para os testes de infra do gerador.
- `docs/system_spec/06-config.md` — `config/scramble.php`.
- `docs/system_spec/04-infra/ambiente-docker.md` — rebuild não destrutivo do `vendor/` do container.

## Verificação RGPD/NIS2

- **Dados pessoais:** nenhum novo. Os enums são catálogos de autorização; o contrato descreve campos que
  já existem. O `Utilizador` continua a expor `name`/`email` como já expunha.
- **Superfície de ataque:** *reduzida*. `Scramble::ignoreDefaultRoutes()` impede as rotas `/docs/api` e
  `/docs/api.json` de serem registadas; a documentação continua limitada às rotas de `routes/web.php`,
  que já estão condicionadas a `! app()->isProduction()`. A dependência fica em `require-dev`, fora do
  vendor de produção.
- **Ponto de atenção:** os slugs de permissão mudam. Uma BD que não seja recriada mantém os slugs
  antigos e todas as policies passam a negar — falha fechada (nega acesso), não aberta, mas total e
  invisível para os testes, que correm com `RefreshDatabase`. A CA-02 existe para isso.

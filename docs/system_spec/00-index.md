# System Spec — Índice

> Porta de entrada. Ler antes de qualquer actualização de spec.
> Para detalhe: abrir apenas o ficheiro indicado — nunca ler todos.

## Features implementadas

| Feature            | Ficheiro                             | Actions                                        | Rotas               |
| ------------------ | ------------------------------------ | ---------------------------------------------- | ------------------- |
| Auth               | `01-features/auth.md`                | 3 (Login, Logout, CriarToken)                  | 3 REST              |
| CategoriaDocumento | `01-features/categoria-documento.md` | 7 (5 CRUD + Restaurar + ListarComEstado)        | 5 REST + 1 especial |
| Entidade           | `01-features/entidade.md`            | 9 (5 CRUD + Restaurar + ConverterEmEmpresaMae + Remover + Agrupar) | 5 REST + 3 especiais |
| Role               | `01-features/role.md`                | 5 CRUD                                         | 5 REST              |
| Utilizador         | `01-features/utilizador.md`          | 8 (5 CRUD + AtribuirRole + Restaurar + Anonimizar) | 5 REST + 3 especiais |
| Documento          | `01-features/documento.md` (HTTP) + `01-features/documento-pipeline.md` (transições/triagem/mapa) + `01-features/documento-extracao-automatica.md` (recorder, lease, orquestradores) + `01-features/documento-reconciliacao.md` (scratch space + atomicidade) | 26 (8 expostas via endpoint + 18 sem HTTP, só programáticas — 8 de transição + 2 reivindicação + recorder + 7 pipeline automático de extracção, inc. análise de malware) | 8 REST |
| TipoDocumento      | `01-features/tipo-documento.md`      | 5 CRUD (sem SoftDelete)                        | 5 REST              |

## Features planeadas

| Feature | Actions planeadas                       |
| ------- | --------------------------------------- |
| Batch   | `ForceBatchCycleAction`                 |
| Files   | `ListDirectoryAction`, `OpenFileAction` |
| Sse     | `SseStreamAction`                       |

## Shared

| Componente                                                                                                                    | Ficheiro               |
| ----------------------------------------------------------------------------------------------------------------------------- | ---------------------- |
| Enums partilhados — apenas `app/Shared/Enums/` (`TipoMovimento`, `DirecaoOrdenacao`, `EstadoDocumento`, `FiltroEstadoRegisto`, `PosicaoEmpresaMae`, `ResultadoEtapa`); enums feature-local vivem no respectivo `01-features/<slug>.md` | `02-shared/enums.md`   |
| HTTP (`ApiResponse`, Exception Handler, cursor pagination, `TransicaoInvalidaException`)                                      | `02-shared/http.md`    |
| Estados de documento (9, máquina unificada) + Interface `EstadoDocumentoInterface` + 9 state objects (mapa de transições em `01-features/documento-pipeline.md`) | `02-shared/estados.md` |

## Padrões e convenções (Shared)

| Tema                                             | Ficheiro                               |
| ------------------------------------------------ | -------------------------------------- |
| Padrões de Actions (autorização dupla camada)    | `02-shared/padroes-acoes.md`           |
| Subpastas semânticas dentro de uma Feature (limiar de coesão, vocabulário, dicionário de sinónimos) | `02-shared/estrutura-subpastas-features.md` |
| Padrões de DTOs (Value Object)                   | `02-shared/padroes-dtos.md`            |
| Padrões de VOs de resultado/veredicto (construtor privado + factories) | `02-shared/padroes-value-objects.md` |
| Padrões de tipagem (array shape, `@throws`)      | `02-shared/padroes-tipagem.md`         |
| Convenções de nomenclatura (PT/EN, língua, métodos, variáveis, enums, FKs) | `02-shared/convencoes-nomenclatura.md` |
| Convenções de nomenclatura — sufixos estruturais (Interfaces, Classes abstractas, Events) | `02-shared/convencoes-nomenclatura-estruturas.md` |
| Contratos por camada (checklist arquitectural + nomes no contrato OpenAPI) | `02-shared/contratos-por-camada.md`    |
| Regras de negócio (`Regra*`) — catálogo e padrão | `02-shared/regras-negocio.md`          |
| Regras de transição do Documento (`RegraTransicaoEstado`, `RegraMoverFicheiro`, `RegraEliminarExtracaoTerminal`, `RegraNomearProcessado`, `RegraReconciliarLocalizacaoFicheiro`) | `02-shared/regras-transicao-documento.md` |
| SoftDelete — quando usar, Padrão B (hard delete + fallback) | `02-shared/soft-delete.md` |
| SoftDelete — FiltroEstadoRegisto, acesso a inactivos, RestaurarAction | `02-shared/soft-delete-listagem-restauro.md` |

## Modelos Eloquent

| Model                                                            | Ficheiro                            |
| ---------------------------------------------------------------- | ----------------------------------- |
| Convenções canónicas de Models                                   | `03-models/00-convencoes-models.md` |
| `User`                                                           | `03-models/user.md`                 |
| `CategoriaDocumento`                                             | `03-models/categoria-documento.md`  |
| `Entidade`                                                       | `03-models/entidade.md`             |
| `Role` (Spatie — audit via Observer)                             | `03-models/role.md`                 |
| `Documento` (migration, Model, Factory, relações, scopes)        | `03-models/documento.md`            |
| `Documento` (Policy, DTOs, Resource)                             | `03-models/documento-policy-resource.md` |
| `EtapaDocumento` (histórico append-only de estados do documento) | `03-models/etapa-documento.md`      |
| `ExtracaoDocumento` (dimensão de extracção 1-1 com `Documento`)  | `03-models/extracao-documento.md`  |
| `TipoDocumento` (migration, Model, Factory, Policy, DTOs, Resource) | `03-models/tipo-documento.md`     |

## Infra

| Subsistema                                   | Ficheiro                      | Estado                                                                                 |
| -------------------------------------------- | ----------------------------- | -------------------------------------------------------------------------------------- |
| Transações de BD                             | `04-infra/transactions.md`    | implementado                                                                           |
| Autorização (Roles/Permissions)              | `04-infra/autorizacao.md`     | implementado                                                                           |
| Repositories                                 | `04-infra/repositories.md`    | (dependente da complexidade da feature, atualmente está a ser substituido por Actions) |
| Cache / Redis                                | `04-infra/cache.md`           | implementado                                                                           |
| Logging estruturado                          | `04-infra/logging.md`         | implementado                                                                           |
| Audit trail (spatie/laravel-activitylog)     | `04-infra/audit-trail.md`     | implementado                                                                           |
| Jobs / Queue + Events de domínio             | `04-infra/queue-jobs.md`      | implementado (Events de transição + `ReconciliarFicheirosJob` + 5 Commands `extracao:*` agendados) |
| APIs externas — Extração via IA (Prism)      | `04-infra/extracao-ia.md`     | implementado (`PromptBuilder` + `ClienteExtracaoIAPrism`; orquestração do pipeline em `01-features/documento-extracao-automatica.md`) |
| Scan de malware (ClamAV self-hosted)          | `04-infra/malware.md`         | implementado                                                                           |
| Extractores de texto (pdfparser nativo + Tesseract OCR) | `04-infra/extracao-texto.md` | implementado                                                                 |
| PromptBuilder (system prompt de extracção)   | `04-infra/prompt-builder.md`  | implementado                                                                           |
| Geração do contrato OpenAPI (dedoc/scramble) | `04-infra/contrato-openapi.md` | implementado                                                                         |
| Contrato OpenAPI — envelopes e parâmetros de listagem reutilizados | `04-infra/contrato-openapi-envelopes.md` | implementado                                                       |
| Ambiente Docker + paridade de testes (MySQL) | `04-infra/ambiente-docker.md` | implementado                                                                           |
| CI/CD (GitHub Actions — jobs, gates de qualidade)  | `04-infra/ambiente-docker.md` (secção "CI") | implementado                                                             |

## Rotas

| Área                     | Ficheiro                            |
| ------------------------ | ----------------------------------- |
| Rotas Auth               | `05-routes/auth.md`                 |
| Rotas CategoriaDocumento | `05-routes/categorias-documento.md` |
| Rotas Entidade           | `05-routes/entidades.md`            |
| Rotas Role + Utilizador  | `05-routes/role.md`                 |
| Rotas Documento          | `05-routes/documento.md`            |
| Rotas TipoDocumento      | `05-routes/tipos-documento.md`      |
| Rotas planeadas          | `05-routes/planeadas.md`            |

## Configuração

| Área                                                 | Ficheiro                            |
| ----------------------------------------------------- | ------------------------------------- |
| `.env` (variáveis planeadas)                         | `06-config/01-env.md`               |
| Storage — discos de ficheiros (`filesystems.php`)    | `06-config/02-storage.md`           |
| Pipeline de extração (`extracao.php`, `prism.php`)   | `06-config/03-extracao.md`          |
| Concorrência do pipeline + malware (`pipeline.php`)  | `06-config/04-pipeline-malware.md`  |
| OpenAPI (Scramble)                                   | `06-config/05-scramble.md`          |
| Comando `verificar:producao`                         | `06-config/06-verificar-producao.md` |

## Testes

| Área                                                                                 | Ficheiro                                    |
| --------------------------------------------------------------------------------------- | ---------------------------------------------- |
| Padrão dual (Unit + Feature), estrutura de ficheiros, excepção OpenAPI                  | `07-testing/01-padrao-dual.md`               |
| Helpers de autenticação, `describe()` por role, matriz de autorização (3 estados)        | `07-testing/02-autorizacao.md`               |
| Paralelismo, cache entre workers, ArchTest, concorrência real (2 conexões MySQL)         | `07-testing/03-paralelismo-concorrencia.md`  |
| Pest 5 (`pest()->use()`, TIA, plugins, PHPStan sobre `tests/`) + pipeline de qualidade    | `07-testing/04-pest-config-qualidade.md`     |
| Suite E2E do pipeline (`tests/E2E/`, opt-in)                                             | `07-testing/05-e2e.md`                       |

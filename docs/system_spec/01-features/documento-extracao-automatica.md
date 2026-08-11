# System Spec — Feature: Documento (recorder, lease e orquestradores de extracção)

> `app/Features/Documento/Processamento/` + `app/Features/Documento/Atribuicao/`. Actions de
> transição/triagem simples + Executor partilhado + mapa De→Para ficam em
> `01-features/documento-pipeline.md`; reconciliação ficheiro↔BD em
> `01-features/documento-reconciliacao.md`.

---

## Recorder de extracção

| Action | Ability | Escreve | Move ficheiro |
|---|---|---|---|
| `RegistarEtapaExtracaoAction` | — (sem Gate, sistema) | `extracoes_documento` (upsert) + `EtapaDocumento` (`resultado`) | Não |

**`RegistarEtapaExtracaoAction`** (`app/Features/Documento/Processamento/`) — recorder do
pipeline: dado um `Documento` e um `RegistarEtapaExtracaoDto`, faz upsert (por `id_documento`, chave
única) da linha em `extracoes_documento` (scratch space: `texto_extraido`/`dados_json`/lease/tentativas)
e grava uma `EtapaDocumento` com `estado` igual ao estado actual do documento — que **é** já o passo
de análise em curso (`AnaliseTexto`, `AnaliseIaLocal`, …) — e `resultado` (Sucesso/Falha/EmCurso), tudo
na mesma `DB::transaction()`. Não altera `Documento.estado` nem usa `RegraTransicaoEstado` (não é uma
transição de negócio; o passo já é o estado). Contrato "substituição total": cada chamada substitui
inteiramente `texto_extraido`/`dados_json` — o chamador (os orquestradores de etapa, secção abaixo)
envia sempre o valor completo pretendido, nunca deltas. Sem `Gate::authorize` (acção de sistema) — `EtapaDocumento` gravada
com `id_utilizador = null`. Ver `03-models/extracao-documento.md`.

---

## Reivindicação por lease das etapas de análise

| Action | Ability | Escreve | Devolve |
|---|---|---|---|
| `ReivindicarDocumentoEmEtapaAction` | — (sem Gate, sistema) | `extracoes_documento.extracao_reclamada_em` (upsert) | `Documento\|null` |

**`ReivindicarDocumentoEmEtapaAction`** (`app/Features/Documento/Atribuicao/`)
— ao contrário de `ReivindicarDocumentoPendenteAction` (a mudança de estado `Pendente → AnaliseMalware`
já garante exclusão mútua), as 4 etapas de análise (`AnaliseTexto`/`AnaliseOcr`/`AnaliseIaLocal`/
`AnaliseCloud`) **não mudam de estado** ao serem reclamadas — a exclusão entre workers assenta num
lease com TTL (`extracao_reclamada_em`). Dentro de uma `DB::transaction()`: selecciona sob
`lockForUpdate()` o documento mais antigo no `EstadoDocumento` pedido cujo lease é nulo ou expirado
(`extracao_reclamada_em < now - config('extracao.ttl_lease')`, default 300s — `EXTRACAO_TTL_LEASE`),
grava `extracao_reclamada_em = now()` (`updateOrCreate` — cria a linha `extracoes_documento` se ainda
não existir) e devolve o `Documento`; `null` se não houver candidato. Sem `Gate` (sistema). Ver
`04-infra/transactions.md` para o padrão de concorrência e `07-testing/03-paralelismo-concorrencia.md` para o teste com 2 conexões
MySQL (`ReivindicarDocumentoEmEtapaConcorrenciaTest`).

---

## Orquestradores de etapa (pipeline automático de extracção)

Uma Action por estado de análise textual/IA — reclama por lease (secção acima), chama o motor puro de
`app/Infrastructure/` correspondente, interpreta o resultado e transiciona. Ficheiro fino: sem lógica
de motor, sem `Gate::authorize()` (acção de sistema). Invocadas sincronamente pelos Commands
`extracao:*` (`04-infra/queue-jobs.md`), não por Job em fila.

| Action | Motor invocado | Encaminhamento |
|---|---|---|
| `ProcessarAnaliseTextoDocumentoAction` | `ExtractorTextoNativo` (só PDF) | não-PDF → `AnaliseOcr` sem chamar o parser; PDF acima do threshold → `AnaliseIaLocal`; abaixo → `AnaliseOcr`; falha técnica → `RegistarFalhaTecnicaExtracaoAction` |
| `ProcessarAnaliseOcrDocumentoAction` | `ExtractorOcr` (Tesseract) | sucesso → `AnaliseIaLocal`; falha técnica → `RegistarFalhaTecnicaExtracaoAction` |
| `ProcessarAnaliseIaLocalDocumentoAction` | `ClienteIAInterface` (`CamadaIA::Local`) | camada inactiva (`extracao.local.activa`) → `AnaliseCloud` **sem** contar tentativa; veredicto completo → `ConcluirExtracaoDocumentoAction`; perigoso → `Perigoso`; desconhecido/incompleto → `AnaliseCloud`; falha técnica → `RegistarFalhaTecnicaExtracaoAction` |
| `ProcessarAnaliseCloudDocumentoAction` | `ClienteIAInterface` (`CamadaIA::Cloud`) | camada inactiva (`extracao.cloud.activa`) → `Erro` directo (`sem LLM cloud disponível`), sem contar tentativa; veredicto completo → `ConcluirExtracaoDocumentoAction`; perigoso → `Perigoso`; desconhecido/incompleto → `Erro` (última camada, sem escalar); falha técnica → `RegistarFalhaTecnicaExtracaoAction` |

`ProcessarAnaliseTextoDocumentoAction` detecta imagem vs. PDF pela extensão de
`nome_ficheiro_storage` (`pathinfo(...)['extension']`, preservada pelo `hashName()` do upload) — não
pela extensão original do utilizador. Os dois orquestradores de IA leem o `texto_extraido` mais
recente directamente de `ExtracaoDocumento` (não recebem o texto por parâmetro).

### Actions partilhadas (evitam duplicar lógica entre os 4 orquestradores)

**`ConcluirExtracaoDocumentoAction`** (`app/Features/Documento/Processamento/ConcluirExtracao/`) —
conclusão de um veredicto **completo**, idêntica em `AnaliseIaLocal`/`AnaliseCloud`: resolve
`RegraReconciliarEntidadesDocumento` (secção seguinte) e transiciona para `Processado`
(`TransicionarProcessadoDocumentoAction`). Empresa mãe não configurada (`ModelNotFoundException` do
`firstOrFail`) → `Erro` directo, sem contar tentativa (config operacional em falta, RN-06). Como
`TransicionarProcessadoDocumentoAction` é o único passo do pipeline com `Gate::authorize('update')` e
o pipeline corre sem sessão HTTP, a transição executa **autenticada como o responsável do documento**
(`Documento.id_responsavel`, o autor do upload — ver `project_jobs_correm_como_primeiro_utilizador`),
com restauro explícito (`Auth::login`/`Auth::logout`) do utilizador anterior no `finally`.

**`RegistarFalhaTecnicaExtracaoAction`** (`app/Features/Documento/Processamento/`)
— tecto de tentativas técnicas (RF-12), partilhado pelos 4 orquestradores: regista a falha via
`RegistarEtapaExtracaoAction` (preservando `texto_extraido`/`dados_json` já existentes — contrato de
substituição total do recorder) e incrementa `extracao_tentativas`; ao atingir
`config('extracao.max_tentativas')` (3) transiciona para `Erro`, caso contrário devolve o `Documento`
inalterado (retentado no próximo ciclo). Só falhas **técnicas** (excepção do motor/cliente) passam por
aqui — saltos semânticos (threshold, veredicto, camada inactiva) nunca incrementam (RN-04).

### Reconciliação de entidades por NIF

**`RegraReconciliarEntidadesDocumento`** (`app/Features/Documento/Processamento/ConcluirExtracao/`,
invocada por `ConcluirExtracaoDocumentoAction`) — dado um `ResultadoExtracaoIA` completo (emissor=
fornecedor, destinatário=cliente) e o `TipoDocumento` classificado, situa a empresa mãe por
**correspondência de NIF** (não por posição sugerida ao modelo — a extração é role-neutral, ver
`04-infra/prompt-builder.md`):

| Condição do lado | Resolução | `id_<lado>` |
|---|---|---|
| NIF do lado == NIF da empresa mãe | `Entidade::whereEmpresaAplicacao()->firstOrFail()` (singleton) | preenchido |
| lado com NIF (e não é a empresa mãe) | `firstOrCreate` por `nif` normalizado (`nome` + flag `e_fornecedor`/`e_cliente`) | preenchido |
| lado sem NIF (e não é a empresa mãe) | não cria `Entidade` | `null` |

O NIF é a chave (o nome pode abreviar/variar; o NIF ou está completo ou não serve). Se o NIF da mãe
não coincidir com **nenhum** dos lados, o documento não a envolve → `ModelNotFoundException` (o
orquestrador encaminha para `Erro`). Sem empresa mãe configurada, `firstOrFail()` lança a mesma
excepção. Ambas são apanhadas por `ConcluirExtracaoDocumentoAction`.

**Correcção de tipo/categoria pela direcção:** a direcção da empresa mãe (por NIF — fornecedor vs
cliente) é a fonte de verdade da categoria. Se o `TipoDocumento` classificado pela IA tiver a
`posicao_empresa_mae` contrária (ex.: uma venda de serviços emitida pela mãe classificada como um
tipo de "cliente"), a regra re-selecciona o único tipo com a posição correcta — a IA classifica a
**natureza**, o NIF decide o **sentido** (compra vs venda).

Devolve `ResultadoReconciliacaoEntidades` (VO: `idFornecedor`, `idCliente`, `idCategoria` — do tipo
resolvido pela direcção —, `nomeFornecedorParaNome` — o nome extraído, ou o nome da empresa mãe se o
extraído vier vazio, usado como fallback de `RegraNomearProcessado`). A duplicação de `Entidade` por
NIF imperfeito entre chamadas da IA é risco aceite (mitigado por uma futura funcionalidade de agrupar
entidades duplicadas) — aqui a idempotência é estrita por `nif` normalizado.

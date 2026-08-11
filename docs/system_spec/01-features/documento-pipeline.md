# System Spec — Feature: Documento (pipeline em background)

> `app/Features/Documento/` — Actions e componentes **sem endpoint HTTP**, invocados apenas
> programaticamente (Commands `extracao:*` agendados no `Schedule` + `ReconciliarFicheirosJob`).
> Superfície HTTP (criação/leitura/transições retidas, DTOs, Events, Controller/Resources,
> autorização) em `01-features/documento.md`. Recorder, lease e os 4 orquestradores de etapa de
> extracção automática (`ProcessarAnalise*`) em `01-features/documento-extracao-automatica.md`.

---

## Visão geral

18 Actions sem endpoint HTTP: 8 de transição simples (5 `MarcarAnalise*` + `MarcarErro` +
`MarcarPerigoso` + `TransicionarProcessadoDocumentoAction`), 3 de reivindicação/triagem
(`ReivindicarDocumentoPendenteAction`, `ProcessarAnaliseMalwareDocumentoAction`,
`ReivindicarDocumentoEmEtapaAction` — `app/Features/Documento/Atribuicao/`),
`RegistarEtapaExtracaoAction` (recorder de extracção) e **6 Actions do pipeline automático de
extracção** (`app/Features/Documento/Processamento/`, ver secção dedicada abaixo): os 4
orquestradores de etapa (`ProcessarAnaliseTexto`/`ProcessarAnaliseOcr`/`ProcessarAnaliseIaLocal`/
`ProcessarAnaliseCloud`) + as duas Actions partilhadas que invocam (`ConcluirExtracaoDocumentoAction`,
`RegistarFalhaTecnicaExtracaoAction`). Todas correm em background, sem utilizador autenticado — ver
"Transições de sistema (sem Gate)" no fim.

> **Máquina de estados unificada:** a extracção corre localmente, por isso cada passo de análise
> (`AnaliseMalware`, `AnaliseTexto`, `AnaliseOcr`, `AnaliseIaLocal`, `AnaliseCloud`) é um **estado
> próprio** de `EstadoDocumento` — não existe já uma segunda dimensão `EtapaExtracao`. O histórico de
> IA é gravado como uma `EtapaDocumento` cujo `estado` é o passo em curso (ver "Recorder").

---

## Actions de transição de pipeline (sem endpoint HTTP)

| Action | Ability | De | Para | Move ficheiro |
|---|---|---|---|---|
| `MarcarAnaliseMalwareDocumentoAction` | — (sistema) | `Pendente` | `AnaliseMalware` | Não (fica em `entrada`) |
| `MarcarAnaliseTextoDocumentoAction` | — (sistema) | `AnaliseMalware` | `AnaliseTexto` | Não (fica em `entrada`) |
| `MarcarAnaliseOcrDocumentoAction` | — (sistema) | `AnaliseTexto` | `AnaliseOcr` | Não (fica em `entrada`) |
| `MarcarAnaliseIaLocalDocumentoAction` | — (sistema) | `AnaliseTexto` ou `AnaliseOcr` | `AnaliseIaLocal` | `entrada → enviado` |
| `MarcarAnaliseCloudDocumentoAction` | — (sistema) | `AnaliseIaLocal` | `AnaliseCloud` | Não (fica em `enviado`) |
| `TransicionarProcessadoDocumentoAction` | `update` | `AnaliseIaLocal` ou `AnaliseCloud` | `Processado` | `enviado → processado` + rename |
| `MarcarErroDocumentoAction` | — (sistema) | qualquer `Analise*` | `Erro` | origem → `erro` |
| `MarcarPerigosoDocumentoAction` | — (sistema) | `AnaliseMalware`, `AnaliseIaLocal` ou `AnaliseCloud` | `Perigoso` | origem → `perigoso` |

Todas delegam em `ExecutorTransicaoDocumento::executar()`.

As 5 `MarcarAnalise*` são flags de transição de sistema (sem `Gate`, sem DTO próprio) — cada uma
apenas move o `Documento` para o passo de análise seguinte; um `motivo` opcional distingue casos
(ex.: `MarcarAnaliseTexto($documento, 'scan de malware desligado')`).

`TransicionarProcessadoDocumentoAction` — preenche campos de domínio (fornecedor/cliente/categoria/
valor/data); usa `RegraNomearProcessado` para gerar o nome canónico. DTO:
`TransicionarProcessadoDocumentoDto` — `idFornecedor`/`idCliente`/`valor`/`dataDocumento` são
**nullable** (documentos "parciais": extractos/avisos onde um dos lados não tem contraparte real,
`espera_<lado> = false`); `idCategoria` continua sempre obrigatório. Só faz `findOrFail` do fornecedor
quando `idFornecedor` não é nulo. Emite `DocumentoProcessadoEvent`. Alcançável do fim do pipeline de
IA (`AnaliseIaLocal` directo ou via `AnaliseCloud`), sempre através de `ConcluirExtracaoDocumentoAction`
(secção "Orquestradores de etapa" abaixo).

`MarcarErroDocumentoAction` — DTO `MarcarErroDocumentoDto` (campo `mensagemErro`). Emite
`DocumentoMarcadoErroEvent`. Alcançável de **qualquer** passo de análise que falhe (`AnaliseMalware`,
`AnaliseTexto`, `AnaliseOcr`, `AnaliseIaLocal`, `AnaliseCloud`) — genérica, sem alteração de código
entre os casos.

`MarcarPerigosoDocumentoAction` — DTO `MarcarPerigosoDocumentoDto` (campo `motivo`). Alcançável de
`AnaliseMalware` (scan) e dos passos de IA `AnaliseIaLocal`/`AnaliseCloud` (guardrail de conteúdo).
Emite `DocumentoMarcadoPerigosoEvent`.

---

## Actions de triagem e reivindicação de pipeline

| Action | Ability | De | Para | Move ficheiro |
|---|---|---|---|---|
| `ReivindicarDocumentoPendenteAction` | — (sem Gate, sistema) | `Pendente` | `AnaliseTexto`/`Perigoso`/`Erro` (via `ProcessarAnaliseMalwareDocumentoAction`) | Não/origem → `perigoso`/`erro` |
| `ProcessarAnaliseMalwareDocumentoAction` | — (sem Gate, sistema) | `Pendente` | `AnaliseMalware` → `AnaliseTexto`/`Perigoso`/`Erro` | conforme a Action delegada |

`ReivindicarDocumentoPendenteAction` (`app/Features/Documento/Atribuicao/`) — reutilizada
por `ExecutarScanExtracaoCommand` (`extracao:run-scan`, `04-infra/queue-jobs.md`): abre
`DB::transaction()` (ponto de entrada, sem Action chamante), bloqueia (`lockForUpdate()`) o próximo
`Documento` `Pendente` (scope `wherePendente()`) e delega em `ProcessarAnaliseMalwareDocumentoAction` (transação
aninhada via `SAVEPOINT`).
Evita que dois workers concorrentes reivindiquem o mesmo documento — ver `04-infra/transactions.md`
para o padrão completo e `07-testing/03-paralelismo-concorrencia.md` para o teste de concorrência real (duas conexões MySQL).

`ProcessarAnaliseMalwareDocumentoAction` (`app/Features/Documento/Processamento/`) — admite primeiro o `Documento` a
`AnaliseMalware` (`Pendente → AnaliseMalware`, via `MarcarAnaliseMalwareDocumentoAction`), depois corre
o `AnalisadorMalware` sobre o ficheiro (disco `entrada`), **dentro da mesma transacção/lock** que o
reivindica (não abre transacção própria), e ramifica a partir de `AnaliseMalware`: infectado →
`MarcarPerigosoDocumentoAction` (motivo = assinatura); limpo → `MarcarAnaliseTextoDocumentoAction`;
não configurado (camada `clamd` inactiva) → `MarcarAnaliseTextoDocumentoAction` com motivo "scan de
malware desligado"; falha do scan (`FalhaAnaliseMalwareException`) → `MarcarErroDocumentoAction` com o
motivo = razão da falha. Ver `04-infra/malware.md` para o contrato `AnalisadorMalware`.

---

> Recorder de extracção (`RegistarEtapaExtracaoAction`), reivindicação por lease
> (`ReivindicarDocumentoEmEtapaAction`) e os 4 orquestradores de etapa (`ProcessarAnalise*` +
> Actions partilhadas + reconciliação de entidades por NIF) estão em
> `01-features/documento-extracao-automatica.md`.

---

## Executor partilhado interno

### `ExecutorTransicaoDocumento`

**Ficheiro:** `app/Features/Documento/Operacoes/Transicao/ExecutorTransicaoDocumento.php`

Orquestrador partilhado pelas 10 Actions de transição. Encapsula a mecânica comum:

```
regraTransicao->handle($de, $para)   ← valida De→Para
regraMover->handle(...)              ← move ficheiro (fora da transação)
DB::transaction()
  documento->update([estado, disco, nome, ...campos domínio])
  regraEliminarExtracao->handle($documento, $novoEstado)  ← se terminal, apaga ExtracaoDocumento (RGPD)
  regraReporTentativas->handle($documento, $novoEstado)   ← avanço não-terminal: extracao_tentativas = 0
  historico()->create([estado, motivo, id_utilizador])
  cache->invalidarCache(Documentos)
  Event::dispatch($evento($documento))  ← se evento fornecido
catch (\Throwable)
  regraMover->handle(...)            ← compensação: repor na origem
  throw $erro
```

`RegraReporTentativasExtracao` (RN-05/RF-13) repõe `extracao_tentativas = 0` sempre que o documento
avança para um estado **não-terminal** — a nova etapa arranca com o orçamento de tentativas cheio;
**nunca** reposto numa transição para `Erro`. No-op se não existir `ExtracaoDocumento`. Catálogo
completo em `02-shared/regras-transicao-documento.md`.

**Assinatura:**
```php
executar(
    Documento $documento,
    EstadoDocumento $novoEstado,
    string $motivo,
    array $camposDominio = [],
    ?string $nomeDestino = null,
    ?Closure $evento = null,       // factory: fn(Documento): Event
): Documento
```

Não é uma Action — não tem `Gate::authorize()` própria. A autorização é sempre feita pela Action
chamante antes de invocar `executar()`.

---

## Regras de transição — mapa De → Para

A mudança de estado é sempre feita por Actions de transição, **nunca** com `if ($doc->estado == ...)`.
O mapa central é validado por `RegraTransicaoEstado` (ver `02-shared/regras-transicao-documento.md`).

| De               | Para             | Action                                  | Via                  |
| ---------------- | ---------------- | --------------------------------------- | -------------------- |
| `Pendente`       | `AnaliseMalware` | `MarcarAnaliseMalwareDocumentoAction` (via `ProcessarAnaliseMalwareDocumentoAction`) | pipeline |
| `AnaliseMalware` | `AnaliseTexto`   | `MarcarAnaliseTextoDocumentoAction` (via `ProcessarAnaliseMalwareDocumentoAction`)   | pipeline (scan limpo) |
| `AnaliseMalware` | `Perigoso`       | `MarcarPerigosoDocumentoAction` (via `ProcessarAnaliseMalwareDocumentoAction`)       | pipeline (infectado) |
| `AnaliseMalware` | `Erro`           | `MarcarErroDocumentoAction` (via `ProcessarAnaliseMalwareDocumentoAction`)           | pipeline (falha do scan) |
| `AnaliseTexto`   | `AnaliseOcr`     | `MarcarAnaliseOcrDocumentoAction`       | pipeline (texto insuficiente) |
| `AnaliseTexto`   | `AnaliseIaLocal` | `MarcarAnaliseIaLocalDocumentoAction`   | pipeline             |
| `AnaliseTexto`   | `Erro`           | `MarcarErroDocumentoAction`             | pipeline             |
| `AnaliseOcr`     | `AnaliseIaLocal` | `MarcarAnaliseIaLocalDocumentoAction`   | pipeline             |
| `AnaliseOcr`     | `Erro`           | `MarcarErroDocumentoAction`             | pipeline             |
| `AnaliseIaLocal` | `AnaliseCloud`   | `MarcarAnaliseCloudDocumentoAction`     | pipeline (IA local insuficiente) |
| `AnaliseIaLocal` | `Processado`     | `TransicionarProcessadoDocumentoAction` | pipeline             |
| `AnaliseIaLocal` | `Perigoso`       | `MarcarPerigosoDocumentoAction`         | pipeline (guardrail) |
| `AnaliseIaLocal` | `Erro`           | `MarcarErroDocumentoAction`             | pipeline             |
| `AnaliseCloud`   | `Processado`     | `TransicionarProcessadoDocumentoAction` | pipeline             |
| `AnaliseCloud`   | `Perigoso`       | `MarcarPerigosoDocumentoAction`         | pipeline (guardrail) |
| `AnaliseCloud`   | `Erro`           | `MarcarErroDocumentoAction`             | pipeline             |
| `Erro`           | `Pendente`       | `ReprocessarDocumentoAction`            | HTTP (reabre pipeline) |
| `Processado`     | `Processado`     | `CorrigirDocumentoAction`               | HTTP (self-loop)     |

Qualquer par não listado lança `TransicaoInvalidaException` (→ 422).

Os state objects (`02-shared/estados.md`) são read-only — sem método `correct()`. A transição, o
movimento de ficheiro entre discos e o registo em `EtapaDocumento` são feitos pelas Actions acima.

> A dimensão de extracção (`ExtracaoDocumento` como scratch space) e o contrato de atomicidade
> ficheiro↔BD (reconciliação) estão documentados em `01-features/documento-reconciliacao.md`.

---

## Transições de sistema (sem Gate)

As 7 transições intermédias de pipeline **não têm `Gate::authorize`** — correm sempre em background
(Commands `extracao:*` agendados no `Schedule`, `04-infra/queue-jobs.md`), sem utilizador autenticado:
as 5 `MarcarAnalise*` (`MarcarAnaliseMalwareDocumentoAction`, `MarcarAnaliseTextoDocumentoAction`,
`MarcarAnaliseOcrDocumentoAction`, `MarcarAnaliseIaLocalDocumentoAction`,
`MarcarAnaliseCloudDocumentoAction`), `MarcarErroDocumentoAction` e `MarcarPerigosoDocumentoAction`. A
`EtapaDocumento` que gravam fica como **passo de sistema** (`id_utilizador = null`).
`ReivindicarDocumentoPendenteAction`, `ReivindicarDocumentoEmEtapaAction`, `ProcessarAnaliseMalwareDocumentoAction`,
`RegistarEtapaExtracaoAction`, os 4 orquestradores de etapa (`ProcessarAnalise*`) e
`RegistarFalhaTecnicaExtracaoAction` seguem o mesmo padrão — sem Gate.

O `TransicionarProcessadoDocumentoAction` é a excepção: apesar de não ter endpoint, **mantém
`Gate::authorize('update')`** porque escreve os dados de negócio extraídos (fornecedor, valor,
categoria, nome canónico) — é um write significativo, não uma mera flag de estado. Ver padrão em
`02-shared/padroes-acoes.md`. Como o pipeline automático corre sem sessão HTTP,
`ConcluirExtracaoDocumentoAction` autentica temporariamente como o responsável do documento
(`id_responsavel`) só para satisfazer este Gate, restaurando o utilizador anterior (ou logout) logo a
seguir — ver secção "Orquestradores de etapa" acima.

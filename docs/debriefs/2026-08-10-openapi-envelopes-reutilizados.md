# Debrief: extrair envelopes de resposta e query params reutilizados para `components` do `openapi.yaml`

**Issue:** #127
**Branch:** refactor/openapi-envelopes-reutilizados
**Data:** 2026-08-10
**Commits:** 4 commits (`bba52f0`, `30f34ee`, `84d3aaf`, `fe5629b`)

## O que foi implementado

Os envelopes de sucesso e a paginação, que saíam inline e repetidos em cada resposta 2xx do
`openapi.yaml`, passaram a `$ref` para schemas nomeados em `components.schemas`; os quatro query
params que se repetem tal e qual nas seis listagens passaram a `$ref` em `components.parameters`.

- `EnvelopeDados` (tipo Infer marcador) + `EsquematizadorEnvelopeDados`
  (`TypeToSchemaExtension::reference()`) dão nome ao envelope `{ data: <Recurso> }` — 27 respostas
  passam a `$ref Envelope<Recurso>` ou `$ref Envelope<Recurso>ComRelacoes`, decidido por
  `CatalogoEnvelopesSucesso` a partir de um catálogo explícito, nunca por heurística.
- `TransformadorEnvelopePaginado` (`DocumentTransformer`, registado depois de
  `TransformadorRespostasErro`) nomeia o envelope paginado completo por recurso
  (`EnvelopePaginado<Recurso>`) e os dois schemas partilhados `LinksPaginacao`/`MetaPaginacao`, nas
  6 operações `*.index`.
- `CatalogoParametrosListagem` + `NormalizadorParametrosListagem` promovem `per_page`, `direction`,
  `cursor` e o `estado` tipado `FiltroEstadoRegisto` a `components.parameters`, operando sobre o
  array já serializado do documento (depois de todos os `DocumentTransformer`, incluindo o de
  erros) — nunca sobre os objectos do gerador.
- `GeradorContratoOpenApi` centraliza a chamada ao `Generator` + normalizador num único ponto,
  usado tanto por `GerarOpenApiCommand` como por `tests/Pest.php`.
- `openapi.yaml` regenerado: 17 schemas + 4 parameters novos; forma dos dados em runtime inalterada
  (verificado por comparação com deref recursivo — ver "Decisões tomadas").

## Ficheiros alterados

| Ficheiro | Tipo de alteração | Notas |
| -------- | ----------------- | ----- |
| `app/Shared/OpenApi/EnvelopeDados.php` | criado | Tipo Infer marcador; `MARCA_SEM_CACHE` evita o colapso de variantes (ver "Decisões tomadas") |
| `app/Shared/OpenApi/CatalogoEnvelopesSucesso.php` | criado | Fonte única dos nomes `Envelope<Recurso>` e `Envelope<Recurso>ComRelacoes`; variante desconhecida lança `\InvalidArgumentException` |
| `app/Shared/OpenApi/EsquematizadorEnvelopeDados.php` | criado | `TypeToSchemaExtension`; `reference()`/`toSchema()` do envelope simples |
| `app/Shared/OpenApi/TransformadorEnvelopePaginado.php` | criado | `DocumentTransformer`; envelope paginado + `LinksPaginacao`/`MetaPaginacao` |
| `app/Shared/OpenApi/CatalogoParametrosListagem.php` | criado | Mapa nome do param → nome em `components.parameters`, restrito ao que se repete |
| `app/Shared/OpenApi/NormalizadorParametrosListagem.php` | criado | Substitui parâmetros catalogados por `$ref` no array final, preservando posição |
| `app/Shared/OpenApi/GeradorContratoOpenApi.php` | criado | Seam único: `Generator` + normalizador, partilhado por comando e testes |
| `app/Shared/OpenApi/InferidorRespostasApiResponse.php` | alterado | `construirEnvelopeDeDados()` devolve `EnvelopeDados::envolver()` em vez de `KeyedArrayType` anónimo; assinatura `Type $recurso` (código morto `?? new ArrayType` removido) |
| `app/Providers/ScrambleServiceProvider.php` | alterado | Regista `EsquematizadorEnvelopeDados` e `TransformadorEnvelopePaginado` (depois do de erros) |
| `app/Console/Commands/GerarOpenApiCommand.php` | alterado | Passa a usar `GeradorContratoOpenApi` |
| `tests/Pest.php` | alterado | `contratoOpenApiGerado()` passa a usar `GeradorContratoOpenApi` (mesmo seam do comando) |
| `openapi.yaml` | regenerado | 17 schemas + 4 parameters novos; 33 respostas + 6×4 params passam a `$ref` |
| `tests/Feature/OpenApi/ContratoInvariantesTest.php` | alterado | Invariantes novas: nenhuma resposta 2xx inline, nenhum param promovido inline, variantes de eager-load distintas, sem prefixo `Error` indevido |
| `tests/Unit/Shared/OpenApi/*Test.php` (7 ficheiros) | criados | Cobertura unitária de cada classe nova — ver "Verificação final" |

## Decisões tomadas

| Decisão | Alternativa considerada | Porquê esta |
| ------- | ----------------------- | ----------- |
| `EnvelopeDados::MARCA_SEM_CACHE` para escapar à cache do `TypeTransformer` | Subclasse de `KeyedArrayType`; deixar como estava (colapso silencioso) | `TypeTransformer::shouldCache()` exclui `JsonResource` da cache por a sua forma depender da análise de eager-load; o `Generic` do envelope embrulhava um Resource sem herdar essa exclusão — as 27 respostas colapsaram em 7 sem erro nenhum na primeira versão. Corrigido com um atributo fora da lista que `shouldCache()` tolera. Uma subclasse de `KeyedArrayType` não serviria: o ramo interno de `KeyedArrayType` em `transformUncached()` corre antes de `handleUsingExtensions()`, e a extensão nunca dispararia |
| `components.parameters` promovido por normalizador sobre o array final, fora do `DocumentTransformer` | Registar via `DocumentTransformer`/`Components` como os schemas | Duas razões independentes: (1) `Support/Generator/Components.php` só suporta `schemas`/`responses`/`securitySchemes` — não há onde registar `parameters` pela via dos objectos do gerador; (2) `TransformadorRespostasErro::removerValidacaoImpossivel()` decide se há 422 testando `$parametro instanceof Parameter && $parametro->in === 'query'` — trocar por referências antes dele correr faria as 6 listagens perderem o 422 |
| Discriminador de variante (`ComRelacoes`) por catálogo explícito | Concatenar os campos obrigatórios extra no nome (`EnvelopeDocumentoComCategoriaClienteFornecedor`) | Determinístico nos dois casos, mas a concatenação é ilegível e muda sozinha se um `whenLoaded` mudar; o catálogo mantém nomes estáveis e lança em variante desconhecida (RNF-03) |
| `#[SchemaName]`/DTO com `@template` rejeitado (confirma CA-01) | — | `ClassBasedReference::getClassBasedName()` só nomeia classes reais; um DTO `EnvelopeDados` com `@template` daria um único schema partilhado pelas 27 respostas, o oposto do que a issue pede |
| `GeradorContratoOpenApi` como seam único entre comando e `tests/Pest.php` | Aplicar o normalizador em dois pontos (comando e `contratoOpenApiGerado()`), como o Plano previa | Dois pontos de invocação: um passo acrescentado a um deixaria o outro a avaliar um documento diferente do que vai para disco |

## Desvios ao Plano

- **`GeradorContratoOpenApi` não estava previsto** — ver "Decisões tomadas".
- **CA-08 não precisou de teste novo.** `GerarOpenApiCommandTest` já tinha o teste de determinismo
  byte a byte; passa agora pelo `GeradorContratoOpenApi`, logo cobre o normalizador sem alteração.
- **Nomeação movida para o catálogo.** No Plano, a decisão do nome vivia em `reference()` da
  extensão; ficou toda em `CatalogoEnvelopesSucesso::nomearEnvelopeDoRecurso()` — os ramos
  defensivos na extensão eram impossíveis de testar sem a maquinaria completa do Infer.
- **Renomeações da triagem semântica** (já corrigidas no Plano antes da Fase 2, aplicadas
  literalmente): `EsquematizadorEnvelopeDados`, `NormalizadorParametrosListagem`,
  `normalizarParametros()`, `registarSchemaPartilhado()`.
- **Regra do escuteiro:** `construirEnvelopeDeDados()` tinha `?Type $recurso` com fallback
  `?? new ArrayType` morto — `getArg()` do Scramble devolve sempre um `Type` não-nulável
  (`UnknownType` por omissão), o ramo nunca corria. Detectado por um teste que assumia `ArrayType`
  e recebeu `UnknownType`. Assinatura corrigida para `Type $recurso`.

## Aprendizagens

A implementação desta issue tornou explícito um limite do padrão "Actions injectam interface
quando há substituição prevista" aplicado a infraestrutura de terceiros: o Scramble não é código de
domínio, mas as suas regras internas (`shouldCache()`, `ensureValidReference()`) condicionam o
desenho tanto quanto uma regra de negócio condicionaria uma Action — a única forma de descobrir a
exclusão de `JsonResource` na cache foi instrumentar `reference()` e contar chamadas, não ler a
documentação pública. Ficou mais claro que "ler o vendor antes de desenhar" (already exigido pelo
Brief desta issue) não é precaução — é o único ponto de verdade quando a biblioteca decide
comportamento por `instanceof` em vez de por contrato. Também ficou mais claro o valor de separar
"onde o nome é decidido" (catálogo, testável isoladamente com dados puros) de "onde o nome é usado"
(extensão do Scramble, só testável com a maquinaria do Infer) — a mesma divisão que já existia em
`CatalogoEnvelopesErro`/`TransformadorRespostasErro`, agora replicada por necessidade de teste, não
por imitação do padrão.

## SYSTEM_SPEC a actualizar

- `docs/system_spec/04-infra/contrato-openapi.md` — classes novas de `app/Shared/OpenApi/`;
  `InferidorRespostasApiResponse` deixa de produzir estruturas anónimas.
- `docs/system_spec/02-shared/contratos-por-camada.md` — guarda automática nova em
  `ContratoInvariantesTest` para respostas 2xx e query params reutilizados.

## Verificação final

- [x] Linter a verde (Pint + Rector, `composer test:lint`)
- [x] Testes a verde — `composer test`: 1302 testes, 3059 asserções, arch 15/15, Larastan nível 9
      zero erros, type-coverage 100%, cobertura 100%, `openapi:gerar --verificar` alinhado
- [x] Nenhum dado sensível em logs — alteração não toca em logging
- [x] Nenhum segredo em código — alteração é puramente estrutural do contrato

## Ambiente

`WRN-042` (`checkpoint:scan`, `NPM CVE Audit` a FAIL) é dev-only e não introduzido por esta issue —
`package.json`/`package-lock.json` idênticos à `main`, `npm audit --omit=dev` = 0 vulnerabilidades;
repetição de WRN-001/016/032. Ver `docs/process-warnings.md`.

# Skill: executa-triagem-semantica

Executa uma revisão semântica — nomenclatura, legibilidade/duplicação, nomenclatura de interfaces —
que nenhuma ferramenta automática (Pint/Rector/Larastan/`checkpoint:scan`) cobre, porque exige leitura
de intenção, não sintaxe. Não tem checklist fixo: lê os ficheiros de `docs/system_spec/` relevantes
para o tipo de ficheiro em causa **em tempo real**, para nunca ficar desactualizada quando o spec
ganha uma regra nova.

> **Categoria:** executa
> **Usado em:** `/implementa-plano` (`alvo=tarefa-planeada` antes de Implementar; `alvo=codigo` por
> tarefa, antes do checkpoint) · `/planeia-issue` (`alvo=plano`, depois de `escreve-plan`)
> **Produz:** relatório ✅ limpo, informação de contexto (sem correcção), ou violações corrigidas

## Contrato

**Input:** `alvo`: `tarefa-planeada` | `codigo` | `plano`

**Output:**
- `tarefa-planeada` / `plano` → nenhuma correcção; só informa o contexto de escrita/planeamento
- `codigo` → relatório ✅ limpo, ou lista de violações corrigidas antes do checkpoint

---

## Tabela — tipo de ficheiro → specs a consultar

| Tipo de ficheiro | Specs a ler |
|---|---|
| Model (`app/Models/*.php`) | `03-models/00-convencoes-models.md` |
| Action (`*Action.php`) | `02-shared/padroes-acoes.md` (+ `02-shared/estados.md` se envolver `Documento`) + `02-shared/estrutura-subpastas-features.md` (posicionamento da pasta) |
| Interface (`Contrato*.php`) | `02-shared/contratos-por-camada.md` |
| DTO / Value Object | `02-shared/padroes-dtos.md` |
| Repository (`*Repository.php`) | `04-infra/repositories.md` |
| Job (`app/Jobs/*.php`) | `04-infra/queue-jobs.md` |
| Event (`app/Events/*.php`) | `02-shared/convencoes-nomenclatura-estruturas.md` (sufixo `Event` + nome no passado) + `04-infra/queue-jobs.md` (catálogo) |
| Migration (`database/migrations/*.php`) | `03-models/00-convencoes-models.md` |
| Teste (`tests/**/*.php`) | `07-testing/` (ver `00-index.md`) (+ o spec do tipo de ficheiro sob teste) |
| *(qualquer ficheiro PHP)* | `02-shared/convencoes-nomenclatura.md` + `02-shared/padroes-tipagem.md` — **sempre**, nomenclatura e tipagem são transversais |

Se um tipo de ficheiro não constar da tabela (categoria nova no repositório), acrescentar uma linha
antes de prosseguir — não inventar regra sem fonte.

---

## Comportamento por `alvo`

### `alvo=tarefa-planeada` (leve — antes de "Implementar")

1. Ler o título/descrição da tarefa actual no Plano e inferir que tipo(s) de ficheiro vai criar/alterar
   (ex.: "Criar `CriarCategoriaAction`" → Action).
2. Carregar (`Read`) só os specs correspondentes na tabela.
3. Sem ciclo de correcção — o conteúdo lido serve apenas para informar a escrita do código a seguir.
   Não produzir relatório nem pausar.

### `alvo=plano` (usado em `/planeia-issue`, depois de `escreve-plan`)

1. Ler o Plano (`docs/plans/YYYY-MM-DD-<slug>.md`) e extrair os nomes de ficheiros/classes/métodos
   **previstos** em cada tarefa.
2. Classificar cada nome pelo tipo (sufixo/prefixo) e carregar os specs correspondentes da tabela.
3. Confrontar os nomes previstos com as regras normativas desses specs (nomenclatura, prefixo
   `Contrato<Nome>`, etc.) — sinalizar nomes já previstos incorrectamente no próprio Plano, antes de a
   tarefa ser escrita.
4. Se o Plano prevê Actions novas para uma Feature: contar, por categoria de propósito de negócio
   (`02-shared/estrutura-subpastas-features.md`), quantas Actions dessa Feature (existentes + previstas
   no Plano) partilham a mesma categoria. Se atingir o limiar de 3, sinalizar que devem nascer já na
   subpasta semântica correcta — e antes de nomear a subpasta, correr
   `find app/Features -maxdepth 2 -type d` para reutilizar um nome já usado noutra Feature (dicionário de
   equivalência), em vez de propor um sinónimo novo.
5. Sem correcção automática do Plano — reportar ao utilizador e ajustar o Plano só se confirmado.

### `alvo=codigo` (usado em `/implementa-plano`, por tarefa, antes do checkpoint)

1. Listar os ficheiros alterados nesta tarefa (`git status --porcelain` / `git diff --name-only`).
2. Classificar cada ficheiro pelo tipo e carregar (`Read`) os specs correspondentes da tabela — se já
   foram lidos no passo `alvo=tarefa-planeada` desta mesma tarefa, não é necessário reler.
3. Reler os ficheiros alterados **linha a linha** (não é grep mecânico) contra as regras normativas
   ("obrigatório"/"sempre"/"nunca") de cada spec carregado, aplicáveis ao tipo do ficheiro.
   Aplica-se também a identificadores **pré-existentes** no ficheiro tocado (regra do escuteiro) —
   ex.: `$dados`→`$dadosProcessamento`, `$executor`→`$executorTransicao` — mesmo que não tenham sido
   escritos nesta tarefa. Âmbito estritamente local ao ficheiro editado: não propagar a outros
   ficheiros da mesma Feature só por consistência — isso é refactor dedicado, issue própria.
4. Se a tarefa criou uma Action nova: confirmar que a pasta onde nasceu respeita
   `02-shared/estrutura-subpastas-features.md` — categoria correcta, limiar de 3 respeitado (nem
   subpasta prematura com <3, nem Action a mais deixada na raiz quando a Feature já atingiu o limiar
   nessa categoria), e nome de subpasta consistente com o já usado noutras Features.
5. Se a tarefa **removeu ou migrou** uma Action de uma subpasta semântica existente:
   - Se a subpasta ficou **vazia** → remover a pasta sem pedir autorização (limpeza de estrutura
     morta).
   - Se a subpasta ficou com **1-2 Actions** → perguntar ao utilizador se quer dissolver e mover os
     ficheiros restantes para a raiz da Feature; se recusar, não perguntar de novo sobre o mesmo
     estado nesta tarefa.
   Em ambos os casos, se houver movimentação de ficheiros, procurar e actualizar referências a
   `docs/system_spec/` ao caminho antigo (ver `02-shared/estrutura-subpastas-features.md`).
6. Se limpo → `✅ Triagem semântica limpa`, segue sem pausar.
7. Se houver violações → corrigir directamente (tratamento igual a lint/Rector — correcção normal de
   qualidade, não é um FAIL bloqueante tipo `checkpoint:scan`) e listar o que foi corrigido no
   checkpoint da tarefa. Se a correcção implicar mover o ficheiro de pasta, seguir o fluxo de
   namespace/imports/`docs/system_spec` de `02-shared/estrutura-subpastas-features.md`.
8. Em qualquer dos casos, expor no checkpoint da tarefa a linha `Specs lidos nesta tarefa: <lista>`
   com os ficheiros de `docs/system_spec/` efectivamente lidos — um salto de triagem (spec do tipo
   de ficheiro não lido) fica visível na hora.

---

## Regras

- Fonte da verdade é sempre o conteúdo actual do `.md` de spec — nunca assumir a regra de memória/treino.
- Afirmar factos do repo (convenções, setup de testes, esquema) só depois de ler a fonte em
  `docs/system_spec/`; não inferir convenções apenas de ficheiros-irmãos. Perguntar só em ambiguidade
  genuína — não "perguntar sempre".
- Carregamento condicional: só ler os specs dos tipos de ficheiro efectivamente presentes na tarefa/Plano.
- Nunca substitui a leitura humana no checkpoint — é um passo adicional, não um atalho.
- `alvo=tarefa-planeada` e `alvo=plano` nunca corrigem automaticamente — só `alvo=codigo` corrige.

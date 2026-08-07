# System Spec — Config: OpenAPI (Scramble)

## `config/scramble.php` — gerador do contrato OpenAPI

Publicado do pacote `dedoc/scramble`, sem alterações estruturais ao ficheiro. Chaves relevantes:

- `api_path` → `'api'` — só as rotas sob `/api` são analisadas.
- `info.description` — texto exibido caso a UI nativa do pacote seja usada (não é — ver abaixo).
- `ui` — título/tema da UI nativa (`/docs/api`), **desligada** em `ScrambleServiceProvider`
  (`Scramble::ignoreDefaultRoutes()`): o projecto serve a sua própria UI a partir do
  `openapi.yaml` commitado (`routes/web.php`), não do documento gerado em runtime pelo pacote.

O resto da configuração do gerador (extensões, `security_strategy`, transformers) é feito em código
no `ScrambleServiceProvider`, não neste ficheiro — ver `04-infra/contrato-openapi.md`.

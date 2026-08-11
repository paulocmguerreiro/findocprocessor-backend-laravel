# System Spec — Config: Pipeline de extração (`config/extracao.php`, `config/prism.php`)

> Parâmetros do pipeline de extração PdfParser → OCR → LLM local → LLM cloud.

`config/extracao.php` — parâmetros do pipeline; `local`/`cloud` agrupam
`provider`/`modelo`/`url`[/`key`, só cloud]/`activa` por camada (`activa` derivada da presença das
env vars `LLM_*` dessa camada, sem flag dedicado; config incompleta ⇒ camada inactiva, fail-safe).
Chaves expostas aqui — em vez de `env()` directo em `ClienteExtracaoIAPrism` — para que o cliente
nunca chame `env()` fora de ficheiro de config:

```php
'threshold_caracteres' => 50,
'ttl_lease' => (int) env('EXTRACAO_TTL_LEASE', 300), // segundos; cast — env() devolve string, config()->integer() exige int
'max_tentativas' => 3,
'timeout_segundos' => (int) env('LLM_TIMEOUT_SEGUNDOS', 120), // timeout HTTP do LLM (ClienteExtracaoIAPrism->withClientOptions)
'local' => [
    'provider' => env('LLM_LOCAL_PROVIDER', 'ollama'),
    'modelo' => env('LLM_LOCAL_MODEL'),
    'url' => env('LLM_LOCAL_URL', 'http://localhost:11434'),
    'activa' => filled(env('LLM_LOCAL_URL')) && filled(env('LLM_LOCAL_MODEL')),
],
'cloud' => [
    'provider' => env('LLM_CLOUD_PROVIDER', 'anthropic'),
    'modelo' => env('LLM_CLOUD_MODEL'),
    'url' => env('LLM_CLOUD_URL'),
    'key' => env('LLM_CLOUD_KEY', ''),
    'activa' => filled(env('LLM_CLOUD_URL')) && filled(env('LLM_CLOUD_MODEL')) && filled(env('LLM_CLOUD_KEY')),
],
'ocr' => [
    'dpi' => 300,
    'linguas' => ['por', 'eng'],
],
```

`ttl_lease` — TTL do lease de reivindicação das etapas de análise, consumido por
`ReivindicarDocumentoEmEtapaAction`; `max_tentativas` — tecto de falhas técnicas por etapa, consumido
por `RegistarFalhaTecnicaExtracaoAction`. Ambos em `01-features/documento-extracao-automatica.md`.

`provider` é o nome de `Prism\Prism\Enums\Provider` (ex.: `ollama`, `anthropic`, `openai`,
`openrouter`) — `ClienteExtracaoIAPrism` resolve com `Provider::from($config['provider'])` e passa
`url`/`api_key` como override a `Prism::structured()->using()`. Trocar de provider/modelo é só
`.env`, sem alterações de código. Ver `04-infra/extracao-ia.md` para o detalhe do cliente.

`ocr.dpi`/`ocr.linguas` — parâmetros de `ExtractorOcr` (rasterização `imagick` + reconhecimento
`thiagoalessio/tesseract_ocr`), sem env var própria (valores fixos, não esperados como
configuráveis por ambiente). Ver `04-infra/extracao-texto.md` para o contrato dos extractores de
texto.

`config/prism.php` (publicado via `vendor:publish --tag=prism-config`) — providers do Prism
usam as suas env vars nativas (`OPENAI_URL`/`OPENAI_API_KEY`, `OLLAMA_URL`, `ANTHROPIC_API_KEY`,
...), **não** acopladas a `LLM_LOCAL_*`/`LLM_CLOUD_*` — `ClienteExtracaoIAPrism` já passa
`url`/`api_key` como override por chamada a partir de `config('extracao.local'|'cloud')`.

> **`config:cache` congela as flags no build.** `local.activa`/`cloud.activa` derivam de
> `filled(env(...))` em tempo de load do ficheiro de config — com `config:cache` activo, o valor
> fica fixo até ao próximo `config:clear`. O `docker/entrypoint.sh` **não** corre
> `config:cache`/`config:clear` automaticamente; alterar qualquer var `LLM_*`
> exige `php artisan config:clear` manual (ou reiniciar o container, que não
> tem config cacheada por omissão neste projecto).

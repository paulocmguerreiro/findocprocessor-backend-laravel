# System Spec — Config: `.env`

> Actualizado automaticamente após cada Issue pela Fase 3 (documenta-issue).

## `.env` (variáveis planeadas)

```env
APP_NAME=FinDocProcessor
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=findocprocessor
DB_USERNAME=findoc
DB_PASSWORD=secret

CACHE_STORE=redis
REDIS_CLIENT=predis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_CACHE_DB=1
# REDIS_PASSWORD=secret  # obrigatório em produção

QUEUE_CONNECTION=redis

# CORS — origens permitidas para o frontend (lista separada por vírgulas).
# Validado por `verificar:producao` (sem `*`/localhost/lista vazia). Ver config/cors.php.
CORS_ALLOWED_ORIGINS=http://localhost:4200

# Administrador inicial (seed). Em produção, ADMIN_INITIAL_PASSWORD é obrigatória:
# sem ela o seed do admin é ignorado (não cria credencial fraca conhecida). Ver config/app.php.
ADMIN_EMAIL=admin@findocprocessor.test
ADMIN_INITIAL_PASSWORD=

# Expiração de tokens Sanctum em minutos (default 480 = 8h). Ver 01-features/auth.md.
SANCTUM_TOKEN_EXPIRATION=480

ANTHROPIC_API_KEY=
ANTHROPIC_MODEL=claude-opus-4-7

# Extração por IA — pipeline PdfParser → OCR → LLM local → LLM cloud.
# Comentar/esvaziar qualquer var de uma camada desliga essa camada (fail-safe).
# LLM_*_PROVIDER identifica o provider Prism (Prism\Prism\Enums\Provider — 'ollama',
# 'anthropic', 'openai', 'openrouter', ...); trocar de provider é só esta var.
LLM_LOCAL_PROVIDER=ollama
LLM_LOCAL_URL=
LLM_LOCAL_MODEL=
LLM_CLOUD_PROVIDER=anthropic
LLM_CLOUD_URL=
LLM_CLOUD_MODEL=
LLM_CLOUD_KEY=
# Timeout (segundos) da chamada HTTP ao LLM — o default do cliente Prism (~30s) é
# curto para modelos locais. Passado por ClienteExtracaoIAPrism via withClientOptions.
LLM_TIMEOUT_SEGUNDOS=120

# TTL (segundos) do lease de reivindicação das etapas de análise (AnaliseTexto/AnaliseOcr/
# AnaliseIaLocal/AnaliseCloud): um documento reclamado há mais tempo que isto é
# considerado abandonado (worker morto) e pode ser recuperado por outro worker/ciclo.
EXTRACAO_TTL_LEASE=300

# Pipeline — limiar (minutos) para considerar um Documento "preso" num estado
# transitório, varrido pelo ReconciliarFicheirosJob.
PIPELINE_RECONCILIACAO_LIMIAR_MINUTOS=15

# Scan de malware — ClamAV self-hosted. Vazio desliga a camada
# (fail-safe, mesmo padrão de LLM_LOCAL_*/LLM_CLOUD_*).
CLAMAV_HOST=
CLAMAV_PORT=
CLAMAV_TIMEOUT_SEGUNDOS=5
```

> **Limite e extensões de upload não são env vars.** O tecto de 50 MB (`max:51200`) e as
> extensões aceites estão codificados directamente em `ReceberUploadDocumentoRequest`
> (regra `mimetypes:`); não há `FILESYSTEM_MAX_FILE_SIZE`/`FILESYSTEM_ALLOWED_EXTENSIONS`
> nem paths (`FILESYSTEM_*_PATH`) — os discos de ciclo de vida definem-se em
> `config/filesystems.php` (ver `06-config/02-storage.md`).

_Valores definitivos pendentes de implementação._

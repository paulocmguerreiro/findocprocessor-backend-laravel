# System Spec — Config: Comando `verificar:producao`

> Checklist de prontidão para produção.

`App\Console\Commands\VerificarProducaoCommand` valida a configuração crítica de segurança e devolve **exit code 1** se alguma verificação chumbar. Destina-se a correr no deploy (entrypoint do Docker ou passo de CI) para bloquear arranques com configuração insegura.

```bash
php artisan verificar:producao
```

| Verificação                | Regra                                                            |
| --------------------------- | ------------------------------------------------------------------ |
| `APP_DEBUG` desactivado    | `config('app.debug') === false`                                  |
| `APP_ENV` é production     | `config('app.env') === 'production'`                             |
| `APP_KEY` definida         | não vazia                                                        |
| `APP_URL` usa HTTPS        | começa por `https://`                                            |
| Expiração tokens Sanctum   | `sanctum.expiration` entre 1 e 480 minutos (`null`/0 = eternos → falha) |
| CORS restrito              | sem `*`, `localhost`, `127.0.0.1` nem lista vazia                |
| Base de dados              | `database.default !== 'sqlite'`                                  |
| Redis com password         | `database.redis.default.password` string não vazia               |

Testes: `tests/Feature/Console/VerificarProducaoCommandTest.php` (cenário todo-verde + cada verificação degradada isoladamente).

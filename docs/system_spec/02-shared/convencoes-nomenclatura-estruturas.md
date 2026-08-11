# System Spec — Shared: Convenções de Nomenclatura (sufixos estruturais)

> Continuação de `02-shared/convencoes-nomenclatura.md` (língua, métodos, variáveis, enums, FKs).
> Este ficheiro cobre os sufixos obrigatórios de Interfaces, Classes abstractas e Events.

---

## Interfaces — sufixo `<Nome>Interface` sempre

Toda a interface do domínio leva o sufixo `<Nome>Interface` — sem excepção e sem depender de haver
ou não colisão de nome com a implementação concreta. Critério: consistência com os restantes sufixos
de padrão estrutural que já ficam em inglês (`Builder`, `Controller`, `Factory`, `Provider`, `Job` —
ver tabela "Fica em inglês" em `02-shared/convencoes-nomenclatura.md`); um sufixo só evita ter uma
categoria de classes (interfaces) a usar prefixo enquanto todas as outras usam sufixo.

```php
// correcto
interface ClienteIAInterface { /* ... */ }
final class ClienteExtracaoIAPrism implements ClienteIAInterface { /* ... */ }

interface AnalisadorMalwareInterface { /* ... */ }
final readonly class ClamAvAnalisadorMalware implements AnalisadorMalwareInterface { /* ... */ }

// incorrecto — sem sufixo, mesmo que a implementação já tenha nome distinto
interface ClienteIA { /* ... */ }

// incorrecto — convenção anterior (prefixo Contrato), substituída nesta revisão
interface ContratoClienteIA { /* ... */ }
```

Aplica-se a qualquer interface de domínio: Repository (`<Nome>Interface` — já documentado em
`04-infra/repositories.md`), contratos de estado partilhado (`EstadoDocumentoInterface`) e
interfaces de serviços de infra (`ClienteIAInterface`, `AnalisadorMalwareInterface`).

---

## Classes abstractas — sufixo `<Nome>Abstract` sempre

Toda a classe abstracta de domínio leva o sufixo `<Nome>Abstract` — mesmo critério e mesma
uniformidade da convenção de interfaces acima. Não se aplica a classes base cujo nome é imposto por
uma convenção de framework já verificada por ArchTest — ex: `Illuminate\Routing\Controller` (tabela
"Fica em inglês" em `02-shared/convencoes-nomenclatura.md`) e qualquer classe em
`App\Console\Commands` (incl. bases abstractas), onde o preset Laravel do Pest exige sempre o sufixo
`Command` (`expect('App\Console\Commands')->toHaveSuffix('Command')`) — acrescentar `Abstract`
violaria essa regra.

```php
// correcto — nenhuma classe abstracta de domínio existe ainda no código; convenção para quando surgir
abstract class RegraValidacaoDocumentoAbstract { /* ... */ }

// incorrecto — sem sufixo
abstract class RegraValidacaoDocumento { /* ... */ }

// correcto — isento: App\Console\Commands exige sufixo Command (ArchTest), mesmo na base abstracta
abstract class EtapaExtracaoCommand extends Command { /* ... */ }
```

---

## Events — sufixo `Event` obrigatório, nome no passado

Toda a classe de Event de domínio (`app/Events/`) leva o sufixo `Event` — sem excepção — e o nome
descreve o que **já aconteceu** (particípio passado), nunca a acção a decorrer.

```php
// correcto
final class DocumentoMarcadoErroEvent { /* ... */ }
final class DocumentoProcessadoEvent { /* ... */ }

// incorrecto — sem sufixo Event
final class DocumentoMarcadoErro { /* ... */ }

// incorrecto — presente, não passado
final class DocumentoMarcaErroEvent { /* ... */ }
```

Não confundir com state objects (`app/Shared/States/`, ver `02-shared/estados.md`), que **não** levam
o sufixo `Event` — só implementam `EstadoDocumentoInterface` e podem partilhar o mesmo nome base de
um Event (ex.: `DocumentoProcessado` como state object vs `DocumentoProcessadoEvent` como Event).

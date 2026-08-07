<?php

declare(strict_types=1);

use App\Features\Documento\RecepcaoUpload\DocumentoDuplicadoException;
use App\Shared\Exceptions\TransicaoInvalidaException;
use App\Shared\OpenApi\CatalogoEnvelopesErro;
use App\Shared\OpenApi\RespostaErroDominio;

/**
 * Alvo de leitura por reflexão — existe para o teste ler atributos reais em vez de
 * instanciar a classe do atributo à mão, o que não provaria a repetição.
 *
 * Os métodos devolvem o nome da operação para terem corpo: o Rector remove métodos
 * vazios, e com eles os atributos que este teste existe para ler.
 */
final class ControladorDeTeste
{
    #[RespostaErroDominio(DocumentoDuplicadoException::class)]
    public function comUmErro(): string
    {
        return 'comUmErro';
    }

    #[RespostaErroDominio(DocumentoDuplicadoException::class)]
    #[RespostaErroDominio(TransicaoInvalidaException::class)]
    public function comDoisErros(): string
    {
        return 'comDoisErros';
    }

    public function semErros(): string
    {
        return 'semErros';
    }
}

/** Exceção de domínio deliberadamente sem envelope no catálogo. */
final class ExcecaoSemEnvelopeException extends DomainException {}

/**
 * @return list<string>
 */
function excecoesDeclaradasEm(string $metodo): array
{
    return array_map(
        fn (ReflectionAttribute $atributo): string => $atributo->newInstance()->excecao,
        new ReflectionMethod(ControladorDeTeste::class, $metodo)->getAttributes(RespostaErroDominio::class),
    );
}

it('lê a exceção declarada no método', function (): void {
    expect(excecoesDeclaradasEm('comUmErro'))->toBe([DocumentoDuplicadoException::class]);
});

it('é repetível — um método pode declarar mais do que uma exceção', function (): void {
    expect(excecoesDeclaradasEm('comDoisErros'))
        ->toBe([DocumentoDuplicadoException::class, TransicaoInvalidaException::class]);
});

it('não devolve nada num método sem declaração', function (): void {
    expect(excecoesDeclaradasEm('semErros'))->toBeEmpty();
});

it('só é aplicável a métodos', function (): void {
    $atributo = new ReflectionClass(RespostaErroDominio::class)->getAttributes(Attribute::class)[0];

    expect($atributo->newInstance()->flags)
        ->toBe(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE);
});

it('deriva o nome do envelope a partir do nome da exceção', function (): void {
    expect(CatalogoEnvelopesErro::obterNomeEnvelopeDaExcecao(DocumentoDuplicadoException::class))
        ->toBe('ErrorDocumentoDuplicado')
        ->and(CatalogoEnvelopesErro::obterNomeEnvelopeDaExcecao(TransicaoInvalidaException::class))
        ->toBe('ErrorTransicaoInvalida');
});

it('falha alto quando a exceção declarada não tem envelope no catálogo', function (): void {
    expect(fn (): string => CatalogoEnvelopesErro::obterNomeEnvelopeDaExcecao(ExcecaoSemEnvelopeException::class))
        ->toThrow(InvalidArgumentException::class, 'não tem envelope "ErrorExcecaoSemEnvelope" no catálogo');
});

<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

/**
 * Os testes de escrita apontam sempre `--destino` a um ficheiro temporário: o
 * `openapi.yaml` da raiz é lido por outros processos durante a suite paralela e
 * não pode ser mexido aqui.
 */
function criarFicheiroContratoTemporario(): string
{
    $caminho = tempnam(sys_get_temp_dir(), 'contrato-');

    expect($caminho)->toBeString();

    return (string) $caminho;
}

it('escreve o contrato em YAML no destino indicado', function (): void {
    $destino = criarFicheiroContratoTemporario();

    try {
        $this->artisan('openapi:gerar', ['--destino' => $destino])
            ->expectsOutputToContain('Contrato escrito em')
            ->assertExitCode(0);

        $contrato = Yaml::parseFile($destino);

        expect($contrato)->toBeArray()
            ->and($contrato)->toHaveKeys(['openapi', 'info', 'paths', 'components']);
    } finally {
        @unlink($destino);
    }
});

it('gera o mesmo ficheiro byte a byte em execuções sucessivas', function (): void {
    $primeiroDestino = criarFicheiroContratoTemporario();
    $segundoDestino = criarFicheiroContratoTemporario();

    try {
        $this->artisan('openapi:gerar', ['--destino' => $primeiroDestino])->assertExitCode(0);
        $this->artisan('openapi:gerar', ['--destino' => $segundoDestino])->assertExitCode(0);

        expect(file_get_contents($segundoDestino))->toBe(file_get_contents($primeiroDestino));
    } finally {
        @unlink($primeiroDestino);
        @unlink($segundoDestino);
    }
});

it('devolve 0 no --verificar quando o ficheiro está alinhado com o código', function (): void {
    $destino = criarFicheiroContratoTemporario();

    try {
        $this->artisan('openapi:gerar', ['--destino' => $destino])->assertExitCode(0);

        $this->artisan('openapi:gerar', ['--verificar' => true, '--destino' => $destino])
            ->expectsOutputToContain('Contrato alinhado com o código.')
            ->assertExitCode(0);
    } finally {
        @unlink($destino);
    }
});

it('devolve 1 no --verificar quando o ficheiro diverge do código', function (): void {
    $destino = criarFicheiroContratoTemporario();

    try {
        file_put_contents($destino, "openapi: 3.1.0\n");

        $this->artisan('openapi:gerar', ['--verificar' => true, '--destino' => $destino])
            ->expectsOutputToContain('está desatualizado face ao código')
            ->assertExitCode(1);
    } finally {
        @unlink($destino);
    }
});

it('devolve 1 no --verificar quando o ficheiro não existe', function (): void {
    $destino = criarFicheiroContratoTemporario();
    unlink($destino);

    $this->artisan('openapi:gerar', ['--verificar' => true, '--destino' => $destino])
        ->assertExitCode(1);
});

it('usa o openapi.yaml da raiz por omissão e nunca o escreve com --verificar', function (): void {
    $contratoAntes = file_get_contents(base_path('openapi.yaml'));

    // O alinhamento em si é a porta de qualidade `composer test:openapi`; aqui só se
    // exercita o destino por omissão e se prova que `--verificar` não escreve.
    $this->artisan('openapi:gerar', ['--verificar' => true])->run();

    expect(file_get_contents(base_path('openapi.yaml')))->toBe($contratoAntes);
});

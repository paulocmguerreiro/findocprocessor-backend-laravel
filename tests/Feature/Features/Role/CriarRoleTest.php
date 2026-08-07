<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\Fluent\AssertableJson;
use Spatie\Activitylog\Models\Activity;

pest()->use(RefreshDatabase::class);

// Os seeds de roles deixam actividade persistente fora da transação do teste.
beforeEach(fn () => Activity::query()->delete());

describe('autenticado como admin', function (): void {
    beforeEach(function (): void {
        criarEAutenticarAdmin();
        // O User passou a registar actividade; limpar o evento 'created' do
        // admin isola a contagem à actividade gerada pelo próprio pedido.
        Activity::query()->delete();
    });

    it('cria role e devolve 201 com o recurso', function (): void {
        $this->postJson('/api/roles', [
            'nome' => 'editor',
            'permissoes' => ['entidades.ver'],
        ])
            ->assertCreated()
            ->assertJson(fn (AssertableJson $json): AssertableJson => $json
                ->has('data', fn (AssertableJson $data): AssertableJson => $data
                    ->whereType('id', 'integer')
                    ->where('nome', 'editor')
                    ->has('permissoes')
                )
            );

        $this->assertDatabaseHas('roles', ['name' => 'editor']);

        expect(Activity::count())->toBe(1)
            ->and(Activity::query()->firstOrFail()->event)->toBe('created');
    });

    it('devolve 422 quando nome já existe', function (): void {
        $this->postJson('/api/roles', [
            'nome' => 'admin',
            'permissoes' => [],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['nome']);
    });

    it('devolve 422 quando permissão não existe', function (): void {
        $this->postJson('/api/roles', [
            'nome' => 'editor',
            'permissoes' => ['permissao.inexistente'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['permissoes.0']);
    });

    /**
     * RN-03: o `Rule::enum` fecha o catálogo e é o que nomeia o enum no contrato; o
     * `Rule::exists` apanha uma base de dados por migrar. Uma permissão fora do
     * catálogo é rejeitada com a mensagem PT, não com o texto por omissão do Laravel.
     */
    it('rejeita uma permissão fora do catálogo com a mensagem em português', function (): void {
        // A chave de erro é `permissoes.0` e contém um ponto — a notação de `assertJsonPath`
        // não a alcança, pelo que se lê o corpo descodificado.
        $resposta = $this->postJson('/api/roles', [
            'nome' => 'editor',
            'permissoes' => ['inventada.ver'],
        ])->assertUnprocessable();

        expect($resposta->json('errors'))
            ->toBe(['permissoes.0' => ['Uma ou mais permissões indicadas não existem.']]);
    });

    it('devolve 422 quando nome está em falta', function (): void {
        $this->postJson('/api/roles', [
            'permissoes' => ['entidades.ver'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['nome']);
    });
});

it('utilizador sem roles.criar recebe 403', function (): void {
    criarEAutenticarUtilizador();
    Activity::query()->delete();

    $this->postJson('/api/roles', ['nome' => 'editor', 'permissoes' => []])
        ->assertForbidden();

    expect(Activity::count())->toBe(0);
});

it('guest sem token recebe 401', function (): void {
    $this->postJson('/api/roles', ['nome' => 'editor', 'permissoes' => []])
        ->assertUnauthorized();
});

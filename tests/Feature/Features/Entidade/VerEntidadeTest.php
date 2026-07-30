<?php

declare(strict_types=1);

use App\Models\Entidade;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

pest()->use(RefreshDatabase::class);

describe('autenticado', function (): void {
    beforeEach(fn (): User => criarEAutenticarAdmin());

    it('devolve entidade existente com estrutura correcta', function (): void {
        $entidade = Entidade::factory()->cliente()->create();

        $this->getJson("/api/entidades/{$entidade->id}")
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['id', 'nome', 'nif', 'e_cliente', 'e_fornecedor', 'e_empresa_aplicacao'],
            ])
            ->assertJsonPath('data.id', $entidade->id)
            ->assertJsonPath('data.nome', $entidade->nome);
    });

    it('devolve 404 quando UUID não existe', function (): void {
        $this->getJson('/api/entidades/00000000-0000-0000-0000-000000000000')
            ->assertNotFound();
    });
});

it('utilizador com permissão de leitura devolve 200', function (): void {
    $entidade = Entidade::factory()->create();
    criarEAutenticarUtilizador();

    $this->getJson("/api/entidades/{$entidade->id}")
        ->assertOk();
});

it('utilizador sem permissão de leitura recebe 403', function (): void {
    $entidade = Entidade::factory()->create();
    criarEAutenticarSemRole();

    $this->getJson("/api/entidades/{$entidade->id}")
        ->assertForbidden();
});

it('guest sem token recebe 401', function (): void {
    $entidade = Entidade::factory()->create();

    $this->getJson("/api/entidades/{$entidade->id}")
        ->assertUnauthorized();
});

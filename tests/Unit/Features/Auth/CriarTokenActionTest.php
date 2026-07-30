<?php

declare(strict_types=1);

use App\Features\Auth\CriarToken\CriarTokenAction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

pest()->use(RefreshDatabase::class);

it('cria token com nome e ability api e devolve string', function (): void {
    $utilizador = User::factory()->create();

    $token = app(CriarTokenAction::class)->handle($utilizador, 'token-integracao');

    expect($token)->toBeString()->not->toBeEmpty()
        ->and($utilizador->tokens()->count())->toBe(1)
        ->and($utilizador->tokens()->first()->name)->toBe('token-integracao')
        ->and($utilizador->tokens()->first()->abilities)->toBe(['api']);
});

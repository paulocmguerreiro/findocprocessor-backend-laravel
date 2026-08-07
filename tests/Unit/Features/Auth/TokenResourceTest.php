<?php

declare(strict_types=1);

use App\Features\Auth\TokenResource;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\Request;

it('devolve o token na chave token', function (): void {
    $recurso = new TokenResource('7|abcdef123456');

    expect($recurso->toArray(Request::create('/')))->toBe(['token' => '7|abcdef123456']);
});

it('produz na rede o mesmo corpo que o array literal que o Controller devolvia', function (): void {
    $resposta = ApiResponse::devolverSucesso(new TokenResource('7|abcdef123456'));

    expect($resposta->getData(true))->toBe(['data' => ['token' => '7|abcdef123456']]);
});

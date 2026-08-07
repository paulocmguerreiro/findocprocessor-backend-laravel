<?php

declare(strict_types=1);

namespace App\Features\CategoriaDocumento;

use App\Features\CategoriaDocumento\Actualizar\ActualizarCategoriaAction;
use App\Features\CategoriaDocumento\Actualizar\ActualizarCategoriaDto;
use App\Features\CategoriaDocumento\Actualizar\ActualizarCategoriaRequest;
use App\Features\CategoriaDocumento\Criar\CriarCategoriaAction;
use App\Features\CategoriaDocumento\Criar\CriarCategoriaDto;
use App\Features\CategoriaDocumento\Criar\CriarCategoriaRequest;
use App\Features\CategoriaDocumento\Eliminar\EliminarCategoriaAction;
use App\Features\CategoriaDocumento\Eliminar\EliminarCategoriaRequest;
use App\Features\CategoriaDocumento\Listar\CampoOrdenacaoCategorias;
use App\Features\CategoriaDocumento\Listar\ListarCategoriasAction;
use App\Features\CategoriaDocumento\Listar\ListarCategoriasRequest;
use App\Features\CategoriaDocumento\Restaurar\RestaurarCategoriaAction;
use App\Features\CategoriaDocumento\Restaurar\RestaurarCategoriaRequest;
use App\Features\CategoriaDocumento\Ver\VerCategoriaAction;
use App\Features\CategoriaDocumento\Ver\VerCategoriaRequest;
use App\Http\Controllers\Controller;
use App\Models\CategoriaDocumento;
use App\Shared\Enums\DirecaoOrdenacao;
use App\Shared\Enums\FiltroEstadoRegisto;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

final class CategoriaDocumentoController extends Controller
{
    /**
     * Lista as categorias de documento, com paginação por cursor.
     */
    public function index(ListarCategoriasRequest $pedido, ListarCategoriasAction $accao): JsonResponse
    {
        /** @var array{per_page?: string, sort?: string, direction?: string, estado?: string} $parametrosValidados */
        $parametrosValidados = $pedido->validated();

        $porPagina = isset($parametrosValidados['per_page']) ? (int) $parametrosValidados['per_page'] : 15;
        $campoOrdenacao = CampoOrdenacaoCategorias::from($parametrosValidados['sort'] ?? CampoOrdenacaoCategorias::Nome->value);
        $direcaoOrdenacao = DirecaoOrdenacao::from($parametrosValidados['direction'] ?? DirecaoOrdenacao::Asc->value);
        $filtroEstado = FiltroEstadoRegisto::from($parametrosValidados['estado'] ?? FiltroEstadoRegisto::SomenteAtivos->value);

        $categorias = $accao->handle($porPagina, $campoOrdenacao, $direcaoOrdenacao, $filtroEstado);

        return ApiResponse::devolverPaginado(
            CategoriaDocumentoResource::collection($categorias),
        );
    }

    /**
     * Cria uma categoria de documento.
     */
    public function store(CriarCategoriaRequest $pedido, CriarCategoriaAction $accao): JsonResponse
    {
        $categoria = $accao->handle(CriarCategoriaDto::fromRequest($pedido));

        return ApiResponse::devolverCriado(new CategoriaDocumentoResource($categoria));
    }

    /**
     * Devolve uma categoria de documento.
     */
    public function show(VerCategoriaRequest $pedido, CategoriaDocumento $categorias_documento, VerCategoriaAction $accao): JsonResponse
    {
        return ApiResponse::devolverSucesso(
            new CategoriaDocumentoResource($accao->handle($categorias_documento)),
        );
    }

    /**
     * Atualiza uma categoria de documento.
     */
    public function update(ActualizarCategoriaRequest $pedido, CategoriaDocumento $categorias_documento, ActualizarCategoriaAction $accao): JsonResponse
    {
        $categoria = $accao->handle($categorias_documento, ActualizarCategoriaDto::fromRequest($pedido));

        return ApiResponse::devolverSucesso(new CategoriaDocumentoResource($categoria));
    }

    /**
     * Elimina uma categoria de documento (eliminação reversível).
     */
    public function destroy(EliminarCategoriaRequest $pedido, CategoriaDocumento $categorias_documento, EliminarCategoriaAction $accao): JsonResponse
    {
        $accao->handle($categorias_documento);

        return ApiResponse::devolverVazio();
    }

    /**
     * Restaura uma categoria de documento eliminada.
     */
    public function restaurar(RestaurarCategoriaRequest $pedido, CategoriaDocumento $categorias_documento, RestaurarCategoriaAction $accao): JsonResponse
    {
        $categoria = $accao->handle($categorias_documento);

        return ApiResponse::devolverSucesso(new CategoriaDocumentoResource($categoria));
    }
}

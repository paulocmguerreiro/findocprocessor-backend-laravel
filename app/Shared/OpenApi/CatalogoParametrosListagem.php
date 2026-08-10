<?php

declare(strict_types=1);

namespace App\Shared\OpenApi;

/**
 * Nomes públicos dos query params de listagem reutilizados entre operações.
 *
 * Só constam aqui os parâmetros que fazem sentido partilhar. O `sort` fica de fora
 * por desenho — tem um enum próprio por recurso, e unificá-lo perdia a verificação
 * de exaustividade no frontend. Os parâmetros de uma só operação também: nomear o
 * que não se reutiliza é indireção sem dedução nenhuma.
 *
 * Estar aqui é condição necessária, não suficiente: o
 * {@see NormalizadorParametrosListagem} só promove a forma que se repita, tal e
 * qual, em duas ou mais operações.
 */
final class CatalogoParametrosListagem
{
    /**
     * Nome do query param → nome em `components.parameters`.
     *
     * @var array<string, string>
     */
    private const array PARAMETROS = [
        'per_page' => 'ParametroPorPagina',
        'direction' => 'ParametroDirecao',
        'cursor' => 'ParametroCursor',
        'estado' => 'ParametroEstadoRegisto',
    ];

    public static function nomearParametro(string $nomeQueryParam): ?string
    {
        return self::PARAMETROS[$nomeQueryParam] ?? null;
    }
}

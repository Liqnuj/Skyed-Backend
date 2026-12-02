<?php

namespace App\Services\Reportes\Definiciones\Deportivo\Cruces;

use App\Models\EventoDeportivo;
use App\Services\Reportes\Reporte;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Base de los reportes personalizados del Deportivo: los que juntan
 * información de varias tablas (evento, inscripción, pago, kit, resultado…).
 *
 * Reglas comunes (iguales en todos para que las cifras coincidan entre reportes):
 *  - Inscripción "vigente" = pendiente o confirmada (las canceladas no ocupan cupo).
 *  - Dinero recaudado = solo pagos con estado "confirmado".
 *  - El periodo (fecha inicial/final) se mide por la FECHA DEL EVENTO.
 */
abstract class CruceDeportivo extends Reporte
{
    /** Estados de inscripción que cuentan como participante real. */
    protected const VIGENTE = "('pendiente', 'confirmada')";

    public function modulo(): string
    {
        return 'Skyed Deportivo';
    }

    public function tema(): string
    {
        return 'deportivo';
    }

    protected function filtrosPeriodo(): array
    {
        return $this->filtrosFecha('Fecha del evento');
    }

    /** Constructor de consultas SQL "crudas" sobre la misma conexión de los modelos. */
    protected function tabla(string $tabla): QueryBuilder
    {
        return (new EventoDeportivo)->getConnection()->table($tabla);
    }

    /** Aplica el rango de fechas del evento a una consulta que ya tiene la tabla del evento. */
    protected function periodoSql(QueryBuilder $q, string $columnaFecha, array $filtros): QueryBuilder
    {
        if (!empty($filtros['fecha_desde'])) {
            $q->whereDate($columnaFecha, '>=', $filtros['fecha_desde']);
        }
        if (!empty($filtros['fecha_hasta'])) {
            $q->whereDate($columnaFecha, '<=', $filtros['fecha_hasta']);
        }

        return $q;
    }

    protected function porcentaje(float|int $parte, float|int $total): string
    {
        return $total > 0 ? number_format($parte / $total * 100, 0, ',', '.') . ' %' : '—';
    }

    /** "1.º" para una posición (o "—"). */
    protected function posicion(?int $posicion): string
    {
        return $posicion ? $posicion . '.º' : '—';
    }
}

<?php

namespace App\Services\Reportes\Definiciones\Social\Cruces;

use App\Models\Reserva;
use App\Services\Reportes\Reporte;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Base de los reportes "personalizados" de Skyed Social: cada uno junta
 * información de varias tablas (reservas, gestión, ambientes, servicios,
 * clientes, PQRS, testimonios…) para responder una pregunta del negocio.
 *
 * Regla de dinero: los ingresos solo cuentan reservas confirmadas o
 * completadas (igual que el KPI "Ingresos confirmados" del panel).
 */
abstract class CruceSocial extends Reporte
{
    public function modulo(): string { return 'Skyed Social'; }
    public function tema(): string { return 'social'; }

    /** Estados de reserva que cuentan como ingreso. */
    protected const INGRESO = "('confirmada', 'completada')";

    /**
     * Fecha real del evento de una reserva: la confirmada, si no la propuesta
     * y si no la que pidió el cliente (la misma regla de la reserva en el panel).
     */
    protected function fechaEfectiva(string $reserva = 'r', string $gestion = 'g'): string
    {
        return "DATE(COALESCE($gestion.fecha_confirmada, $gestion.fecha_propuesta, $reserva.fecha_evento_rese))";
    }

    /** Filtros de período, compartidos por todos los reportes (sobre la fecha real del evento). */
    protected function filtrosPeriodo(): array
    {
        return $this->filtrosFecha('Fecha del evento');
    }

    /**
     * reserva (r) + su gestión (g) con el período ya aplicado, para agrupar
     * y unir como subconsulta. Solo trae columnas agregadas, no registros.
     */
    protected function reservasDelPeriodo(array $filtros): QueryBuilder
    {
        $q = (new Reserva())->getConnection()->table('reserva as r')
            ->leftJoin('reserva_gestion as g', 'g.id_rese', '=', 'r.id_rese');

        if (!empty($filtros['fecha_desde'])) {
            $q->whereRaw($this->fechaEfectiva() . ' >= ?', [$filtros['fecha_desde']]);
        }
        if (!empty($filtros['fecha_hasta'])) {
            $q->whereRaw($this->fechaEfectiva() . ' <= ?', [$filtros['fecha_hasta']]);
        }

        return $q;
    }

    /** "12,5 %" o "—" cuando no hay base para calcular. */
    protected function porcentaje(float|int $parte, float|int $total): string
    {
        if ($total <= 0) {
            return '—';
        }

        return number_format($parte / $total * 100, 1, ',', '.') . ' %';
    }

    /** Número con un decimal ("42,5"), o "—" si no hay dato. */
    protected function promedio(mixed $valor): string
    {
        return $valor === null ? '—' : number_format((float) $valor, 1, ',', '.');
    }
}
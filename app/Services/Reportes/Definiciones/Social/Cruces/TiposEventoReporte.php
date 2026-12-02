<?php

namespace App\Services\Reportes\Definiciones\Social\Cruces;

use App\Models\TipoEvento;
use App\Services\Reportes\Columna;
use App\Services\Reportes\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Rendimiento por tipo de evento (bodas, cumpleaños, corporativos…): cuántas
 * reservas llegan, cuántas se cancelan, tamaño medio y dinero que dejan.
 * Une tipo de evento + reservas + gestión.
 */
class TiposEventoReporte extends CruceSocial
{
    public function clave(): string { return 'tipos-evento'; }
    public function titulo(): string { return 'Rendimiento por tipo de evento'; }

    public function columnas(): array
    {
        return [
            new Columna('tipo', 'Tipo de evento', Columna::TEXTO, 18),
            new Columna('reservas', 'Reservas', Columna::ENTERO, 8),
            new Columna('confirmadas', 'Confirmadas', Columna::ENTERO, 10),
            new Columna('finalizadas', 'Finalizadas', Columna::ENTERO, 10),
            new Columna('canceladas', 'Canceladas', Columna::ENTERO, 10),
            new Columna('cancelacion', '% cancelación', Columna::TEXTO, 10),
            new Columna('invitados', 'Invitados (promedio)', Columna::TEXTO, 10),
            new Columna('presupuesto', 'Presupuesto (promedio)', Columna::MONEDA, 13),
            new Columna('ingresos', 'Ingresos', Columna::MONEDA, 13),
            new Columna('ticket', 'Ingreso por reserva', Columna::MONEDA, 13),
        ];
    }

    protected function filtros(): array
    {
        return $this->filtrosPeriodo();
    }

    protected function permiteBusqueda(): bool
    {
        return false;
    }

    protected function consulta(array $filtros): Builder
    {
        $r = $this->reservasDelPeriodo($filtros)
            ->groupBy('r.id_tipo_eves')
            ->selectRaw('r.id_tipo_eves AS rt_id')
            ->selectRaw('COUNT(*) AS n_reservas')
            ->selectRaw("SUM(CASE WHEN r.estado_rese = 'confirmada' THEN 1 ELSE 0 END) AS n_confirmadas")
            ->selectRaw("SUM(CASE WHEN r.estado_rese = 'completada' THEN 1 ELSE 0 END) AS n_finalizadas")
            ->selectRaw("SUM(CASE WHEN r.estado_rese = 'cancelada' THEN 1 ELSE 0 END) AS n_canceladas")
            ->selectRaw("AVG(CASE WHEN r.estado_rese <> 'cancelada' THEN COALESCE(g.asistentes_final, r.invitados_rese) END) AS n_invitados")
            ->selectRaw("AVG(CASE WHEN r.estado_rese <> 'cancelada' THEN r.presupuesto_rese END) AS n_presupuesto")
            ->selectRaw('COALESCE(SUM(CASE WHEN r.estado_rese IN ' . self::INGRESO . ' THEN r.total_rese ELSE 0 END), 0) AS n_ingresos');

        return TipoEvento::query()->social()
            ->select('tipo_evento.*', 'x.n_reservas', 'x.n_confirmadas', 'x.n_finalizadas', 'x.n_canceladas',
                'x.n_invitados', 'x.n_presupuesto', 'x.n_ingresos')
            ->leftJoinSub($r, 'x', 'x.rt_id', '=', 'tipo_evento.id_tipo_eves')
            ->orderByDesc('x.n_ingresos')
            ->orderBy('tipo_evento.id_tipo_eves');
    }

    protected function fila(Model $t, array $filtros): ?array
    {
        $reservas = (int) $t->n_reservas;
        $pagadas = (int) $t->n_confirmadas + (int) $t->n_finalizadas;

        return [
            'tipo' => $t->nombre_tipo_eves,
            'reservas' => $reservas,
            'confirmadas' => (int) $t->n_confirmadas,
            'finalizadas' => (int) $t->n_finalizadas,
            'canceladas' => (int) $t->n_canceladas,
            'cancelacion' => $this->porcentaje((int) $t->n_canceladas, $reservas),
            'invitados' => $this->promedio($t->n_invitados),
            'presupuesto' => $t->n_presupuesto === null ? null : (float) $t->n_presupuesto,
            'ingresos' => (float) $t->n_ingresos,
            'ticket' => $pagadas > 0 ? (float) $t->n_ingresos / $pagadas : null,
        ];
    }

    public function resumen(array $filtros): array
    {
        $base = $this->reservasDelPeriodo($filtros);

        return [
            'Reservas' => (string) (clone $base)->count(),
            'Ingresos' => Formato::moneda((clone $base)->whereIn('r.estado_rese', ['confirmada', 'completada'])->sum('r.total_rese')),
        ];
    }
}
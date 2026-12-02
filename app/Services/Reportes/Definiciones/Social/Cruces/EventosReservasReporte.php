<?php

namespace App\Services\Reportes\Definiciones\Social\Cruces;

use App\Models\EventoRealizado;
use App\Services\Reportes\Columna;
use App\Services\Reportes\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Eventos con sus reservas: cada evento del catálogo social, su tipo,
 * ambiente y cuántas reservas, invitados e ingresos tiene asociados.
 * Une evento + tipo de evento + ambiente + reservas.
 */
class EventosReservasReporte extends CruceSocial
{
    public function clave(): string { return 'eventos-reservas'; }
    public function titulo(): string { return 'Eventos con sus reservas'; }

    public function columnas(): array
    {
        return [
            new Columna('id', 'ID', Columna::ENTERO, 5),
            new Columna('evento', 'Evento', Columna::TEXTO, 22),
            new Columna('tipo', 'Tipo de evento', Columna::TEXTO, 13),
            new Columna('ambiente', 'Ambiente', Columna::TEXTO, 15),
            new Columna('fecha', 'Fecha', Columna::FECHA, 10),
            new Columna('estado', 'Estado', Columna::TEXTO, 9),
            new Columna('reservas', 'Reservas', Columna::ENTERO, 8),
            new Columna('confirmadas', 'Confirmadas y finalizadas', Columna::ENTERO, 11),
            new Columna('invitados', 'Invitados', Columna::ENTERO, 9),
            new Columna('ingresos', 'Ingresos', Columna::MONEDA, 13),
        ];
    }

    protected function filtros(): array
    {
        return [
            'estado' => [
                'etiqueta' => 'Estado',
                'regla' => ['nullable', 'in:activo,inactivo'],
                'valores' => ['activo' => 'Activo', 'inactivo' => 'Inactivo'],
            ],
            'con_reservas' => [
                'etiqueta' => 'Solo eventos con reservas',
                'regla' => ['nullable', 'boolean'],
                'tipo' => 'bool',
            ],
        ] + $this->filtrosFecha('Fecha del evento');
    }

    protected function consulta(array $filtros): Builder
    {
        $r = (new EventoRealizado())->getConnection()->table('reserva as r')
            ->leftJoin('reserva_gestion as g', 'g.id_rese', '=', 'r.id_rese')
            ->whereNotNull('r.id_er')
            ->groupBy('r.id_er')
            ->selectRaw('r.id_er AS re_id_er')
            ->selectRaw('COUNT(*) AS n_reservas')
            ->selectRaw('SUM(CASE WHEN r.estado_rese IN ' . self::INGRESO . ' THEN 1 ELSE 0 END) AS n_confirmadas')
            ->selectRaw("SUM(CASE WHEN r.estado_rese <> 'cancelada' THEN COALESCE(g.asistentes_final, r.invitados_rese, 0) ELSE 0 END) AS n_invitados")
            ->selectRaw('COALESCE(SUM(CASE WHEN r.estado_rese IN ' . self::INGRESO . ' THEN r.total_rese ELSE 0 END), 0) AS n_ingresos');

        $q = EventoRealizado::query()
            ->select('evento_realizado.*', 'x.n_reservas', 'x.n_confirmadas', 'x.n_invitados', 'x.n_ingresos')
            ->leftJoinSub($r, 'x', 'x.re_id_er', '=', 'evento_realizado.id_er')
            ->with(['tipoEvento', 'ambiente'])
            ->orderByDesc('x.n_ingresos')
            ->orderBy('evento_realizado.id_er');

        $this->buscar($q, $filtros['q'] ?? null, fn (Builder $b) => [
            $this->unir($b, [$this->col($b, 'nombre_er'), $this->col($b, 'descripcion_er'), $this->col($b, 'estado_er')]),
        ]);

        if (!empty($filtros['estado'])) {
            $q->where('estado_er', $filtros['estado']);
        }
        if (!empty($filtros['con_reservas'])) {
            $q->where('x.n_reservas', '>', 0);
        }

        $this->entreFechas($q, 'fecha_er', $filtros);

        return $q;
    }

    protected function fila(Model $e, array $filtros): ?array
    {
        return [
            'id' => $e->id_er,
            'evento' => $e->nombre_er,
            'tipo' => $e->tipoEvento?->nombre_tipo_eves,
            'ambiente' => $e->ambiente?->nombre_a,
            'fecha' => $e->fecha_er,
            'estado' => Formato::humano($e->estado_er),
            'reservas' => (int) $e->n_reservas,
            'confirmadas' => (int) $e->n_confirmadas,
            'invitados' => (int) $e->n_invitados,
            'ingresos' => (float) $e->n_ingresos,
        ];
    }

    public function resumen(array $filtros): array
    {
        $con = $this->consulta($filtros)->reorder()->where('x.n_reservas', '>', 0);

        return [
            'Eventos con reservas' => (string) $con->count(),
            'Ingresos' => Formato::moneda((clone $con)->sum('x.n_ingresos')),
        ];
    }
}
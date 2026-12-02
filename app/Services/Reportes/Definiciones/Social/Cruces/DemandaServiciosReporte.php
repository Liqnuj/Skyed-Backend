<?php

namespace App\Services\Reportes\Definiciones\Social\Cruces;

use App\Models\Servicio;
use App\Services\Reportes\Columna;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Demanda de servicios: cuántas reservas piden cada servicio, cuántas
 * unidades, en qué estado están y en cuántos ambientes se ofrece.
 * Une servicio + servicios de la reserva + reservas + ambientes.
 * No cuenta reservas canceladas.
 */
class DemandaServiciosReporte extends CruceSocial
{
    public function clave(): string { return 'demanda-servicios'; }
    public function titulo(): string { return 'Demanda de servicios'; }

    public function columnas(): array
    {
        return [
            new Columna('id', 'ID', Columna::ENTERO, 5),
            new Columna('servicio', 'Servicio', Columna::TEXTO, 20),
            new Columna('descripcion', 'Descripción', Columna::TEXTO, 26, enPdf: false),
            new Columna('reservas', 'Reservas que lo piden', Columna::ENTERO, 11),
            new Columna('unidades', 'Unidades', Columna::ENTERO, 9),
            new Columna('confirmados', 'Confirmados', Columna::ENTERO, 10),
            new Columna('pendientes', 'Por confirmar', Columna::ENTERO, 10),
            new Columna('no_disponibles', 'No disponibles', Columna::ENTERO, 10),
            new Columna('cliente', 'Pedidos por clientes', Columna::ENTERO, 10),
            new Columna('equipo', 'Agregados por el equipo', Columna::ENTERO, 10),
            new Columna('ambientes', 'Ambientes que lo ofrecen', Columna::ENTERO, 10),
        ];
    }

    protected function filtros(): array
    {
        return [
            'solo_pedidos' => [
                'etiqueta' => 'Solo servicios pedidos',
                'regla' => ['nullable', 'boolean'],
                'tipo' => 'bool',
            ],
        ] + $this->filtrosPeriodo();
    }

    protected function consulta(array $filtros): Builder
    {
        $demanda = $this->reservasDelPeriodo($filtros)
            ->join('reserva_servicio as rs', 'rs.id_rese', '=', 'r.id_rese')
            ->where('r.estado_rese', '<>', 'cancelada')
            ->whereNotNull('rs.id_s')
            ->groupBy('rs.id_s')
            ->selectRaw('rs.id_s AS dem_id_s')
            ->selectRaw('COUNT(DISTINCT r.id_rese) AS n_reservas')
            ->selectRaw('COALESCE(SUM(rs.cantidad), 0) AS n_unidades')
            ->selectRaw("SUM(CASE WHEN rs.estado = 'confirmado' THEN 1 ELSE 0 END) AS n_confirmados")
            ->selectRaw("SUM(CASE WHEN rs.estado = 'pendiente' THEN 1 ELSE 0 END) AS n_pendientes")
            ->selectRaw("SUM(CASE WHEN rs.estado = 'no_disponible' THEN 1 ELSE 0 END) AS n_no_disponibles")
            ->selectRaw("SUM(CASE WHEN rs.origen = 'cliente' THEN 1 ELSE 0 END) AS n_cliente")
            ->selectRaw("SUM(CASE WHEN rs.origen = 'admin' THEN 1 ELSE 0 END) AS n_equipo");

        $ofrecido = Servicio::query()->getConnection()->table('ambiente_servicio')
            ->groupBy('id_s')
            ->selectRaw('id_s AS of_id_s')
            ->selectRaw('COUNT(*) AS n_ambientes');

        $q = Servicio::query()
            ->select('servicio.*', 'd.n_reservas', 'd.n_unidades', 'd.n_confirmados', 'd.n_pendientes',
                'd.n_no_disponibles', 'd.n_cliente', 'd.n_equipo', 'o.n_ambientes')
            ->leftJoinSub($demanda, 'd', 'd.dem_id_s', '=', 'servicio.id_s')
            ->leftJoinSub($ofrecido, 'o', 'o.of_id_s', '=', 'servicio.id_s')
            ->orderByDesc('d.n_unidades')
            ->orderBy('servicio.id_s');

        $this->buscar($q, $filtros['q'] ?? null, fn (Builder $b) => [
            $this->unir($b, [$this->col($b, 'nombre_s'), $this->col($b, 'descripcion_s')]),
        ]);

        if (!empty($filtros['solo_pedidos'])) {
            $q->where('d.n_reservas', '>', 0);
        }

        return $q;
    }

    protected function fila(Model $s, array $filtros): ?array
    {
        return [
            'id' => $s->id_s,
            'servicio' => $s->nombre_s,
            'descripcion' => $s->descripcion_s,
            'reservas' => (int) $s->n_reservas,
            'unidades' => (int) $s->n_unidades,
            'confirmados' => (int) $s->n_confirmados,
            'pendientes' => (int) $s->n_pendientes,
            'no_disponibles' => (int) $s->n_no_disponibles,
            'cliente' => (int) $s->n_cliente,
            'equipo' => (int) $s->n_equipo,
            'ambientes' => (int) $s->n_ambientes,
        ];
    }

    public function resumen(array $filtros): array
    {
        $filas = $this->reservasDelPeriodo($filtros)
            ->join('reserva_servicio as rs', 'rs.id_rese', '=', 'r.id_rese')
            ->where('r.estado_rese', '<>', 'cancelada');

        return [
            'Reservas con servicios' => (string) (clone $filas)->distinct()->count('r.id_rese'),
            'Servicios solicitados' => (string) (clone $filas)->count(),
        ];
    }
}
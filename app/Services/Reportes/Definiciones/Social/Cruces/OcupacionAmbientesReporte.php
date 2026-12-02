<?php

namespace App\Services\Reportes\Definiciones\Social\Cruces;

use App\Models\Ambiente;
use App\Services\Reportes\Columna;
use App\Services\Reportes\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Uso de ambientes: cuánto se reserva cada ambiente, cuánta gente lleva,
 * cuánto dinero deja y qué servicios ofrece. Une ambiente + gestión de
 * reservas + reservas + servicios del ambiente.
 */
class OcupacionAmbientesReporte extends CruceSocial
{
    public function clave(): string { return 'uso-ambientes'; }
    public function titulo(): string { return 'Uso de ambientes'; }

    public function columnas(): array
    {
        return [
            new Columna('id', 'ID', Columna::ENTERO, 5),
            new Columna('ambiente', 'Ambiente', Columna::TEXTO, 18),
            new Columna('capacidad', 'Capacidad', Columna::ENTERO, 9),
            new Columna('precio', 'Precio de referencia', Columna::MONEDA, 12, enPdf: false),
            new Columna('reservas', 'Reservas', Columna::ENTERO, 8),
            new Columna('confirmadas', 'Confirmadas', Columna::ENTERO, 10),
            new Columna('finalizadas', 'Finalizadas', Columna::ENTERO, 10),
            new Columna('canceladas', 'Canceladas', Columna::ENTERO, 10),
            new Columna('invitados', 'Invitados', Columna::ENTERO, 9),
            new Columna('ocupacion', 'Ocupación media', Columna::TEXTO, 11),
            new Columna('ingresos', 'Ingresos', Columna::MONEDA, 13),
            new Columna('ultima', 'Última reserva', Columna::FECHA, 11),
            new Columna('servicios', 'Servicios que ofrece', Columna::TEXTO, 26, enPdf: false),
        ];
    }

    protected function filtros(): array
    {
        return [
            'con_reservas' => [
                'etiqueta' => 'Solo ambientes con reservas',
                'regla' => ['nullable', 'boolean'],
                'tipo' => 'bool',
            ],
        ] + $this->filtrosPeriodo();
    }

    protected function consulta(array $filtros): Builder
    {
        // Una sola consulta agrupada por ambiente (no una por fila).
        $uso = $this->reservasDelPeriodo($filtros)
            ->whereNotNull('g.id_a')
            ->groupBy('g.id_a')
            ->selectRaw("g.id_a AS uso_id_a")
            ->selectRaw('COUNT(*) AS n_reservas')
            ->selectRaw("SUM(CASE WHEN r.estado_rese = 'confirmada' THEN 1 ELSE 0 END) AS n_confirmadas")
            ->selectRaw("SUM(CASE WHEN r.estado_rese = 'completada' THEN 1 ELSE 0 END) AS n_finalizadas")
            ->selectRaw("SUM(CASE WHEN r.estado_rese = 'cancelada' THEN 1 ELSE 0 END) AS n_canceladas")
            ->selectRaw("SUM(CASE WHEN r.estado_rese <> 'cancelada' THEN COALESCE(g.asistentes_final, r.invitados_rese, 0) ELSE 0 END) AS n_invitados")
            ->selectRaw("SUM(CASE WHEN r.estado_rese <> 'cancelada' THEN 1 ELSE 0 END) AS n_activas")
            ->selectRaw('COALESCE(SUM(CASE WHEN r.estado_rese IN ' . self::INGRESO . ' THEN r.total_rese ELSE 0 END), 0) AS n_ingresos')
            ->selectRaw('MAX(' . $this->fechaEfectiva() . ') AS ultima');

        $q = Ambiente::query()
            ->select('ambiente.*', 'u.n_reservas', 'u.n_confirmadas', 'u.n_finalizadas', 'u.n_canceladas', 'u.n_invitados', 'u.n_activas', 'u.n_ingresos', 'u.ultima')
            ->leftJoinSub($uso, 'u', 'u.uso_id_a', '=', 'ambiente.id_a')
            ->with('servicios')
            ->orderByDesc('u.n_ingresos')
            ->orderBy('ambiente.id_a');

        $this->buscar($q, $filtros['q'] ?? null, fn (Builder $b) => [
            $this->unir($b, [$this->col($b, 'nombre_a'), $this->col($b, 'descripcion_a')]),
        ]);

        if (!empty($filtros['con_reservas'])) {
            $q->where('u.n_reservas', '>', 0);
        }

        return $q;
    }

    protected function fila(Model $a, array $filtros): ?array
    {
        $activas = (int) $a->n_activas;
        // Ocupación = invitados que recibió / (reservas activas × capacidad del ambiente).
        $ocupacion = $activas > 0 && $a->capacidad_a > 0
            ? $this->porcentaje((int) $a->n_invitados, $activas * (int) $a->capacidad_a)
            : '—';

        return [
            'id' => $a->id_a,
            'ambiente' => $a->nombre_a,
            'capacidad' => $a->capacidad_a,
            'precio' => $a->precio_referencia_a,
            'reservas' => (int) $a->n_reservas,
            'confirmadas' => (int) $a->n_confirmadas,
            'finalizadas' => (int) $a->n_finalizadas,
            'canceladas' => (int) $a->n_canceladas,
            'invitados' => (int) $a->n_invitados,
            'ocupacion' => $ocupacion,
            'ingresos' => (float) $a->n_ingresos,
            'ultima' => $a->ultima ?: null,
            'servicios' => $a->servicios->pluck('nombre_s')->implode(', ') ?: '—',
        ];
    }

    public function resumen(array $filtros): array
    {
        $base = $this->reservasDelPeriodo($filtros)->whereNotNull('g.id_a');
        $ingresos = (clone $base)->whereIn('r.estado_rese', ['confirmada', 'completada'])->sum('r.total_rese');

        return [
            'Reservas con ambiente' => (string) (clone $base)->count(),
            'Ingresos' => Formato::moneda($ingresos),
        ];
    }
}
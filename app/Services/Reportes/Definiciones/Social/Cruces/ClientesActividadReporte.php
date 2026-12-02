<?php

namespace App\Services\Reportes\Definiciones\Social\Cruces;

use App\Models\User;
use App\Services\Reportes\Columna;
use App\Services\Reportes\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Clientes y su actividad: por cada persona, sus reservas, lo que ha gastado,
 * y cuántas PQRS y testimonios ha enviado a Skyed Social. Une usuario +
 * reservas (+ gestión) + PQRS del módulo + testimonios.
 * Solo aparecen personas con alguna actividad en Social.
 */
class ClientesActividadReporte extends CruceSocial
{
    public function clave(): string { return 'clientes-actividad'; }
    public function titulo(): string { return 'Clientes y su actividad'; }

    public function columnas(): array
    {
        return [
            new Columna('id', 'ID', Columna::ENTERO, 5),
            new Columna('cliente', 'Cliente', Columna::TEXTO, 18),
            new Columna('correo', 'Correo', Columna::TEXTO, 22, enPdf: false),
            new Columna('telefono', 'Teléfono', Columna::TEXTO, 12, enPdf: false),
            new Columna('ciudad', 'Ciudad', Columna::TEXTO, 12, enPdf: false),
            new Columna('reservas', 'Reservas', Columna::ENTERO, 8),
            new Columna('confirmadas', 'Confirmadas y finalizadas', Columna::ENTERO, 11),
            new Columna('canceladas', 'Canceladas', Columna::ENTERO, 9),
            new Columna('gastado', 'Total en reservas', Columna::MONEDA, 14),
            new Columna('ultima', 'Última reserva', Columna::FECHA, 11),
            new Columna('pqrs', 'PQRS', Columna::ENTERO, 7),
            new Columna('testimonios', 'Testimonios', Columna::ENTERO, 9),
        ];
    }

    protected function filtros(): array
    {
        return [
            'con_reservas' => [
                'etiqueta' => 'Solo clientes con reservas',
                'regla' => ['nullable', 'boolean'],
                'tipo' => 'bool',
            ],
        ] + $this->filtrosPeriodo();
    }

    protected function consulta(array $filtros): Builder
    {
        $reservas = $this->reservasDelPeriodo($filtros)
            ->groupBy('r.id_u')
            ->selectRaw('r.id_u AS res_id_u')
            ->selectRaw('COUNT(*) AS n_reservas')
            ->selectRaw("SUM(CASE WHEN r.estado_rese IN " . self::INGRESO . " THEN 1 ELSE 0 END) AS n_confirmadas")
            ->selectRaw("SUM(CASE WHEN r.estado_rese = 'cancelada' THEN 1 ELSE 0 END) AS n_canceladas")
            ->selectRaw('COALESCE(SUM(CASE WHEN r.estado_rese IN ' . self::INGRESO . ' THEN r.total_rese ELSE 0 END), 0) AS n_gastado')
            ->selectRaw('MAX(' . $this->fechaEfectiva() . ') AS ultima');

        $conexion = (new User())->getConnection();
        $pqrs = $conexion->table('pqr')->where('contexto_pqr', 'social')
            ->groupBy('id_u')->selectRaw('id_u AS pq_id_u')->selectRaw('COUNT(*) AS n_pqrs');
        $testimonios = $conexion->table('testimonio')
            ->groupBy('id_u')->selectRaw('id_u AS te_id_u')->selectRaw('COUNT(*) AS n_testimonios');

        $q = User::query()
            ->select('usuario.*', 'ra.n_reservas', 'ra.n_confirmadas', 'ra.n_canceladas', 'ra.n_gastado', 'ra.ultima',
                'pq.n_pqrs', 'te.n_testimonios')
            ->leftJoinSub($reservas, 'ra', 'ra.res_id_u', '=', 'usuario.id_u')
            ->leftJoinSub($pqrs, 'pq', 'pq.pq_id_u', '=', 'usuario.id_u')
            ->leftJoinSub($testimonios, 'te', 'te.te_id_u', '=', 'usuario.id_u')
            ->orderByDesc('ra.n_gastado')
            ->orderBy('usuario.id_u');

        if (!empty($filtros['con_reservas']) || !empty($filtros['fecha_desde']) || !empty($filtros['fecha_hasta'])) {
            // Con un período elegido solo importan quienes reservaron en ese período.
            $q->where('ra.n_reservas', '>', 0);
        } else {
            $q->where(function (Builder $w) {
                $w->where('ra.n_reservas', '>', 0)->orWhere('pq.n_pqrs', '>', 0)->orWhere('te.n_testimonios', '>', 0);
            });
        }

        $this->buscar($q, $filtros['q'] ?? null, fn (Builder $b) => [
            $this->unir($b, [
                $this->col($b, 'nombre_u'), $this->col($b, 'apellido_u'),
                $this->col($b, 'correo_u'), $this->col($b, 'documento_u'),
            ]),
        ]);

        return $q;
    }

    protected function fila(Model $u, array $filtros): ?array
    {
        return [
            'id' => $u->id_u,
            'cliente' => $this->persona($u),
            'correo' => $u->correo_u,
            'telefono' => $u->telefono_u,
            'ciudad' => $u->ciudad_u,
            'reservas' => (int) $u->n_reservas,
            'confirmadas' => (int) $u->n_confirmadas,
            'canceladas' => (int) $u->n_canceladas,
            'gastado' => (float) $u->n_gastado,
            'ultima' => $u->ultima ?: null,
            'pqrs' => (int) $u->n_pqrs,
            'testimonios' => (int) $u->n_testimonios,
        ];
    }

    public function resumen(array $filtros): array
    {
        $base = $this->reservasDelPeriodo($filtros);

        return [
            'Clientes con reservas' => (string) (clone $base)->distinct()->count('r.id_u'),
            'Total en reservas' => Formato::moneda((clone $base)->whereIn('r.estado_rese', ['confirmada', 'completada'])->sum('r.total_rese')),
        ];
    }
}
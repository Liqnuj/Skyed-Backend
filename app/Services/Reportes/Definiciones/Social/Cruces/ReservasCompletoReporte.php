<?php

namespace App\Services\Reportes\Definiciones\Social\Cruces;

use App\Models\Ambiente;
use App\Models\Reserva;
use App\Models\TipoEvento;
use App\Services\Reportes\Columna;
use App\Services\Reportes\Formato;
use App\Services\ReservaFlujo;
use App\Support\ReservaFechas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Reservas completas: cada reserva con su cliente, tipo de evento, ambiente
 * asignado, fecha real, servicios y estado. Une reserva + usuario + tipo de
 * evento + gestión + ambiente + servicios de la reserva.
 */
class ReservasCompletoReporte extends CruceSocial
{
    private const ESTADOS = [
        'nueva' => 'Recibida',
        'en_planificacion' => 'En planificación',
        'reprogramada' => 'Reprogramada',
        'confirmada' => 'Confirmada',
        'finalizada' => 'Finalizada',
        'cancelada' => 'Cancelada',
    ];

    public function clave(): string { return 'reservas-completo'; }
    public function titulo(): string { return 'Reservas completas'; }

    public function columnas(): array
    {
        return [
            new Columna('id', 'ID', Columna::ENTERO, 5),
            new Columna('cliente', 'Cliente', Columna::TEXTO, 15),
            new Columna('contacto', 'Teléfono', Columna::TEXTO, 12, enPdf: false),
            new Columna('correo', 'Correo', Columna::TEXTO, 22, enPdf: false),
            new Columna('tipo', 'Tipo de evento', Columna::TEXTO, 12),
            new Columna('ambiente', 'Ambiente', Columna::TEXTO, 14),
            new Columna('fecha', 'Fecha del evento', Columna::FECHA, 11),
            new Columna('fecha_tipo', 'Fecha', Columna::TEXTO, 10, enPdf: false),
            new Columna('horario', 'Horario', Columna::TEXTO, 12, enPdf: false),
            new Columna('invitados', 'Invitados', Columna::ENTERO, 8),
            new Columna('servicios', 'Servicios', Columna::TEXTO, 24),
            new Columna('presupuesto', 'Presupuesto', Columna::MONEDA, 12, enPdf: false),
            new Columna('total', 'Total', Columna::MONEDA, 12),
            new Columna('estado', 'Estado', Columna::TEXTO, 11),
            new Columna('creada', 'Creada el', Columna::FECHA_HORA, 14, enPdf: false),
        ];
    }

    protected function filtros(): array
    {
        return [
            'estado' => [
                'etiqueta' => 'Estado',
                'regla' => ['nullable', Rule::in(array_keys(self::ESTADOS))],
                'valores' => self::ESTADOS,
            ],
            'tipo_evento' => [
                'etiqueta' => 'Tipo de evento',
                'regla' => ['nullable', 'integer', Rule::exists('tipo_evento', 'id_tipo_eves')],
                'texto' => fn ($id) => TipoEvento::whereKey($id)->value('nombre_tipo_eves') ?? (string) $id,
            ],
            'ambiente' => [
                'etiqueta' => 'Ambiente',
                'regla' => ['nullable', 'integer', Rule::exists('ambiente', 'id_a')],
                'texto' => fn ($id) => Ambiente::whereKey($id)->value('nombre_a') ?? (string) $id,
            ],
        ] + $this->filtrosPeriodo();
    }

    protected function consulta(array $filtros): Builder
    {
        $q = Reserva::query()
            ->select('reserva.*')
            ->leftJoin('reserva_gestion as g', 'g.id_rese', '=', 'reserva.id_rese')
            ->with([
                'usuario:id_u,nombre_u,apellido_u,correo_u,telefono_u',
                'tipoEvento',
                'gestion.ambiente:id_a,nombre_a',
                'servicios.servicio:id_s,nombre_s',
            ])
            ->orderBy('reserva.id_rese');

        // Búsqueda: ID, nombre de la reserva, cliente y correo.
        $this->buscar($q, $filtros['q'] ?? null, fn (Builder $b) => [
            $this->unir($b, [$this->textoDe($b, 'id_rese'), $this->col($b, 'nombre_rese')]),
        ], [
            'usuario' => fn (Builder $b) => [
                $this->unir($b, [$this->col($b, 'nombre_u'), $this->col($b, 'apellido_u'), $this->col($b, 'correo_u')]),
            ],
        ]);

        if (!empty($filtros['tipo_evento'])) {
            $q->where('reserva.id_tipo_eves', $filtros['tipo_evento']);
        }
        if (!empty($filtros['ambiente'])) {
            $q->where('g.id_a', $filtros['ambiente']);
        }

        $fecha = $this->fechaEfectiva('reserva', 'g');
        if (!empty($filtros['fecha_desde'])) {
            $q->whereRaw("$fecha >= ?", [$filtros['fecha_desde']]);
        }
        if (!empty($filtros['fecha_hasta'])) {
            $q->whereRaw("$fecha <= ?", [$filtros['fecha_hasta']]);
        }

        return $q;
    }

    protected function fila(Model $r, array $filtros): ?array
    {
        // El estado que ve el equipo (Recibida, En planificación…) se calcula con
        // la misma función del panel, por eso se filtra aquí y no en la consulta.
        $estado = ReservaFlujo::estadoVisual($r);
        if (!empty($filtros['estado']) && $estado !== $filtros['estado']) {
            return null;
        }

        $fecha = ReservaFechas::efectiva($r);
        $horas = ReservaFechas::horas($r);
        $g = $r->gestion;

        $servicios = $r->servicios->map(function ($s) {
            $nombre = $s->nombre_servicio ?: ($s->servicio?->nombre_s ?? 'Servicio');

            return $s->cantidad > 1 ? "$nombre ×{$s->cantidad}" : $nombre;
        })->implode(', ');

        return [
            'id' => $r->id_rese,
            'cliente' => $this->persona($r->usuario),
            'contacto' => $r->usuario?->telefono_u,
            'correo' => $r->usuario?->correo_u,
            'tipo' => $r->tipoEvento?->nombre_tipo_eves,
            'ambiente' => $g?->ambiente?->nombre_a ?? 'Sin asignar',
            'fecha' => $fecha['inicio'] ?: null,
            'fecha_tipo' => ['confirmada' => 'Confirmada', 'propuesta' => 'Propuesta'][$fecha['tipo']] ?? 'Solicitada',
            'horario' => $horas['hora_inicio']
                ? $horas['hora_inicio'] . ($horas['hora_fin'] ? ' – ' . $horas['hora_fin'] : '')
                : '—',
            'invitados' => $g?->asistentes_final ?: $r->invitados_rese,
            'servicios' => $servicios !== '' ? $servicios : 'Sin servicios',
            'presupuesto' => $r->presupuesto_rese,
            'total' => $r->total_rese,
            'estado' => self::ESTADOS[$estado] ?? Formato::humano($estado),
            'creada' => $r->creado_en_rese,
        ];
    }

    public function resumen(array $filtros): array
    {
        $base = $this->reservasDelPeriodo($filtros);
        $total = (clone $base)->whereIn('r.estado_rese', ['confirmada', 'completada'])->sum('r.total_rese');
        $sinAmbiente = (clone $base)->whereNull('g.id_a')->whereNotIn('r.estado_rese', ['cancelada', 'completada'])->count();

        return [
            'Ingresos (confirmadas y finalizadas)' => Formato::moneda($total),
            'Sin ambiente asignado' => (string) $sinAmbiente,
        ];
    }
}